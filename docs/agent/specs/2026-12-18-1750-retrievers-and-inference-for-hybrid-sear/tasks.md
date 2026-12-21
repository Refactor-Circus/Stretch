# Tasks: Retrievers and inference for hybrid search

## Group 1: Retriever builder
depends on: none
files: src/Domains/Query/Builders/RetrieverBuilder.php, src/Domains/Query/Enums/Normalizer.php, src/Domains/Query/Exceptions/InvalidRetrieverException.php, tests/Unit/HybridSearchTest.php, tests/Unit/RetrieverBuilderTest.php
criteria: 1, 2, 3, 4, 5, 6, 7, 8, 9

- [x] 1.1 Write tests for weighted(), weighted/filtered rrf, linear, textSimilarityReranker, filter callback skip, guards, build() with nothing set
- [x] 1.2 Add Normalizer enum and InvalidRetrieverException
- [x] 1.3 Implement weighted(), linear(), textSimilarityReranker(), rrf() filter and guards; build() throws InvalidRetrieverException
- [x] 1.4 Run vendor/bin/pest; all green

## Group 2: Client inference and alias targets
depends on: none
files: src/Domains/Connection/Contracts/ClientContract.php, src/Domains/Connection/Services/ElasticsearchClient.php, src/Stretch.php, src/Facades/Stretch.php, tests/Unit/ClientInferenceAliasTest.php, tests/Feature/StretchExtrasTest.php
criteria: 10, 11, 12, 13, 14, 15

- [x] 2.1 Write tests on a recording PSR-18 fake for inference() and aliasTargets() (paths, query string, body, 404, wrapping) and Stretch delegation with a mocked ClientContract
- [x] 2.2 Add inference() and aliasTargets() to ClientContract and ElasticsearchClient
- [x] 2.3 Add Stretch::inference() and Stretch::aliasTargets() and the facade @method lines
- [x] 2.4 Run vendor/bin/pest; all green

## Group 3: Docs
depends on: 1, 2
files: docs/hybrid-search.md, docs/index-management.md, CLAUDE.md, CHANGELOG.md
criteria: 1, 5, 6, 10, 12

- [x] 3.1 Document weighted rrf, linear, reranker and filter in docs/hybrid-search.md; inference and alias targets in docs/index-management.md; CLAUDE.md summary; CHANGELOG Unreleased
- [x] 3.2 Run vendor/bin/pest; all green
