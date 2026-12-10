<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Point storage_path() at an empty temporary folder, so terminal files
 * written by a test never mix with real ones.
 */
function useTemporaryStorage(): string
{
    $path = sys_get_temp_dir().'/launcher-storage-'.Str::random(12);

    File::ensureDirectoryExists($path.'/app');
    register_shutdown_function(fn () => File::deleteDirectory($path));
    app()->useStoragePath($path);

    return $path;
}

/**
 * Create project folders in a temporary "Herd" folder and make
 * `herd parked --json` and `herd isolated --json` describe them.
 *
 * @param  array<string, array{php?: string, isolated?: bool, files?: list<string>}>  $sites
 * @return string The temporary folder holding the projects.
 */
function fakeHerdSites(array $sites): string
{
    $root = sys_get_temp_dir().'/launcher-herd-'.Str::random(12);
    register_shutdown_function(fn () => File::deleteDirectory($root));

    $parked = [];
    $isolated = [];

    foreach ($sites as $name => $site) {
        $path = "{$root}/{$name}";
        File::ensureDirectoryExists($path);

        foreach ($site['files'] ?? [] as $file) {
            File::put("{$path}/{$file}", '');
        }

        $parked[] = [
            'site' => $name,
            'secured' => '',
            'url' => "http://{$name}.test",
            'path' => $path,
            'phpVersion' => $site['php'] ?? '8.5',
            'nodeVersion' => 'v26.14.0',
        ];

        if ($site['isolated'] ?? false) {
            $isolated[] = ['url' => "{$name}.test", 'version' => $site['php'] ?? '8.5'];
        }
    }

    Process::fake([
        '*herd parked --json*' => Process::result((string) json_encode($parked)),
        '*herd isolated --json*' => Process::result((string) json_encode($isolated)),
    ]);

    return $root;
}
