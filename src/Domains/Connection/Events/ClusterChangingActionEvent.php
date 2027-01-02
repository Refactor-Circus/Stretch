<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Connection\Events;

use Illuminate\Foundation\Events\Dispatchable;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Stretch\Domains\Connection\Enums\ClusterOperation;

/**
 * The cluster is about to be changed. `$change` is the operation's name, and
 * `$target` what it is done to, such as an index.
 */
final class ClusterChangingActionEvent implements ActionStartingEvent
{
    use Dispatchable;

    public function __construct(
        public ClusterOperation $operation,
        public string $change,
        public string $target,
    ) {}
}
