<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Connection\Events;

use Illuminate\Foundation\Events\Dispatchable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Stretch\Domains\Connection\Enums\ClusterOperation;

/**
 * The cluster was changed. `$change` is the operation's name, and `$target`
 * what it was done to, such as an index.
 */
final class ClusterChangedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;

    public function __construct(
        public ClusterOperation $operation,
        public string $change,
        public string $target,
    ) {}
}
