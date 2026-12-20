<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Runner;

use PHPUnit\Framework\TestCase;

final class EnsCommandTest extends TestCase
{
    private string $outcomePath;

    protected function setUp(): void
    {
        $this->outcomePath = sys_get_temp_dir() . '/ensemble-ens-test-' . bin2hex(random_bytes(6)) . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->outcomePath);
    }

    public function testWritesAnAllowedTestResult(): void
    {
        [$code, $output] = $this->runCommand('test pass', 'test_passed,test_failed,blocked');
        self::assertSame(0, $code, $output);

        $data = json_decode((string) file_get_contents($this->outcomePath), true);
        self::assertSame('test_passed', $data['outcome']);
    }

    public function testQueuesAnAgentComment(): void
    {
        $commentPath = sys_get_temp_dir() . '/ensemble-comment-test-' . bin2hex(random_bytes(6)) . '.jsonl';
        $bin = dirname(__DIR__, 4) . '/bin/ens';
        $line = sprintf(
            'ENS_COMMENT_FILE=%s %s %s comment --body %s',
            escapeshellarg($commentPath),
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
            escapeshellarg('A refinement from the coder'),
        );
        exec($line . ' 2>&1', $output, $code);
        $data = json_decode((string) file_get_contents($commentPath), true);
        @unlink($commentPath);

        self::assertSame(0, $code, implode("\n", $output));
        self::assertSame('A refinement from the coder', $data['body']);
    }

    public function testWritesAnAllowedBlockWithReason(): void
    {
        [$code, $output] = $this->runCommand('block --reason "Need clarification"', 'blocked,unblocked');
        self::assertSame(0, $code, $output);

        $data = json_decode((string) file_get_contents($this->outcomePath), true);
        self::assertSame('blocked', $data['outcome']);
        self::assertSame('Need clarification', $data['reason']);
    }

    public function testWritesAnAllowedUnblockWithReason(): void
    {
        [$code, $output] = $this->runCommand('unblock --reason "Use a smaller plan"', 'blocked,unblocked');
        self::assertSame(0, $code, $output);

        $data = json_decode((string) file_get_contents($this->outcomePath), true);
        self::assertSame('unblocked', $data['outcome']);
        self::assertSame('Use a smaller plan', $data['reason']);
    }

    public function testRequiresAReasonForAFailure(): void
    {
        [$code] = $this->runCommand('test fail', 'test_passed,test_failed,blocked');

        self::assertNotSame(0, $code);
        self::assertFileDoesNotExist($this->outcomePath);
    }

    public function testWritesStructuredFindingsForATestFailure(): void
    {
        [$code, $output] = $this->runCommand(
            'test fail --reason "tests are red" --finding "login failing" --finding "audit missing"',
            'test_passed,test_failed,blocked',
        );
        self::assertSame(0, $code, $output);

        $data = json_decode((string) file_get_contents($this->outcomePath), true);
        self::assertSame('test_failed', $data['outcome']);
        self::assertSame(['login failing', 'audit missing'], $data['findings']);
    }

    public function testHelpDoesNotQueueAComment(): void
    {
        $commentPath = sys_get_temp_dir() . '/ensemble-comment-test-' . bin2hex(random_bytes(6)) . '.jsonl';
        $bin = dirname(__DIR__, 4) . '/bin/ens';
        $line = sprintf(
            'ENS_COMMENT_FILE=%s %s %s comment --help',
            escapeshellarg($commentPath),
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
        );
        exec($line . ' 2>&1', $output, $code);
        self::assertSame(0, $code, implode("\n", $output));
        self::assertFileDoesNotExist($commentPath);
    }

    public function testRejectsAnOutcomeOutsideTheStage(): void
    {
        [$code] = $this->runCommand('review approve', 'test_passed,test_failed,blocked');

        self::assertNotSame(0, $code);
        self::assertFileDoesNotExist($this->outcomePath);
    }

    /** @return array{0: int, 1: string} */
    private function runCommand(string $command, string $allowed): array
    {
        $bin = dirname(__DIR__, 4) . '/bin/ens';
        $line = sprintf(
            'ENS_OUTCOME_FILE=%s ENS_ALLOWED_OUTCOMES=%s %s %s %s',
            escapeshellarg($this->outcomePath),
            escapeshellarg($allowed),
            escapeshellarg(PHP_BINARY),
            escapeshellarg($bin),
            $command,
        );
        exec($line . ' 2>&1', $output, $code);

        return [$code, implode("\n", $output)];
    }
}
