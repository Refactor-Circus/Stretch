# Retrievers and inference for hybrid search — Shaping Notes

## Scope

Add the Elasticsearch features the Almanac package (document library with hybrid search) needs, so it can drop its in-package fallbacks that reach past Stretch to the native client or build retriever bodies as plain arrays:

- `ClientContract::inference()`: run an inference endpoint once (`POST _inference/[{task_type}/]{inference_id}`), e.g. to warm an adaptive-allocation deployment before a write. Put/get/delete of endpoints already exist (`putInferenceEndpoint`, `getInferenceEndpoint`, `deleteInferenceEndpoint`).
- `ClientContract::aliasTargets()`: the concrete indices an alias points at (`GET _alias/{name}`), `[]` when it points nowhere.
- `RetrieverBuilder::linear()`, `RetrieverBuilder::textSimilarityReranker()`, weighted `rrf()` (per-retriever `weight`), and an explicit `filter` on `rrf`, `linear` and `text_similarity_reranker` per the ES 9.x retrievers API.

Change to an existing package (Stretch). Owner approved the brief; no backwards-compatibility constraints. Open choices are decided during the build and recorded below as "decided during build, pending owner review".

## Decisions

All decided during build, pending owner review.

1. **Weights through a `weighted()` helper.** `$r->weighted($r->standard(...), 2.0)` returns the ES wrapped entry `{retriever, weight[, normalizer]}`. `rrf()` and `linear()` take a list that mixes bare retriever clauses and wrapped entries, as ES does. One helper serves both compound retrievers instead of parallel `weights` arrays that must line up by position.
2. **`linear()` entries are always wrapped.** ES requires the `{retriever, weight, normalizer}` form for `linear`; a bare clause passed to `linear()` is wrapped with weight `1.0`, so callers can pass plain clauses.
3. **Normalizer is an enum.** `RefactorCircus\Stretch\Domains\Query\Enums\Normalizer` (`none`, `minmax`, `l2_norm`), backed by the ES token so config maps in with `Normalizer::from()` (data/value-objects).
4. **Guards throw `InvalidRetrieverException`** (new, `src/Domains/Query/Exceptions/`, extends `StretchException`): negative weight, a `normalizer` on an `rrf` entry (rrf does not accept one), an empty retriever list, and `build()` with no retriever set (was a raw `\RuntimeException`; no BC constraint, so it moves onto the package base per errors/exceptions).
5. **`filter` accepts an array or a callback.** An array is sent as-is (a query clause or a list of clauses, as ES accepts). A callback receives a fresh `ElasticsearchQueryBuilder` and its built `query` is used; a callback that adds nothing sends no `filter` (callback-sub-builders, empty-clause-skip).
6. **`inference()` signature** `inference(string $inferenceId, string|array $input, ?string $taskType = null, array $body = [], ?string $timeout = null): array`: input is the one required body field; `query`, `input_type`, `task_settings` go in `$body`; `task_type` picks the typed path; `timeout` is a query parameter.
7. **`aliasTargets()` maps only 404 to `[]`.** Every other failure rethrows as `StretchException` (errors/exceptions: "map only the exact vendor condition you mean"). Returns `list<string>` in the order ES returned the indices.
8. **Both client methods are also exposed on `Stretch`** and the facade docblock (architecture/public-api).
9. **No stray-request guard on the test base.** The brief asks for `Http::preventStrayRequests()` only if the client uses Laravel HTTP; Stretch talks to Elasticsearch through elastic-transport (PSR-18), not Laravel HTTP. The new client tests build a native client on a recording PSR-18 fake (`ClientBuilder::setHttpClient()`), so they send no network traffic and assert the real method, path, query string and body.

## Context

- Almanac (`../Almanac--2026-12-18-1321-almanac-v0-1-document-library-with-hybri`): `src/Domains/Index/Services/StretchSearchClient.php` (native `indices()->getAlias()` and `inference()->inference()` fallbacks) and `src/Domains/Search/Support/RetrieverBody.php` (array-built weighted rrf, linear, text_similarity_reranker, each with `filter`).
- No product docs in `docs/agent/product/`.
- No UI surface; no visuals.

## Standards

- stretch/fluent-builder: RetrieverBuilder methods return the built clause and set the terminal retriever; `build()` assembles.
- stretch/callback-sub-builders: `filter` callbacks get a fresh `ElasticsearchQueryBuilder`; parent reads `build()['query']`.
- stretch/empty-clause-skip: an empty filter callback sends no `filter`.
- stretch/raw-escape-hatch: `$options` on every retriever still merges any ES key not covered.
- errors/exceptions: `InvalidRetrieverException` on the package base; client wraps vendor exceptions, maps only 404.
- data/value-objects: `Normalizer` string-backed enum.
- architecture/public-api: `Stretch` methods + facade `@method` lines.
- architecture/naming: `{Reason}Exception`, one class per file.
- testing/test-build-output: retriever shape tests assert `build()` with no client.
- testing/mock-client-contract: `Stretch` delegation tests mock `ClientContract`.
- testing/pest-style, stretch/testbench-harness, testing/test-layers: test layout.
