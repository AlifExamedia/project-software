<?php

namespace App\Services\Terminals;

use App\Services\Herd\Project;

/**
 * The command buttons, and how a command is turned into the shell line that runs it.
 */
class CommandCatalog
{
    /**
     * @var array<string, array{label: string, group: 'artisan'|'composer'|'npm', arguments: string, destructive: bool}>
     */
    private const array PRESETS = [
        'optimize' => ['label' => 'optimize', 'group' => 'artisan', 'arguments' => 'optimize', 'destructive' => false],
        'optimize-clear' => ['label' => 'optimize:clear', 'group' => 'artisan', 'arguments' => 'optimize:clear', 'destructive' => false],
        'queue-work' => ['label' => 'queue:work', 'group' => 'artisan', 'arguments' => 'queue:work', 'destructive' => false],
        'storage-link' => ['label' => 'storage:link', 'group' => 'artisan', 'arguments' => 'storage:link', 'destructive' => false],
        'migrate' => ['label' => 'migrate', 'group' => 'artisan', 'arguments' => 'migrate', 'destructive' => false],
        'migrate-fresh' => ['label' => 'migrate:fresh', 'group' => 'artisan', 'arguments' => 'migrate:fresh', 'destructive' => true],
        'migrate-fresh-seed' => ['label' => 'migrate:fresh --seed', 'group' => 'artisan', 'arguments' => 'migrate:fresh --seed', 'destructive' => true],
        'db-seed' => ['label' => 'db:seed', 'group' => 'artisan', 'arguments' => 'db:seed', 'destructive' => false],
        'composer-install' => ['label' => 'composer install', 'group' => 'composer', 'arguments' => 'install', 'destructive' => false],
        'composer-dump-autoload' => ['label' => 'composer dump-autoload', 'group' => 'composer', 'arguments' => 'dump-autoload', 'destructive' => false],
        'npm-install' => ['label' => 'npm install', 'group' => 'npm', 'arguments' => 'install', 'destructive' => false],
        'npm-run-dev' => ['label' => 'npm run dev', 'group' => 'npm', 'arguments' => 'run dev', 'destructive' => false],
        'npm-run-build' => ['label' => 'npm run build', 'group' => 'npm', 'arguments' => 'run build', 'destructive' => false],
    ];

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys(self::PRESETS);
    }

    /**
     * @return list<array{key: string, label: string, group: 'artisan'|'composer'|'npm', destructive: bool}>
     */
    public function presets(): array
    {
        $presets = [];

        foreach (self::PRESETS as $key => $preset) {
            $presets[] = [
                'key' => $key,
                'label' => $preset['label'],
                'group' => $preset['group'],
                'destructive' => $preset['destructive'],
            ];
        }

        return $presets;
    }

    public function label(string $key): string
    {
        return self::PRESETS[$key]['label'];
    }

    /**
     * Whether the project has the file the preset needs (artisan, composer.json or package.json).
     */
    public function isAvailableFor(string $key, Project $project): bool
    {
        return match (self::PRESETS[$key]['group']) {
            'artisan' => $project->hasArtisan,
            'composer' => $project->hasComposer,
            'npm' => $project->hasPackageJson,
        };
    }

    /**
     * The shell line for a preset. Artisan and composer commands run with
     * `--no-interaction`: there is no keyboard attached, so a question would
     * otherwise wait forever. `--ansi` keeps their colours.
     */
    public function commandFor(string $key, Project $project): string
    {
        $preset = self::PRESETS[$key];

        return match ($preset['group']) {
            'artisan' => "{$project->phpCommand()} artisan {$preset['arguments']} --ansi --no-interaction",
            'composer' => "{$project->composerCommand()} {$preset['arguments']} --ansi --no-interaction",
            'npm' => "npm {$preset['arguments']}",
        };
    }

    /**
     * A typed command, with `php`, `composer` and `vendor/bin/...` switched to
     * `herd php` / `herd composer` when the project is isolated. Each part of a
     * chain (`&&`, `||`, `;`) is switched.
     */
    public function customCommand(string $command, Project $project): string
    {
        $command = trim($command);

        if (! $project->isIsolated) {
            return $command;
        }

        $start = '(^|&&|\|\||;)(\s*)';

        return (string) preg_replace(
            [
                '/'.$start.'php(?=\s|$)/',
                '/'.$start.'composer(?=\s|$)/',
                '/'.$start.'((?:\.\/)?vendor\/bin\/)/',
            ],
            [
                '$1$2herd php',
                '$1$2herd composer',
                '$1$2herd php $3',
            ],
            $command,
        );
    }
}
