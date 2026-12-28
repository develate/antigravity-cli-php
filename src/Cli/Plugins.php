<?php

declare(strict_types=1);

namespace Develate\AntigravityCli\Cli;

use Develate\AntigravityCli\Exception\InvalidOptions;

/**
 * `agy plugin`.
 */
final readonly class Plugins
{
    public function __construct(private CommandRunner $runner)
    {
    }

    /**
     * The installed plugin names, enabled or not.
     *
     * A listing in an unrecognised layout is returned as its raw lines.
     *
     * @return list<string>
     */
    public function list(): array
    {
        $lines = $this->runner->run(['plugin', 'list'])->lines();

        if (stripos($lines[0] ?? '', 'No plugins installed') === 0) {
            return [];
        }
        if (stripos($lines[0] ?? '', 'Installed plugins:') !== 0) {
            return $lines;
        }

        $names = [];
        foreach ($lines as $line) {
            if (preg_match('/^- (.+) \([^()]*\)$/', $line, $matches) === 1) {
                $names[] = $matches[1];
            }
        }

        return $names;
    }

    /**
     * Install and enable a plugin. Its hooks become active immediately: the
     * review step of the interactive `/plugin` command does not apply here.
     */
    public function install(string $target): CommandOutput
    {
        self::assertTarget($target);

        return $this->runner->run(['plugin', 'install', $target], 300.0);
    }

    public function uninstall(string $name): CommandOutput
    {
        self::assertTarget($name);

        return $this->runner->run(['plugin', 'uninstall', $name]);
    }

    public function enable(string $name): CommandOutput
    {
        self::assertTarget($name);

        return $this->runner->run(['plugin', 'enable', $name]);
    }

    public function disable(string $name): CommandOutput
    {
        self::assertTarget($name);

        return $this->runner->run(['plugin', 'disable', $name]);
    }

    public function validate(?string $path = null): CommandOutput
    {
        return $this->runner->run($path === null ? ['plugin', 'validate'] : ['plugin', 'validate', $path]);
    }

    private static function assertTarget(string $target): void
    {
        if (trim($target) === '') {
            throw new InvalidOptions('A plugin name must not be empty.');
        }
    }
}
