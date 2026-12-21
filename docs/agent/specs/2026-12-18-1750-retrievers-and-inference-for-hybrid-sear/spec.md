# Retrievers and inference for hybrid search

## Goal

Give packages built on Stretch (first Almanac) the hybrid-search pieces of the ES 9.x API — weighted RRF, linear fusion, semantic reranking, compound-retriever filters, running an inference endpoint and reading alias targets — so they stop reaching past Stretch to the native client or hand-building retriever arrays.

## Acceptance criteria

1. `RetrieverBuilder::weighted($retriever, $weight, $normalizer)` returns `{retriever, weight}` (plus `normalizer` when given) and throws `InvalidRetrieverException` for a negative weight.
2. `rrf()` sends a mix of bare clauses and `weighted()` entries as given in `retrievers`, with `rank_window_size` and `rank_constant` when set.
3. `rrf()` throws `InvalidRetrieverException` when an entry carries a `normalizer`, or when the retriever list is empty.
4. `rrf()`, `linear()` and `textSimilarityReranker()` take `filter:` as an array (sent as-is) or a callback receiving a fresh query builder (its built query is sent); a callback that adds no query sends no `filter` key.
5. `linear()` sends every entry in the wrapped `{retriever, weight[, normalizer]}` form (a bare clause becomes weight `1.0`), with a top-level `normalizer` and `rank_window_size` when set; it throws `InvalidRetrieverException` for an empty list.
6. `textSimilarityReranker()` sends `{retriever, field, inference_text}` plus `inference_id`, `rank_window_size` and `min_score` only when set, and can wrap any retriever, including `rrf()` and `linear()`.
7. `Normalizer` is a string-backed enum with `none`, `minmax`, `l2_norm`.
8. `$options` on `linear()` and `textSimilarityReranker()` merges extra ES keys into the clause (raw escape hatch), as it already does for `rrf()`.
9. `RetrieverBuilder::build()` with no retriever set throws `InvalidRetrieverException` (a `StretchException`).
10. `ClientContract::inference()` / `ElasticsearchClient::inference()` sends `POST /_inference/{id}` (or `/_inference/{task_type}/{id}` when a task type is given) with body `{input, ...body}` and `timeout` as a query parameter when given, returning the response array.
11. `inference()` wraps every failure in `StretchException` keeping the code and the original as previous.
12. `ClientContract::aliasTargets()` / `ElasticsearchClient::aliasTargets()` sends `GET /_alias/{name}` and returns the concrete index names (the response keys) as a list.
13. `aliasTargets()` returns `[]` on a 404 and throws `StretchException` (code kept) for any other failure.
14. `Stretch::inference()` and `Stretch::aliasTargets()` delegate to the client, and the facade docblock lists both with their exact signatures.
15. No default test talks to a real cluster: client tests run on a recording PSR-18 fake.

## Design

**Query domain**

- `src/Domains/Query/Enums/Normalizer.php`: `enum Normalizer: string { None = 'none'; MinMax = 'minmax'; L2Norm = 'l2_norm'; }`.
- `src/Domains/Query/Exceptions/InvalidRetrieverException.php`: `final`, extends `StretchException`; `missing()`, `emptyRetrievers(string $type)`, `negativeWeight(float $weight)`, `normalizerOnRrf()`.
- `RetrieverBuilder` (made `final`, nothing extends it):
  - `weighted(array $retriever, float $weight = 1.0, ?Normalizer $normalizer = null): array`
  - `rrf(array $retrievers, ?int $rankWindowSize = null, ?int $rankConstant = null, array $options = [], array|callable|null $filter = null): array`
  - `linear(array $retrievers, ?Normalizer $normalizer = null, ?int $rankWindowSize = null, array $options = [], array|callable|null $filter = null): array`
  - `textSimilarityReranker(array $retriever, string $field, string $inferenceText, ?string $inferenceId = null, ?int $rankWindowSize = null, ?float $minScore = null, array $options = [], array|callable|null $filter = null): array`
  - Each sets the terminal retriever and returns its clause, as `standard()`/`knn()`/`rrf()` do; `$options` merges last.
  - A wrapped entry is recognised by having a `retriever` key.

**Connection domain**

- `ClientContract` + `ElasticsearchClient`:
  - `inference(string $inferenceId, string|array $input, ?string $taskType = null, array $body = [], ?string $timeout = null): array` via `$client->inference()->inference(['inference_id', 'task_type'?, 'timeout'?, 'body'])`.
  - `aliasTargets(string $alias): array` (`list<string>`) via `$client->indices()->getAlias(['name' => $alias])`; `ClientResponseException` 404 → `[]`.
- `Stretch::inference()` / `Stretch::aliasTargets()` delegate; facade `@method static` lines added.

**Docs**: `docs/hybrid-search.md` (weighted rrf, linear, reranker, filter), `docs/index-management.md` (inference, alias targets), `CLAUDE.md` component summary, `CHANGELOG.md` Unreleased.

## Out of scope

- The `query`/`fields` multi-field form of `rrf`/`linear` (reachable through `$options`).
- `allow_rerank_failures`, `chunk_rescorer`, `min_score` on rrf/linear (reachable through `$options`).
- A null-on-404 `getInferenceEndpoint()` variant and `info()`; Almanac keeps its own (catch `StretchException` with code 404).
- Making the other builders `final` or converting their raw SPL exceptions.

## Risks and open questions

- Weighted RRF needs ES 9.2+, `l2_norm` 9.1+; the builder does not check the cluster version.
- `aliasTargets()` on a name that is a concrete index (not an alias) gets a 404 from ES and returns `[]`.
