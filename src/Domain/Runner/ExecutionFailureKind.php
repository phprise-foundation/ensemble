<?php

declare(strict_types=1);

namespace App\Domain\Runner;

enum ExecutionFailureKind: string
{
    case Budget = 'budget';
    case Context = 'context';
    case Loop = 'loop';
    case Timeout = 'timeout';
    case MissingResult = 'missing_result';
    case InvalidResult = 'invalid_result';
    case AgentBlocked = 'agent_blocked';
    case PublishFailed = 'publish_failed';
    case Infrastructure = 'infrastructure';
    case Other = 'other';
}
