# Stretch: revive dead nodes and name the error behind "No alive nodes"

## Why

A host app's queued export failed almost every job with `Delete by query failed: No alive nodes. All
the 1 nodes seem to be down.` while the cluster was healthy. The elastic transport marks a node dead
on any network failure, a timeout included, and its default strategy (`NoResurrect`) never revives
it. `ElasticsearchManager` caches one client per connection for the life of the process, so on a
one-host connection (an Elastic Cloud endpoint) one slow request failed every later request in that
worker, and the message dropped the network error that started it. The stock
`ElasticsearchResurrect` pings with an unauthenticated `HEAD /`, which a secured cluster answers 401,
so it would never revive one either.

## Scope

1. Every client the manager builds uses a `SimpleNodePool` with `AlwaysResurrect`: a dead node is
   revived on the next request, without a ping.
2. A connection may declare `retries` (`ELASTICSEARCH_RETRIES`); applied only when declared, set on
   the transport after `build()` because `ClientBuilder` reads 0 as unset.
3. When the transport runs out of retries, the `StretchException` message appends the network error
   behind it (`Exceeded maximum number of retries (1): cURL error 28: …`).
4. `config/stretch.php`, `docs/configuration.md` and the changelog describe it.

## Acceptance criteria

- A second request on a connection whose first failed at the network level reaches the network again
  and fails with its own error, not "No alive nodes".
- A request that runs out of retries names the network error.
- `retries => 0` sends a request once.

## Verification

Red first: with the node pool line removed, the three new tests fail with `No alive nodes. All the 1
nodes seem to be down.` (the production message).
