# Verification: Retrievers and inference for hybrid search

Date: 2026-12-18 · Result: PASS

| Check | Result | Detail |
| --- | --- | --- |
| Criterion 1: weighted() entry, negative weight rejected | pass | tests/Unit/RetrieverBuilderTest.php "wraps a retriever with its weight", "adds the normalizer to a weighted entry when given", "rejects a negative weight" |
| Criterion 2: weighted rrf mixes bare and weighted entries | pass | tests/Unit/RetrieverBuilderTest.php "builds a weighted rrf with bare and weighted entries side by side"; tests/Unit/HybridSearchTest.php "builds an rrf retriever combining standard and knn sub-retrievers" |
| Criterion 3: rrf rejects normalizer entries and empty lists | pass | tests/Unit/RetrieverBuilderTest.php "rejects a normalizer on an rrf entry", "rejects an rrf with no sub-retrievers" |
| Criterion 4: filter as array or callback; empty callback sends none | pass | tests/Unit/RetrieverBuilderTest.php "sends an array filter on rrf as given", "builds an rrf filter from a callback on a fresh query builder", "sends no rrf filter when the callback adds no query", "takes a filter and extra options on linear", "sends the reranker endpoint, window, min score, filter and options when set" |
| Criterion 5: linear wraps entries, normalizer, window, empty rejected | pass | tests/Unit/RetrieverBuilderTest.php "builds a linear retriever with weighted entries, a normalizer and a window", "wraps a bare linear entry with weight 1.0", "rejects a linear retriever with no sub-retrievers" |
| Criterion 6: reranker required keys, optional keys only when set, wraps rrf/linear | pass | tests/Unit/RetrieverBuilderTest.php "reranks an rrf retriever with only the required keys by default", "sends the reranker endpoint, window, min score, filter and options when set" |
| Criterion 7: Normalizer enum tokens | pass | tests/Unit/RetrieverBuilderTest.php "backs each normalizer with its Elasticsearch token" |
| Criterion 8: $options merged on linear and reranker | pass | tests/Unit/RetrieverBuilderTest.php "takes a filter and extra options on linear", "sends the reranker endpoint, window, min score, filter and options when set" |
| Criterion 9: build() with nothing set throws InvalidRetrieverException | pass | tests/Unit/RetrieverBuilderTest.php "throws a StretchException when no retriever was set"; tests/Unit/HybridSearchTest.php "throws when building a retriever with no sub-retriever set" |
| Criterion 10: inference() path, body, timeout | pass | tests/Unit/ClientInferenceAliasTest.php "runs an inference endpoint with its input", "sends the task type in the path, the timeout as a query parameter and extra body fields" |
| Criterion 11: inference() wraps failures | pass | tests/Unit/ClientInferenceAliasTest.php "wraps an inference failure in a StretchException keeping code and previous" |
| Criterion 12: aliasTargets() GET /_alias/{name} → index names | pass | tests/Unit/ClientInferenceAliasTest.php "lists the concrete indices an alias points at" |
| Criterion 13: aliasTargets() 404 → [], other → StretchException | pass | tests/Unit/ClientInferenceAliasTest.php "returns no targets when the alias does not exist", "rethrows any failure other than a 404 when reading alias targets" |
| Criterion 14: Stretch delegation and facade docblock | pass | tests/Feature/StretchExtrasTest.php "runs an inference endpoint through the client", "reads alias targets through the client", "documents the new client methods on the facade" |
| Criterion 15: no default test reaches a real cluster | pass | tests/Unit/ClientInferenceAliasTest.php `RecordingHttpClient` (PSR-18 fake via `ClientBuilder::setHttpClient()`); throws on any unexpected request |
| Tasks | pass | tasks.md: every box ticked |
| Full gate | pass | `composer test`: 374 passed (758 assertions), exit 0; PHPStan: no errors; Pint: passed |
| Standards drift | pass | `vendor/bin/ringside check`: check passed (after requiring refactor-circus/ringside and refactor-circus/standards as dev dependencies, as sibling packages do) |
