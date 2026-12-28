<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Tests\Cli;

use Develate\AntigravityCli\Cli\CommandOutput;
use Develate\AntigravityCli\Cli\CommandRunner;
use Develate\AntigravityCli\Cli\Mcp;
use Develate\AntigravityCli\Exception\InvalidOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class McpTest extends TestCase
{
    #[DataProvider('commands')]
    public function test_commands(string $method, array $arguments, array $expected): void
    {
        $runner = $this->createMock(CommandRunner::class);
        $output = new CommandOutput(0, 'done', 'diagnostics');
        $runner->expects(self::once())->method('run')->with($expected)->willReturn($output);

        self::assertSame($output, (new Mcp($runner))->{$method}(...$arguments));
    }

    public static function commands(): iterable
    {
        yield ['add', ['fs', ['npx', '-y', 'server', '/work space']], ['mcp', 'add', 'fs', '--', 'npx', '-y', 'server', '/work space']];
        yield ['addStdio', ['fs', 'docker', ['run', '-i', 'server'], ['TOKEN' => 'a=b c']], ['mcp', 'add', '--type=stdio', '--env=TOKEN=a=b c', 'fs', '--', 'docker', 'run', '-i', 'server']];
        yield ['addHttp', ['api', 'https://example.com/mcp', ['Authorization' => 'Bearer token']], ['mcp', 'add', '--type=http', '--header=Authorization: Bearer token', 'api', '--', 'https://example.com/mcp']];
        yield ['addHttp', ['v6', 'http://[::1]:8080/mcp?next=a@b:'], ['mcp', 'add', '--type=http', 'v6', '--', 'http://[::1]:8080/mcp?next=a@b:']];
        yield ['add', ['sock', ['unix:///tmp/mcp.sock'], [], [], 'http'], ['mcp', 'add', '--type=http', 'sock', '--', 'unix:///tmp/mcp.sock']];
        foreach (['remove', 'enable', 'disable'] as $method) {
            yield [$method, ['api'], ['mcp', $method, 'api']];
        }
    }

    #[DataProvider('listings')]
    public function test_list_returns_only_server_names(string $stdout, array $expected): void
    {
        $runner = $this->createMock(CommandRunner::class);
        $runner->expects(self::once())->method('run')->with(['mcp', 'list'])->willReturn(new CommandOutput(0, $stdout, ''));

        self::assertSame($expected, (new Mcp($runner))->list());
    }

    public static function listings(): iterable
    {
        yield 'table' => [
            "NAME       TYPE   STATUS    COMMAND/URL\n"
            ."api        http   enabled   https://example.com/mcp\n"
            ."my server  stdio  disabled  npx -y server\n"
            ."NAME       http   enabled   https://example.com/other\n",
            ['api', 'my server', 'NAME'],
        ];
        yield 'header only' => ["NAME  TYPE  STATUS  COMMAND/URL\n", []];
        yield 'older lines' => ["- api: https://example.com/mcp\n* fs npx server\n", ['api', 'fs']];
        yield 'empty' => ["No MCP servers configured.\n", []];
    }

    public function test_a_rejected_url_is_not_repeated_in_the_message(): void
    {
        try {
            (new Mcp($this->createStub(CommandRunner::class)))->addHttp('x', 'https://user:hunter2@example.com/mcp');
            self::fail('A URL with credentials must be rejected.');
        } catch (InvalidOptions $exception) {
            self::assertStringNotContainsString('hunter2', $exception->getMessage());
        }
    }

    #[DataProvider('invalidOptions')]
    public function test_invalid_options_do_not_start_a_process(string $method, array $arguments): void
    {
        $runner = $this->createMock(CommandRunner::class);
        $runner->expects(self::never())->method('run');
        $this->expectException(InvalidOptions::class);
        (new Mcp($runner))->{$method}(...$arguments);
    }

    public static function invalidOptions(): iterable
    {
        yield ['add', ['x', []]];
        yield ['add', ['x', ['']]];
        yield ['add', ['x', ['cmd', 123]]];
        yield ['add', ['x', ['cmd'], [], [], 'sse']];
        yield ['addStdio', ['x', 'cmd', [], ['BAD=KEY' => 'value']]];
        yield ['addStdio', ['x', 'cmd', [], ['KEY' => false]]];
        yield ['addHttp', ['x', 'file:///tmp/server']];
        yield ['addHttp', ['x', 'https://user:pw@example.com/mcp']];
        yield ['addHttp', ['x', 'https://example.com:/mcp']];
        yield ['add', ['x', ['https://token@example.com/mcp'], [], [], 'http']];
        yield ['addHttp', ['x', 'https://example.com', ['Bad:Name' => 'value']]];
        yield ['addHttp', ['x', 'https://example.com', ['Authorization' => "value\r\ninjected: yes"]]];
        foreach (['add', 'remove', 'enable', 'disable'] as $method) {
            yield [$method, $method === 'add' ? ['--help', ['cmd']] : ['--help']];
        }
    }
}
