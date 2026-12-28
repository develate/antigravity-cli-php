<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Tests\Cli;

use Develate\AntigravityCli\Cli\CommandOutput;
use Develate\AntigravityCli\Cli\CommandRunner;
use Develate\AntigravityCli\Cli\Plugins;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PluginsTest extends TestCase
{
    #[DataProvider('listings')]
    public function test_list_returns_only_plugin_names(string $stdout, array $expected): void
    {
        $runner = $this->createMock(CommandRunner::class);
        $runner->expects(self::once())->method('run')->with(['plugin', 'list'])->willReturn(new CommandOutput(0, $stdout, ''));

        self::assertSame($expected, (new Plugins($runner))->list());
    }

    public static function listings(): iterable
    {
        yield 'installed' => [
            "Installed plugins:\n- demo (disabled, 1.0.0)\n    Source:     antigravity\n    Components: 1 skill\n"
            ."- hooked (enabled, 1.0.0)\n    Source:     antigravity\n    Components: 1 skill, 1 hook\n",
            ['demo', 'hooked'],
        ];
        yield 'none' => ["No plugins installed.\n", []];
        yield 'silent' => ['', []];
        yield 'unrecognised' => ["demo\nhooked\n", ['demo', 'hooked']];
    }

    #[DataProvider('validationTargets')]
    public function test_validation_forwards_the_target_as_one_argument(?string $target): void
    {
        $runner = $this->createMock(CommandRunner::class);
        $output = new CommandOutput(0, 'valid', '');
        $runner->expects(self::once())->method('run')
            ->with($target === null ? ['plugin', 'validate'] : ['plugin', 'validate', $target])
            ->willReturn($output);

        self::assertSame($output, (new Plugins($runner))->validate($target));
    }

    public static function validationTargets(): iterable
    {
        yield 'current directory' => [null];
        yield 'directory' => ['/srv/my plugin'];
        yield 'ZIP' => ['/srv/my plugin.zip'];
        yield 'GitHub URL' => ['https://github.com/example/plugin'];
    }
}
