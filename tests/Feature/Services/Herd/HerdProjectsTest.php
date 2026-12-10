<?php

use App\Services\Herd\HerdProjects;
use App\Services\Herd\Project;
use Illuminate\Support\Facades\Process;

test('it lists the parked sites with their PHP version and isolation', function () {
    $root = fakeHerdSites([
        'shop' => ['php' => '8.3', 'isolated' => true, 'files' => ['artisan', 'composer.json', 'package.json']],
        'blog' => ['php' => '8.5', 'files' => ['composer.json']],
    ]);

    $projects = app(HerdProjects::class)->all();

    expect($projects->map(fn (Project $project): array => $project->toArray())->all())->toBe([
        [
            'name' => 'blog',
            'folder' => 'blog',
            'path' => "{$root}/blog",
            'url' => 'http://blog.test',
            'phpVersion' => '8.5',
            'isIsolated' => false,
            'phpCommand' => 'php',
            'composerCommand' => 'composer',
            'hasArtisan' => false,
            'hasComposer' => true,
            'hasPackageJson' => false,
        ],
        [
            'name' => 'shop',
            'folder' => 'shop',
            'path' => "{$root}/shop",
            'url' => 'http://shop.test',
            'phpVersion' => '8.3',
            'isIsolated' => true,
            'phpCommand' => 'herd php',
            'composerCommand' => 'herd composer',
            'hasArtisan' => true,
            'hasComposer' => true,
            'hasPackageJson' => true,
        ],
    ]);
});

test('it asks herd through a clean login shell', function () {
    fakeHerdSites(['shop' => []]);

    app(HerdProjects::class)->all();

    Process::assertRan(fn ($process): bool => is_array($process->command)
        && array_slice($process->command, 0, 2) === ['/usr/bin/env', '-i']
        && array_slice($process->command, -3) === ['/bin/zsh', '-ilc', 'herd parked --json']);
});

test('it skips sites whose folder no longer exists', function () {
    $root = fakeHerdSites(['shop' => [], 'gone' => []]);
    rmdir("{$root}/gone");

    expect(app(HerdProjects::class)->all()->map->name->all())->toBe(['shop']);
});

test('it reads the JSON even when shell start-up files print lines first', function () {
    Process::fake([
        '*herd parked --json*' => Process::result("Now using node v20\n".json_encode([
            ['site' => 'shop', 'url' => 'http://shop.test', 'path' => sys_get_temp_dir(), 'phpVersion' => '8.4'],
        ])),
        '*herd isolated --json*' => Process::result("Found .nvmrc\n[]"),
    ]);

    expect(app(HerdProjects::class)->find('shop')?->phpVersion)->toBe('8.4');
});

test('it throws when herd fails', function () {
    Process::fake([
        '*herd parked --json*' => Process::result(output: '', errorOutput: 'herd: command not found', exitCode: 127),
    ]);

    app(HerdProjects::class)->all();
})->throws(RuntimeException::class, 'herd: command not found');

test('it caches the list until refreshed', function () {
    fakeHerdSites(['shop' => []]);
    $herd = app(HerdProjects::class);
    $asksForParkedSites = fn ($process): bool => end($process->command) === 'herd parked --json';

    $herd->all();
    $herd->all();
    Process::assertRanTimes($asksForParkedSites, 1);

    $herd->refresh();
    $herd->all();
    Process::assertRanTimes($asksForParkedSites, 2);
});
