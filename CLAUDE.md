# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Build & Test Commands

```bash
composer test              # Run all tests with Pest
composer test -- --filter="test name"  # Run a single test
composer analyse           # Run PHPStan static analysis
composer format            # Format code with Pint
```

## Architecture

Stretch is a Laravel package providing a fluent query builder for Elasticsearch. The package follows Laravel conventions with service provider registration and facade access.

### Layout

Code is grouped into domain modules under `src/Domains/{Domain}/` (namespace `RefactorCircus\Stretch\Domains\{Domain}`), mirroring the legacy app domain-module standard:

- **`Connection`** - `ConnectionServiceProvider`, `Services/ElasticsearchManager` (named connections), `Services/ElasticsearchClient` (wraps the native client), `Contracts/ClientContract`, `Concerns/SwitchesConnections`.
- **`Query`** - `QueryServiceProvider`, `Builders/` (query, bool, range, function score, span, suggest, retriever, multi, scroll), `Contracts/` (query/bool/range/multi builder contracts), `Concerns/` (`IsCacheable`, `TracksLastQuery`), `Support/ElasticPaginator`.
- **`Aggregation`** - `Builders/AggregationBuilder` and `Contracts/AggregationBuilderContract`. No provider: it has no container bindings.

`src/Domains/DomainServiceProvider` registers every domain provider from its private `$providers` array. Package-wide code stays at the top level: `Stretch` (facade root spanning connections, indexes, documents and queries), `Facades/Stretch`, `Exceptions/StretchException`, and `StretchServiceProvider` (config publishing, `DomainServiceProvider`, the `stretch` singleton). Builders are kept in a `Builders/` directory because they are the domain's core types and none of the standard's directory names fit them. New code goes in the domain it belongs to; only genuinely cross-domain code belongs at the top level.

### Core Components

- **`Stretch`** (`src/Stretch.php`) - Main entry point, provides index management, document operations, pipeline/inference/ML management. Accessed via `Stretch` facade.
- **`ElasticsearchQueryBuilder`** (`src/Domains/Query/Builders/ElasticsearchQueryBuilder.php`) - Fluent query builder implementing `QueryBuilderContract`. Created via `Stretch::index()` or `Stretch::query()`.
- **`MultiQueryBuilder`** (`src/Domains/Query/Builders/MultiQueryBuilder.php`) - Executes multiple named queries in a single request via `Stretch::multi()`. Queries are added with `->add('name', callback)` and executed together.
- **`BoolQueryBuilder`** (`src/Domains/Query/Builders/BoolQueryBuilder.php`) - Handles bool queries with must/should/filter/mustNot clauses and boost.
- **`AggregationBuilder`** (`src/Domains/Aggregation/Builders/AggregationBuilder.php`) - Builds aggregations (terms, date histogram, range, stats, metrics) with sub-aggregation support and a `raw()` escape hatch.
- **`RangeQueryBuilder`** (`src/Domains/Query/Builders/RangeQueryBuilder.php`) - Chainable range query methods (gt/gte/lt/lte).
- **`RetrieverBuilder`** (`src/Domains/Query/Builders/RetrieverBuilder.php`) - Composes hybrid search pipelines for ES 8.14+: `standard()`, `knn()`, `rrf()` (weighted entries via `weighted()`, 9.2+), `linear()` (with a `Normalizer` enum), `textSimilarityReranker()`; compound retrievers take `filter:` (array or callback). Misuse throws `InvalidRetrieverException`.
- **`ElasticPaginator`** (`src/Domains/Query/Support/ElasticPaginator.php`) - Extends Laravel's `LengthAwarePaginator` for Elasticsearch results. Use `ElasticPaginator::fromResponse()` to create from query results.

### Service Registration

`StretchServiceProvider` registers `DomainServiceProvider` and the `stretch` singleton (main Stretch service with client and manager). The domain providers register:
- `ConnectionServiceProvider` - `elasticsearch.manager` (multi-connection manager singleton), the default `Elastic\Elasticsearch\Client`, and `ClientContract` (wraps the native client)
- `QueryServiceProvider` - `QueryBuilderContract` and `MultiQueryBuilderContract` bindings

### Query Builder Pattern

The query builder uses a builder pattern with internal arrays (`$query`, `$aggregations`, `$sort`, etc.) that are assembled in `build()` and sent via `execute()`. Multiple queries added without explicit bool wrapping are auto-wrapped in `bool.must`.

### Query Types

- `match()` - Full-text search on a single field
- `matchPhrase()` - Exact phrase matching
- `matchPhrasePrefix()` / `matchBoolPrefix()` - Search-as-you-type (last term is a prefix)
- `multiMatch()` - Full-text search across multiple fields with boosts, fuzziness, type options
- `semantic()` - Semantic/vector search on embedding fields
- `term()` / `terms()` - Exact value matching
- `prefix()` / `regexp()` / `ids()` / `termsSet()` - Term-level queries
- `range()` - Numeric/date range queries (returns chainable RangeQueryBuilder)
- `bool()` - Composite bool queries with must/should/filter/mustNot/boost
- `disMax()` / `constantScore()` / `boosting()` - Compound queries
- `nested()` - Queries on nested object types
- `wildcard()` / `fuzzy()` / `exists()` - Pattern, approximate, and existence queries
- `rankFeature()` / `distanceFeature()` - Boost by numeric feature / proximity (recency, geo)
- `scriptScore()` / `functionScore()` - Custom scoring (script re-score; decay/field_value_factor/random via FunctionScoreBuilder)
- `geoDistance()` / `geoBoundingBox()` / `geoShape()` - Geo queries
- `span()` - Positional/proximity queries via SpanQueryBuilder (spanTerm/spanNear/spanOr/spanNot/spanFirst/spanWithin/spanContaining/spanMulti)
- `percolate()` - Reverse search: match a document against stored queries (alerting)
- `knn()` - k-nearest-neighbor vector search (supports both literal vectors and `query_vector_builder` for server-side embeddings)
- `retriever()` - Modern ES 8.14+ retriever API (standard, kNN, RRF, linear, text similarity reranker)
- `filter()` - Filter context (no scoring, cached)
- `postFilter()` - Applied after aggregations; narrows hits without affecting aggregation buckets (faceted search)
- `delete()` - Executes a `_delete_by_query` using the built query instead of searching; returns ES delete response
- `count()` - Returns the matching document count via `_count` (no hits fetched)

### Search Body / Request Tuning

Builder methods that shape the request beyond the query clause:

- `searchAfter($sortValues)` + `pointInTime($id, $keepAlive)` - Deep pagination past the 10k `from+size` cap. Open a PIT with `Stretch::openPointInTime()`, walk with a deterministic `sort` + `searchAfter`, close with `Stretch::closePointInTime()`. When a PIT is set no `index` is sent.
- `minScore()` - Drop hits below a score threshold
- `explain()` - Per-hit `_explanation` score breakdown
- `terminateAfter($n)` - Early-terminate after N docs per shard
- `rescore($callback, $windowSize, $options)` - Two-phase re-scoring of the top window (chainable)
- `runtimeMappings()` - Query-time computed fields
- `fields()` / `docvalueFields()` - Retrieve formatted/derived fields independent of `_source`
- `searchType()` / `preference()` / `routing()` - Shard routing & consistent scoring (sent as request params, not body)
- `suggest($callback)` - term/phrase/completion suggesters via SuggestBuilder (autocomplete, did-you-mean)

### kNN with Server-Side Embeddings

Pass `null` for the vector parameter and provide `query_vector_builder` in options to let Elasticsearch generate embeddings:

```php
->knn('embedding', null, k: 10, options: [
    'query_vector_builder' => [
        'text_embedding' => [
            'model_id' => 'my-embeddings',
            'model_text' => 'search query',
        ],
    ],
])
```

### Aggregations

- Bucket/metric methods: `terms()`, `dateHistogram()`, `range()`, `histogram()`, `avg()`, `sum()`, `min()`, `max()`, `count()`, `cardinality()`, `topHits()`, `stats()`, `extendedStats()`, `percentiles()`, `geoBounds()`, `geoCentroid()`, `filter()` (filtered bucket), `nested()`
- Pipeline aggregations: `derivative()`, `cumulativeSum()`, `movingFn()`, `bucketScript()`, `bucketSelector()`, `bucketSort()`, `pipelineBucket($type, $path)` (avg/sum/min/max/stats_bucket)
- `raw()` - Escape hatch for any aggregation structure not covered by the builder (filtered aggs, nested aggs, etc.)
- `rawAggregation()` on the query builder - Adds a raw aggregation directly without going through the AggregationBuilder

### Bool Query Boost

The `BoolQueryBuilder` supports a `boost()` method to set a boost factor on the entire bool clause:

```php
->bool(function ($bool) {
    $bool->should(fn ($q) => $q->multiMatch('query', ['title', 'description']))
        ->minimumShouldMatch(1)
        ->boost(0.7);
})
```

### Post Filter

Use `postFilter()` when you want to narrow the returned hits without affecting aggregation buckets (faceted search). Aggregations run against the full query result set; hits are filtered after. Multiple calls are combined under `bool.filter`:

```php
Stretch::index('products')
    ->match('name', 'shoe')
    ->aggregation('colors', fn ($agg) => $agg->terms('color.keyword'))
    ->postFilter(fn ($q) => $q->term('color.keyword', 'red'))
    ->execute();
```

### Delete By Query

Use `delete()` on the query builder to delete all documents matching the built query. Accepts same query clauses as a search. No query = `match_all`.

```php
// via builder (chainable)
Stretch::index('posts')
    ->term('status', 'draft')
    ->delete();

// with range
Stretch::index('logs')
    ->range('created_at')->lt('2024-01-01')
    ->delete();

// via Stretch facade (callback style)
Stretch::deleteByQuery('posts', fn ($q) => $q->term('status', 'draft'));
```

Response contains `deleted`, `total`, `failures`, etc. (standard ES `_delete_by_query` shape).

### Track Total Hits

Use `trackTotalHits()` to get accurate total hit counts beyond the default 10,000 cap:

```php
->trackTotalHits()      // true for exact count
->trackTotalHits(5000)  // integer threshold
```

### Update By Query / PIT / Debug APIs

```php
// Bulk update matching docs via script
Stretch::updateByQuery('posts',
    fn ($q) => $q->term('status', 'draft'),
    ['source' => "ctx._source.status = 'archived'"],
    ['conflicts' => 'proceed'],
);

// Point-in-time for consistent deep paging
$pit = Stretch::openPointInTime('posts', '1m')['id'];
// ... walk with ->pointInTime($pit)->searchAfter(...) ...
Stretch::closePointInTime($pit);

// Debug tooling
Stretch::analyze(['analyzer' => 'standard', 'text' => 'Quick Fox'], index: 'posts');
Stretch::explain('posts', '1', fn ($q) => $q->match('title', 'laravel'));
Stretch::termvectors('posts', '1', ['title'], ['term_statistics' => true]);
```

### Scroll API

`Stretch::scroll($index, $keepAlive)` returns a `ScrollBuilder` (extends the query
builder, full DSL available) for streaming an entire result set. Two generators:
`cursor()` (one hit at a time) and `batches()` (a page at a time). Opens the scroll
on first fetch, clears it automatically on completion or abandonment. Prefer PIT +
`searchAfter` for user-facing deep paging; use scroll for exports/bulk reprocessing.

```php
foreach (Stretch::scroll('posts')->term('status', 'published')->cursor() as $hit) {
    // process each document
}
```

### Ingest Pipelines

CRUD operations for Elasticsearch ingest pipelines:

```php
Stretch::putPipeline('my-pipeline', ['description' => '...', 'processors' => [...]]);
Stretch::getPipeline('my-pipeline');
Stretch::deletePipeline('my-pipeline');
```

### Inference Endpoints

CRUD operations for Elasticsearch inference endpoints (ML model deployment):

```php
Stretch::putInferenceEndpoint('my-embeddings', 'text_embedding', [
    'service' => 'elasticsearch',
    'service_settings' => ['model_id' => '.multilingual-e5-small'],
]);
Stretch::getInferenceEndpoint('my-embeddings');
Stretch::deleteInferenceEndpoint('my-embeddings');
Stretch::inference('my-embeddings', ['warm up'], timeout: '120s'); // run it once
```

`Stretch::aliasTargets('posts')` lists the indices an alias points at (`[]` when missing).

### ML / Trained Models

Get deployment stats for trained ML models:

```php
Stretch::getTrainedModelStats('.multilingual-e5-small');
```

### Multi-Connection Support

Multiple Elasticsearch connections can be configured in `config/stretch.php` under `connections`. Switch connections via `Stretch::connection('name')` or `$queryBuilder->connection('name')`.

### Caching

Query result caching is provided via the `IsCacheable` trait (`src/Domains/Query/Concerns/IsCacheable.php`), used by both `ElasticsearchQueryBuilder` and `MultiQueryBuilder`.

- Enable caching: `->cache()` or `->setCacheEnabled(true)`
- Set TTL (stale-while-revalidate): `->setCacheTtl([300, 600])` (fresh for 5 min, stale for 10 min)
- Custom cache store: `->setCacheStore('redis')`
- Custom prefix: `->setCachePrefix('myapp:')`
- Clear cache before execution: `->clearCache()`

Configuration defaults are in `config/stretch.php` under the `cache` key.

### Configuration

The `config/stretch.php` file includes:
- `default` - Default connection name
- `connections` - Multi-connection Elasticsearch settings (hosts, auth, SSL verification, connect/request timeouts)
- `query` - Default size, max size
- `aggregations` - Max buckets, default size
- `logging` - Enabled flag, log channel, query logging, slow query threshold
- `cache` - Enabled-by-default flag, TTL, prefix, store settings

<!-- ring-master:start -->
## Ring Master

- Specs, product docs and local standards live in `docs/agent/`. Shared standards come from `vendor/` through `docs/agent/standards.index.yml`; read the matching standards before changing code.
- Workflow: `/ring-master-shape-spec` → `/ring-master-write-spec` → `/ring-master-create-tasks` → `/ring-master-implement` → `/ring-master-verify-spec`.
- Done means `composer test` passes. When work must break a standard, add a row to `docs/agent/standards-feedback.md`.
- Keep this checkout on `main`: other packages' jobs build against it. Never switch branches, commit or stash here; do any change that is not a factory job (which makes its own) in a worktree beside the package: `git worktree add ../<Package>--<slug> -b <branch> origin/main`, removed once it is merged.
<!-- ring-master:end -->
