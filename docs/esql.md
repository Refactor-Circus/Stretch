# ES|QL

`esql()` runs an [ES|QL](https://www.elastic.co/docs/reference/query-languages/esql) query and returns its tabular result. ES|QL only reads: it has no command that writes documents or changes an index.

```php
use RefactorCircus\Stretch\Facades\Stretch;

$result = Stretch::esql('FROM orders | STATS total = SUM(amount) BY status | SORT total DESC');

$result['columns']; // [['name' => 'total', 'type' => 'double'], ['name' => 'status', 'type' => 'keyword']]
$result['values'];  // [[1250.0, 'paid'], [310.5, 'refunded']]
```

## Options

The second argument is merged into the request body, so anything the query API accepts can be passed: `params`, `filter`, `locale`, `time_zone`. The query itself cannot be replaced through it.

```php
Stretch::esql('FROM orders | WHERE status == ? | LIMIT 10', ['params' => ['paid']]);

// Only documents the Query DSL filter matches
Stretch::esql('FROM orders | STATS COUNT(*)', [
    'filter' => ['range' => ['created_at' => ['gte' => 'now-7d']]],
]);
```

## Timeouts

Pass a timeout in milliseconds as the third argument. The query then runs through the async query API; when it has not finished in time it is cancelled on the cluster and a `StretchException` is thrown.

```php
Stretch::esql('FROM logs-* | STATS COUNT(*) BY host', [], 5000);
```

## Other connections

```php
Stretch::connection('analytics')->esql('FROM events | LIMIT 5');
```

## Requirements and limits

- `elasticsearch/elasticsearch` 8.11 or later, and 8.13 or later for the timeout. An older client throws a `StretchException`.
- Elasticsearch returns at most 1,000 rows unless the query has its own `LIMIT`, and never more than the cluster's `esql.query.result_truncation_max_size` (10,000 by default).
- The API key or user needs the `read` index privilege on every index the query names.
