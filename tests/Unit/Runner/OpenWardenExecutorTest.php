<?php

declare(strict_types=1);

namespace App\Tests\Unit\Runner;

use App\Domain\Runner\AgentRunContext;
use App\Domain\Team\Agent;
use App\Domain\Team\AgentId;
use App\Domain\Team\TeamId;
use App\Domain\Tenancy\WorkspaceId;
use App\Infrastructure\Model\YamlModelCatalog;
use App\Infrastructure\Runner\OpenWardenExecutor;
use PHPUnit\Framework\TestCase;

final class OpenWardenExecutorTest extends TestCase
{
    public function testRefusesToRunWithoutABudget(): void
    {
        $executor = new OpenWardenExecutor(
            (new YamlModelCatalog(dirname(__DIR__, 3) . '/config/models.yaml'))->load(),
        );
        $agent = new Agent(AgentId::generate(), WorkspaceId::generate(), TeamId::generate(), 'Coder');
        $context = new AgentRunContext(
            '/tmp/ensemble-test-outcome',
            'Coding',
            'Developer',
            [],
            '/tmp/ensemble-test-comment',
            '/tmp/ensemble-test-description',
            0,
        );

        $outcome = $executor->execute($agent, sys_get_temp_dir(), 'prompt', $context);

        self::assertFalse($outcome->ok);
        self::assertSame('the run has no budget available', $outcome->message);
    }
}
