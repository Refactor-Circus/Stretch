<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Connection\Support;

use Elastic\Transport\NodePool\Node;
use Elastic\Transport\NodePool\Resurrect\ResurrectInterface;

/**
 * Brings a node marked dead straight back.
 *
 * The transport marks a node dead on any network failure (a timeout
 * included). Its default strategy never revives one, and the client is cached
 * per connection for the life of the process, so on a one-host connection (an
 * Elastic Cloud endpoint, a load balancer) a single slow request failed every
 * later request in that worker with "No alive nodes". The stock
 * `ElasticsearchResurrect` pings with an unauthenticated `HEAD /`, which a
 * secured cluster answers 401, so it never revives one either.
 *
 * Reviving without a ping costs nothing here: the next request is the probe,
 * and a cluster that really is down fails it with its own error.
 */
final class AlwaysResurrect implements ResurrectInterface
{
    public function ping(Node $node): bool
    {
        return true;
    }
}
