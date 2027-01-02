# Changelog

All notable changes to `refactor-circus/stretch` are documented in this file.

## [Unreleased](https://github.com/Refactor-Circus/Stretch/compare/v1.2.1...main)

### Added

- With Keystone 4.1 installed, each change to the cluster fires starting, finished and failed action events. Keen records them behind the `stretch.keen` feature (`STRETCH_AUDIT_ENABLED`) and Spotlight tracks them behind `stretch.spotlight` (`STRETCH_SPOTLIGHT_ENABLED`), both on by default. Stretch requires none of the three, and nothing changes without them.

## [v1.2.1](https://github.com/Refactor-Circus/Stretch/compare/v1.2.0...v1.2.1) - 2026-12-30

Released as v1.2.1, a patch release with no change for consumers.

### Changed

- Development tooling: the agent workflow plugin and its shared standards package are no longer dev dependencies (`require-dev`, the Composer repositories and plugins, CI, `.gitignore` and the agent hooks), and `AGENTS.md` points only at the package's own standards in `docs/agent/`.
- The old agent spec records under `docs/agent/specs/` are removed; git history keeps them.

## [v1.2.0](https://github.com/Refactor-Circus/Stretch/compare/v1.1.0...v1.2.0) - 2026-12-21

Released as v1.2.0, a minor release: hybrid-search retrievers and inference.

### Added

- Retrievers: `linear()` (weighted sum with a `Normalizer`: `none`, `minmax`, `l2_norm`), `textSimilarityReranker()` (semantic reranking of any retriever), weighted `rrf()` entries through `weighted()` (Elasticsearch 9.2+), and `filter:` on `rrf()`, `linear()` and `textSimilarityReranker()`, as a query array or a callback.
- `inference()` on `Stretch` (and `ClientContract`) runs an inference endpoint once, e.g. to warm it before a write.
- `aliasTargets()` on `Stretch` (and `ClientContract`) lists the concrete indices an alias points at, `[]` when it does not exist.
- Connections take an optional `retries` (`ELASTICSEARCH_RETRIES`): how many times a request is retried after a network failure. Omitted, the client still retries once per host.

### Changed

- `RetrieverBuilder` is `final`, and `build()` with no retriever set throws `InvalidRetrieverException` (a `StretchException`) instead of `RuntimeException`. `rrf()` now rejects an empty retriever list.
- `dev-main` is now aliased to `1.2.x-dev`, so `^1.2` constraints resolve `main`.

### Breaking

- `ClientContract` gains two methods, `inference()` and `aliasTargets()`. A custom class that implements `ClientContract` (a fake or a decorator, for example) no longer satisfies the interface until it adds both. Code that only calls `Stretch` or the facade is unaffected.

### Fixed

- A node marked dead after a network failure (a timeout included) now comes back on the next request. Before, the client never revived it, and because clients are cached per connection for the life of the process, one slow request on a one-host connection (an Elastic Cloud endpoint) failed every later request in that worker with `No alive nodes. All the 1 nodes seem to be down.`
- A request that runs out of retries now names the network error behind it (`Exceeded maximum number of retries (1): cURL error 28: …`) instead of `No alive nodes`.

## [v1.1.0](https://github.com/Refactor-Circus/Stretch/compare/v1.0.0...v1.1.0) - 2026-12-10

### Added

- ES|QL: `esql()` on `Stretch` (and `ClientContract`) runs an ES|QL query and returns its `columns` and `values`. With a timeout in milliseconds the query runs through the async query API and is cancelled on the cluster when it overruns. Needs `elasticsearch/elasticsearch` 8.11 or later (8.13 for the timeout).

## [v1.0.0](https://github.com/Refactor-Circus/Stretch/releases/tag/v1.0.0) - 2026-12-09

First release as `refactor-circus/stretch`.

### Added

- Composable index templates: `putIndexTemplate()`, `getIndexTemplate()`, `indexTemplateExists()` and `deleteIndexTemplate()` on `Stretch` (and `ClientContract`). An index created later whose name matches a template's `index_patterns`, including one Elasticsearch auto-creates on a bulk write, gets the template's settings, mappings and aliases.

### Breaking

- Moved to the Refactor Circus organisation: the package is now `refactor-circus/stretch` with the PHP namespace `RefactorCircus\Stretch` (it was `jayi/stretch` and `JayI\Stretch`). Update `composer.json` requirements and `use` statements. Old class names are not kept as aliases, so stored values written under them - polymorphic `*_type` columns, audit subjects, Pennant feature names - need updating to the new names.
Source code is reorganised into domain modules under `src/Domains/{Connection,Query,Aggregation}`, mirroring the legacy app domain-module standard. Classes moved namespace; there are no aliases for the old names. `RefactorCircus\Stretch\Stretch`, `RefactorCircus\Stretch\Facades\Stretch`, `RefactorCircus\Stretch\Exceptions\StretchException` and `RefactorCircus\Stretch\StretchServiceProvider` are unchanged, as are the config file, its keys, and the `stretch` / `elasticsearch.manager` container bindings.

| Old class | New class |
|-----------|-----------|
| `RefactorCircus\Stretch\ElasticsearchManager` | `RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchManager` |
| `RefactorCircus\Stretch\Client\ElasticsearchClient` | `RefactorCircus\Stretch\Domains\Connection\Services\ElasticsearchClient` |
| `RefactorCircus\Stretch\Contracts\ClientContract` | `RefactorCircus\Stretch\Domains\Connection\Contracts\ClientContract` |
| `RefactorCircus\Stretch\Builders\Concerns\SwitchesConnections` | `RefactorCircus\Stretch\Domains\Connection\Concerns\SwitchesConnections` |
| `RefactorCircus\Stretch\Builders\ElasticsearchQueryBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\ElasticsearchQueryBuilder` |
| `RefactorCircus\Stretch\Builders\BoolQueryBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\BoolQueryBuilder` |
| `RefactorCircus\Stretch\Builders\RangeQueryBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\RangeQueryBuilder` |
| `RefactorCircus\Stretch\Builders\FunctionScoreBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\FunctionScoreBuilder` |
| `RefactorCircus\Stretch\Builders\SpanQueryBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\SpanQueryBuilder` |
| `RefactorCircus\Stretch\Builders\SuggestBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\SuggestBuilder` |
| `RefactorCircus\Stretch\Builders\RetrieverBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\RetrieverBuilder` |
| `RefactorCircus\Stretch\Builders\MultiQueryBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\MultiQueryBuilder` |
| `RefactorCircus\Stretch\Builders\ScrollBuilder` | `RefactorCircus\Stretch\Domains\Query\Builders\ScrollBuilder` |
| `RefactorCircus\Stretch\Builders\Concerns\IsCacheable` | `RefactorCircus\Stretch\Domains\Query\Concerns\IsCacheable` |
| `RefactorCircus\Stretch\Builders\Concerns\TracksLastQuery` | `RefactorCircus\Stretch\Domains\Query\Concerns\TracksLastQuery` |
| `RefactorCircus\Stretch\Contracts\QueryBuilderContract` | `RefactorCircus\Stretch\Domains\Query\Contracts\QueryBuilderContract` |
| `RefactorCircus\Stretch\Contracts\BoolQueryBuilderContract` | `RefactorCircus\Stretch\Domains\Query\Contracts\BoolQueryBuilderContract` |
| `RefactorCircus\Stretch\Contracts\RangeQueryBuilderContract` | `RefactorCircus\Stretch\Domains\Query\Contracts\RangeQueryBuilderContract` |
| `RefactorCircus\Stretch\Contracts\MultiQueryBuilderContract` | `RefactorCircus\Stretch\Domains\Query\Contracts\MultiQueryBuilderContract` |
| `RefactorCircus\Stretch\Pagination\ElasticPaginator` | `RefactorCircus\Stretch\Domains\Query\Support\ElasticPaginator` |
| `RefactorCircus\Stretch\Builders\AggregationBuilder` | `RefactorCircus\Stretch\Domains\Aggregation\Builders\AggregationBuilder` |
| `RefactorCircus\Stretch\Contracts\AggregationBuilderContract` | `RefactorCircus\Stretch\Domains\Aggregation\Contracts\AggregationBuilderContract` |

### Added

- `RefactorCircus\Stretch\Domains\DomainServiceProvider`, `Domains\Connection\ConnectionServiceProvider` and `Domains\Query\QueryServiceProvider`, which now hold the container bindings previously registered directly by `StretchServiceProvider`.

### Changed

- Supports PHP 8.3 to 8.5 on Laravel 12 and 13, tested across that matrix in CI. PHP 8.3 installs Pest 4; PHP 8.4 and later can use Pest 5.
