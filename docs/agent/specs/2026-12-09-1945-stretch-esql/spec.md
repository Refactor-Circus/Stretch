# Stretch: run ES|QL queries

## Why

Dromedary is gaining Elasticsearch as a data source and queries it with ES|QL, because ES|QL returns columns and rows and cannot write. Stretch is the suite's Elasticsearch client and has no way to call `POST /_query`.

## Scope

One method, `esql(string $query, array $options = [], ?int $timeoutMs = null): array`, on `ClientContract`, `ElasticsearchClient`, `Stretch` and the facade. No query builder for ES|QL, no result object: the raw response is returned, as every other client method does.

## Acceptance criteria

1. `esql($query)` sends `{"query": $query}` to `POST /_query` and returns the response as an array.
2. `$options` are merged into the request body; an option named `query` never replaces the query.
3. With `$timeoutMs`, the request goes to the async query API with `wait_for_completion_timeout` of that many milliseconds and `keep_on_completion: false`.
4. When the async response has `is_running: true`, the query is deleted by its id (which cancels it) and a `StretchException` saying it timed out is thrown. A failure to delete does not replace that exception.
5. Any other failure, including an installed client too old to have ES|QL endpoints, is thrown as a `StretchException` that keeps the original as `previous`.
6. Query logging and slow-query logging apply as they do to `search()`.
7. `Stretch::esql()` and `Stretch::connection($name)->esql()` pass through to the client.
8. `docs/esql.md`, the README table and the changelog describe it.

## Out of scope

Cursor-style paging of async results, `format` other than JSON, ES|QL views.
