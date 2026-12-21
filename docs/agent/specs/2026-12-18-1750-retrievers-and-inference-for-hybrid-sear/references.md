# References

## Code

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| Almanac `src/Domains/Index/Services/StretchSearchClient.php` (`aliasTargets`, `inference`) | The fallbacks this spec replaces | 404 on `GET _alias/{name}` means "points nowhere"; keys of the response are the concrete indices; inference body `{input}` plus `timeout` query param |
| Almanac `src/Domains/Search/Support/RetrieverBody.php` | Exact retriever bodies Almanac builds | weighted rrf entries `{retriever, weight}`; linear entries `{retriever, weight, normalizer}`; `filter` on the compound retriever; reranker `{retriever, field, inference_id, inference_text, rank_window_size}` |
| Stretch `src/Domains/Query/Builders/RetrieverBuilder.php` | Builder being extended | returns the clause and sets the terminal retriever; `$options` merged last |
| Stretch `src/Domains/Connection/Services/ElasticsearchClient.php` (`indexExists`, `getInferenceEndpoint`) | Client wrapping and 404 mapping | `ClientResponseException` code 404 → absence; everything else → `StretchException` with code and previous |

## Elastic documentation (checked 2026-12-18)

| Doc | URL | What it fixes |
| --- | --- | --- |
| RRF retriever | https://www.elastic.co/docs/reference/elasticsearch/rest-apis/retrievers/rrf-retriever | `retrievers` (direct or wrapped `{retriever, weight}`; weight ≥ 0, default 1.0; weights GA 9.2), `rank_constant` (≥ 1, default 60), `rank_window_size` (default 10), `filter` (query or list), `query`/`fields` (9.1) — either `query` or `retrievers` |
| Linear retriever | https://www.elastic.co/docs/reference/elasticsearch/rest-apis/retrievers/linear-retriever | entries `{retriever, weight (≥ 0, default 1.0), normalizer}`; top-level `normalizer` (default for entries, 9.2+); normalizers `none`, `minmax`, `l2_norm` (9.1+); `rank_window_size` (default 10); `filter` |
| Text similarity reranker | https://www.elastic.co/docs/reference/elasticsearch/rest-apis/retrievers/text-similarity-reranker-retriever | `retriever`, `field`, `inference_text` required; `inference_id` optional (default `.rerank-v1-elasticsearch`); `rank_window_size` (default 10), `min_score`, `filter`, `allow_rerank_failures`, `chunk_rescorer` |
| Perform inference | https://www.elastic.co/docs/api/doc/elasticsearch/operation/operation-inference-inference | `POST /_inference/{inference_id}` or `/_inference/{task_type}/{inference_id}`; `timeout` query param (default 30s); body `input` (string or array, required), `query` (rerank), `input_type`, `task_settings` |
| Get alias | https://www.elastic.co/docs/api/doc/elasticsearch/operation/operation-indices-get-alias-1 | `GET /_alias/{name}`; 200 body keyed by concrete index name, each `{aliases: {...}}`; 404 when the alias is missing |
| PHP client | `vendor/elasticsearch/elasticsearch/src/Endpoints/Inference.php::inference()`, `Endpoints/Indices.php::getAlias()` (v9.6.1) | param names `inference_id`, `task_type`, `timeout`, `body`; `name` |
