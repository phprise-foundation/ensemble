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

    public function testUsesTheEscalatedModelFromTheRunContext(): void
    {
        $directory = sys_get_temp_dir() . '/ensemble-warden-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $capture = $directory . '/arguments.txt';
        file_put_contents(
            $directory . '/open-warden',
            "#!/bin/sh\nprintf '%s\\n' \"$@\" > " . escapeshellarg($capture) . "\nexit 0\n",
        );
        chmod($directory . '/open-warden', 0o755);
        $previous = (string) getenv('PATH');
        putenv('PATH=' . $directory . ':' . $previous);

        try {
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
                1_000_000,
                '',
                '',
                [],
                'ens26.1-plus',
            );

            $outcome = $executor->execute($agent, sys_get_temp_dir(), 'prompt', $context);

            self::assertTrue($outcome->ok);
            $arguments = file($capture, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            self::assertIsArray($arguments);
            self::assertSame('deepseek/deepseek-flash', $arguments[array_search('--model', $arguments, true) + 1]);
            self::assertSame('256000', $arguments[array_search('--context-window', $arguments, true) + 1]);
        } finally {
            putenv('PATH=' . $previous);
            @unlink($capture);
            @unlink($directory . '/open-warden');
            @rmdir($directory);
        }
    }

    public function testPassesTheEconomyWindowAndOutputCapToTheWarden(): void
    {
        $directory = sys_get_temp_dir() . '/ensemble-warden-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $capture = $directory . '/arguments.txt';
        file_put_contents(
            $directory . '/open-warden',
            "#!/bin/sh\nprintf '%s\\n' \"$@\" > " . escapeshellarg($capture) . "\nexit 0\n",
        );
        chmod($directory . '/open-warden', 0o755);
        $previous = (string) getenv('PATH');
        putenv('PATH=' . $directory . ':' . $previous);

        try {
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
                1_000_000,
            );

            $outcome = $executor->execute($agent, sys_get_temp_dir(), 'prompt', $context);

            self::assertTrue($outcome->ok);
            $arguments = file($capture, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            self::assertIsArray($arguments);
            self::assertSame('balanced', $arguments[array_search('--economy', $arguments, true) + 1]);
            self::assertSame('128000', $arguments[array_search('--context-window', $arguments, true) + 1]);
            self::assertSame('32000', $arguments[array_search('--max-output', $arguments, true) + 1]);
        } finally {
            putenv('PATH=' . $previous);
            @unlink($capture);
            @unlink($directory . '/open-warden');
            @rmdir($directory);
        }
    }
}
