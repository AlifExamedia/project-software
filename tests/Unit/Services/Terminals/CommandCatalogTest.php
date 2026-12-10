<?php

use App\Services\Herd\Project;
use App\Services\Terminals\CommandCatalog;

function catalogProject(bool $isIsolated, bool $hasArtisan = true, bool $hasComposer = true, bool $hasPackageJson = true): Project
{
    return new Project(
        name: 'shop',
        path: '/Users/me/Herd/shop',
        url: 'http://shop.test',
        phpVersion: $isIsolated ? '8.3' : '8.5',
        isIsolated: $isIsolated,
        hasArtisan: $hasArtisan,
        hasComposer: $hasComposer,
        hasPackageJson: $hasPackageJson,
    );
}

test('artisan presets run with herd php in an isolated project', function () {
    expect((new CommandCatalog)->commandFor('migrate-fresh-seed', catalogProject(isIsolated: true)))
        ->toBe('herd php artisan migrate:fresh --seed --ansi --no-interaction');
});

test('artisan presets run with php in a project on the global version', function () {
    expect((new CommandCatalog)->commandFor('queue-work', catalogProject(isIsolated: false)))
        ->toBe('php artisan queue:work --ansi --no-interaction');
});

test('composer presets run with herd composer in an isolated project', function () {
    expect((new CommandCatalog)->commandFor('composer-dump-autoload', catalogProject(isIsolated: true)))
        ->toBe('herd composer dump-autoload --ansi --no-interaction');
});

test('npm presets are the same whether or not the project is isolated', function () {
    expect((new CommandCatalog)->commandFor('npm-run-dev', catalogProject(isIsolated: true)))
        ->toBe('npm run dev');
});

test('a preset is available only when the project has the file it needs', function (string $preset, bool $hasArtisan, bool $hasComposer, bool $hasPackageJson, bool $expected) {
    $project = catalogProject(isIsolated: false, hasArtisan: $hasArtisan, hasComposer: $hasComposer, hasPackageJson: $hasPackageJson);

    expect((new CommandCatalog)->isAvailableFor($preset, $project))->toBe($expected);
})->with([
    'artisan without artisan file' => ['migrate', false, true, true, false],
    'artisan with artisan file' => ['migrate', true, false, false, true],
    'composer without composer.json' => ['composer-install', true, false, true, false],
    'npm without package.json' => ['npm-install', true, true, false, false],
    'npm with package.json' => ['npm-install', false, false, true, true],
]);

test('typed commands are rewritten to herd in an isolated project', function (string $typed, string $expected) {
    expect((new CommandCatalog)->customCommand($typed, catalogProject(isIsolated: true)))->toBe($expected);
})->with([
    'php' => ['php artisan make:model Post -m', 'herd php artisan make:model Post -m'],
    'bare php' => ['php', 'herd php'],
    'composer' => ['composer require laravel/pail', 'herd composer require laravel/pail'],
    'vendor bin' => ['vendor/bin/pint --dirty', 'herd php vendor/bin/pint --dirty'],
    'dot vendor bin' => ['./vendor/bin/pest', 'herd php ./vendor/bin/pest'],
    'chained' => ['php artisan optimize:clear && composer dump-autoload; vendor/bin/pint', 'herd php artisan optimize:clear && herd composer dump-autoload; herd php vendor/bin/pint'],
    'already herd' => ['herd php artisan about', 'herd php artisan about'],
    'word that starts with php' => ['phpunit --version', 'phpunit --version'],
    'php later in a word' => ['npm run php-lint', 'npm run php-lint'],
    'surrounding spaces' => ['  php -v  ', 'herd php -v'],
]);

test('typed commands are left as typed in a project on the global version', function () {
    expect((new CommandCatalog)->customCommand('php artisan about && vendor/bin/pint', catalogProject(isIsolated: false)))
        ->toBe('php artisan about && vendor/bin/pint');
});
