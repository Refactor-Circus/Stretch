<p align="center">
    <img src="art/icon.png" width="160" alt="Stretch icon">
</p>

# Stretch - Laravel Elasticsearch Query Builder

A fluent, intuitive Laravel package for building Elasticsearch queries with comprehensive support for all major query types, aggregations, and advanced features.

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 12 or 13
- The Elasticsearch PHP client 8 or 9

## Installation

Install the package via Composer:

```bash
composer require refactor-circus/stretch
```

Publish the configuration file:

```bash
php artisan vendor:publish --tag="stretch-config"
```

## Configuration

Configure your Elasticsearch connection in your `.env` file:

```env
ELASTICSEARCH_HOST=localhost:9200
ELASTICSEARCH_USERNAME=your_username
ELASTICSEARCH_PASSWORD=your_password
```

## Basic Usage

```php
use RefactorCircus\Stretch\Facades\Stretch;

// Full-text search
$results = Stretch::index('posts')
    ->match('title', 'Laravel')
    ->sort('created_at', 'desc')
    ->size(20)
    ->execute();

// Bool query with filters
$results = Stretch::index('posts')
    ->bool(function ($bool) {
        $bool->must(fn($q) => $q->match('title', 'Laravel'));
        $bool->filter(fn($q) => $q->term('status', 'published'));
        $bool->filter(fn($q) => $q->range('created_at')->gte('2024-01-01'));
    })
    ->execute();

// Aggregations
$results = Stretch::index('orders')
    ->aggregation('by_category', fn($agg) =>
        $agg->terms('category.keyword')
            ->size(10)
            ->subAggregation('avg_total', fn($sub) => $sub->avg('total'))
    )
    ->execute();
```

## Documentation

| Document | Description |
|----------|-------------|
| [Configuration](docs/configuration.md) | Connection setup, all config options, env vars, multiple connections |
| [Queries](docs/queries.md) | All query types: match, multi_match, term-level, range, bool, compound, geo, span, percolate, count |
| [Scoring](docs/scoring.md) | rank_feature, distance_feature, script_score, function_score (decay, field_value_factor, random) |
| [Search Tuning](docs/search-tuning.md) | min_score, rescore, runtime fields, field selection, suggesters, request routing |
| [Aggregations](docs/aggregations.md) | Bucket, metric, geo, and pipeline aggregations, sub-aggregations, raw escape hatch |
| [Hybrid Search](docs/hybrid-search.md) | kNN vector search, server-side embeddings, Retriever API, RRF |
| [Multi-Search](docs/multi-search.md) | Execute multiple queries in a single request |
| [Caching](docs/caching.md) | Cache setup, TTL, stale-while-revalidate, cache stores |
| [Index Management](docs/index-management.md) | Index/document CRUD, update-by-query, PIT, analyze/explain/termvectors, bulk, pipelines, inference, ML |
| [ES\|QL](docs/esql.md) | Run ES\|QL queries, with parameters and a server-side timeout |
| [Pagination](docs/pagination.md) | ElasticPaginator, deep paging with search_after + point-in-time, Scroll API |
| [Synonyms](docs/synonyms.md) | Manage synonym sets and rules via the Synonyms API |

## Auditing and analytics

With [Keystone](https://github.com/Refactor-Circus/Keystone) 4.1 or later installed, each change to the cluster fires action events: to its indexes, mappings, aliases, templates, pipelines, synonyms and inference endpoints, a reindex, and an update or delete by query. Searches and single or bulk document writes fire none. They are `ClusterChangingActionEvent`, then `ClusterChangedActionEvent` or `ClusterChangingFailedActionEvent`, with the operation and the name of what it was done to, never a body. An exception still reaches the caller. Stretch does not require Keystone: without it no event is fired.

| Flag | Config switch in `config/stretch.php` | Default | What it covers |
|---|---|---|---|
| `stretch.keen` | `audit.enabled` (`STRETCH_AUDIT_ENABLED`) | on | [Keen](https://github.com/Refactor-Circus/Keen) recording them in its audit log. One value for everyone |
| `stretch.spotlight` | `spotlight.enabled` (`STRETCH_SPOTLIGHT_ENABLED`) | on | [Spotlight](https://github.com/Refactor-Circus/Spotlight) tracking the events in `spotlight.events`, for signed-in users |

With [Laravel Pennant](https://laravel.com/docs/pennant) installed the flag decides and the config switch is only its starting value. Without it the config switch decides. Each does nothing until the package it is for is installed.

## Testing

```bash
composer test
```

## Security

If you discover any security-related issues, please message instead of using the issue tracker.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
