<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Tests\Cli;

use Develate\AntigravityCli\Cli\CommandRunner;
use Develate\AntigravityCli\Exception\AntigravityNotFound;
use Develate\AntigravityCli\Exception\ProcessTimedOut;
use PHPUnit\Framework\TestCase;

final class CommandRunnerTest extends TestCase
{
    public function test_a_timeout_is_not_reported_as_a_missing_binary(): void
    {
        try {
            (new CommandRunner('/bin/sh'))->tryRun(['-c', 'exec sleep 5', 'secret-token'], 0.1);
            self::fail('The deadline must stop the command.');
        } catch (ProcessTimedOut $exception) {
            self::assertStringContainsString('0.1 seconds', $exception->getMessage());
            self::assertStringNotContainsString('secret-token', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public function test_a_missing_binary_is_still_reported_as_missing(): void
    {
        $this->expectException(AntigravityNotFound::class);
        (new CommandRunner('/nonexistent/agy'))->tryRun(['models']);
    }
}
