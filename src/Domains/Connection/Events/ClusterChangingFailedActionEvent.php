<?php

declare(strict_types=1);

namespace RefactorCircus\Stretch\Domains\Connection\Events;

use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use RefactorCircus\Stretch\Domains\Connection\Enums\ClusterOperation;
use Throwable;

/**
 * A change announced by `ClusterChangingActionEvent` failed. Carries what
 * that event does, plus the exception, which still reaches the caller.
 */
final class ClusterChangingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;

    public function __construct(
        public Throwable $exception,
        public ClusterOperation $operation,
        public string $change,
        public string $target,
    ) {}
}
