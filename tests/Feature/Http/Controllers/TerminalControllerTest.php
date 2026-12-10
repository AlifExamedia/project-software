<?php

use Illuminate\Support\Facades\File;
use Native\Desktop\Facades\ChildProcess;

/**
 * Start a terminal through the API and return its JSON.
 *
 * @param  array<string, string>  $payload
 * @return array<string, mixed>
 */
function startTerminal(string $project, array $payload): array
{
    return test()->postJson(route('terminals.store', $project), $payload)->assertCreated()->json('terminal');
}

describe('store', function () {
    test('an artisan preset runs with herd php in an isolated project, inside a clean login shell', function () {
        $root = fakeHerdSites(['shop' => ['php' => '8.3', 'isolated' => true, 'files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        $childProcess = ChildProcess::fake();

        $this->postJson(route('terminals.store', 'shop'), ['preset' => 'migrate'])
            ->assertCreated()
            ->assertJsonPath('terminal.project', 'shop')
            ->assertJsonPath('terminal.label', 'migrate')
            ->assertJsonPath('terminal.command', 'herd php artisan migrate --ansi --no-interaction')
            ->assertJsonPath('terminal.status', 'running');

        $childProcess->assertStarted(fn (array $cmd, string $alias, ?string $cwd, mixed ...$rest): bool => $cwd === "{$root}/shop"
            && str_starts_with($alias, 'terminal-')
            && $cmd[0] === '/bin/sh'
            && str_starts_with($cmd[4], "{$storage}/app/terminals/")
            && array_slice($cmd, 6, 2) === ['/usr/bin/env', '-i']
            && array_slice($cmd, -3) === ['/bin/zsh', '-ilc', 'herd php artisan migrate --ansi --no-interaction']);
    });

    test('an artisan preset runs with php in a project on the global version', function () {
        fakeHerdSites(['blog' => ['php' => '8.5', 'files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $this->postJson(route('terminals.store', 'blog'), ['preset' => 'queue-work'])
            ->assertCreated()
            ->assertJsonPath('terminal.command', 'php artisan queue:work --ansi --no-interaction');
    });

    test('a typed command is rewritten to herd php in an isolated project', function () {
        fakeHerdSites(['shop' => ['php' => '8.3', 'isolated' => true]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $this->postJson(route('terminals.store', 'shop'), ['command' => 'php artisan about'])
            ->assertCreated()
            ->assertJsonPath('terminal.label', 'php artisan about')
            ->assertJsonPath('terminal.command', 'herd php artisan about');
    });

    test('several terminals can run for one project at the same time', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $first = startTerminal('shop', ['preset' => 'queue-work']);
        $second = startTerminal('shop', ['preset' => 'migrate']);

        expect($first['id'])->not->toBe($second['id']);

        $this->getJson(route('terminals.index'))
            ->assertOk()
            ->assertJsonCount(2, 'terminals')
            ->assertJsonPath('terminals.0.status', 'running')
            ->assertJsonPath('terminals.1.status', 'running');
    });

    test('it rejects a preset whose file is missing with 422', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        useTemporaryStorage();
        $childProcess = ChildProcess::fake();

        $this->postJson(route('terminals.store', 'shop'), ['preset' => 'npm-run-dev'])
            ->assertUnprocessable()
            ->assertJsonPath('message', "npm run dev can't run in shop: the file it needs is missing.");

        expect($childProcess->starts)->toBe([]);
    });

    test('it rejects invalid input with 422', function (array $payload, string $field) {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $this->postJson(route('terminals.store', 'shop'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'nothing to run' => [[], 'preset'],
        'unknown preset' => [['preset' => 'rm-rf'], 'preset'],
        'preset and command' => [['preset' => 'migrate', 'command' => 'php -v'], 'preset'],
        'malformed rerun id' => [['rerun' => '../../etc'], 'rerun'],
    ]);

    test('it returns 404 for a project herd does not serve', function () {
        fakeHerdSites(['shop' => []]);
        useTemporaryStorage();
        ChildProcess::fake();

        $this->postJson(route('terminals.store', 'unknown'), ['command' => 'ls'])->assertNotFound();
    });

    test('run again reuses the label and command of an earlier terminal', function () {
        fakeHerdSites(['shop' => ['isolated' => true, 'php' => '8.3', 'files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $first = startTerminal('shop', ['preset' => 'migrate-fresh-seed']);

        $this->postJson(route('terminals.store', 'shop'), ['rerun' => $first['id']])
            ->assertCreated()
            ->assertJsonPath('terminal.label', 'migrate:fresh --seed')
            ->assertJsonPath('terminal.command', 'herd php artisan migrate:fresh --seed --ansi --no-interaction');
    });

    test('run again returns 404 for a terminal of another project', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']], 'blog' => ['files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();

        $first = startTerminal('shop', ['preset' => 'migrate']);

        $this->postJson(route('terminals.store', 'blog'), ['rerun' => $first['id']])->assertNotFound();
    });
});

describe('output', function () {
    test('it returns the output after the offset with the status', function () {
        fakeHerdSites(['shop' => []]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();

        $terminal = startTerminal('shop', ['command' => 'php -v']);
        $log = "{$storage}/app/terminals/{$terminal['id']}.log";
        File::append($log, "PHP 8.5.13\n");
        File::put("{$storage}/app/terminals/{$terminal['id']}.exit", '0');

        $header = "\$ php -v\n\n";

        $this->getJson(route('terminals.output', ['terminal' => $terminal['id'], 'offset' => strlen($header)]))
            ->assertOk()
            ->assertJsonPath('output', "PHP 8.5.13\n")
            ->assertJsonPath('offset', strlen($header) + 11)
            ->assertJsonPath('terminal.status', 'succeeded')
            ->assertJsonPath('terminal.exitCode', 0);
    });

    test('a non-zero exit code is reported as failed', function () {
        fakeHerdSites(['shop' => []]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();

        $terminal = startTerminal('shop', ['command' => 'php artisan nope']);
        File::put("{$storage}/app/terminals/{$terminal['id']}.exit", '1');

        $this->getJson(route('terminals.output', $terminal['id']))
            ->assertOk()
            ->assertJsonPath('terminal.status', 'failed')
            ->assertJsonPath('terminal.exitCode', 1);
    });

    test('it holds back a character that is only partly written', function () {
        fakeHerdSites(['shop' => []]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();

        $terminal = startTerminal('shop', ['command' => 'echo']);
        $log = "{$storage}/app/terminals/{$terminal['id']}.log";
        File::put($log, 'caf'."\xC3");

        $this->getJson(route('terminals.output', ['terminal' => $terminal['id'], 'offset' => 0]))
            ->assertOk()
            ->assertJsonPath('output', 'caf')
            ->assertJsonPath('offset', 3);

        File::append($log, "\xA9!");

        $this->getJson(route('terminals.output', ['terminal' => $terminal['id'], 'offset' => 3]))
            ->assertOk()
            ->assertJsonPath('output', 'é!');
    });

    test('it returns 404 for an unknown terminal', function () {
        useTemporaryStorage();

        $this->getJson(route('terminals.output', str_repeat('a', 26)))->assertNotFound();
    });
});

describe('after the app is opened again', function () {
    test('a terminal that was running in the previous session shows as stopped at once, with its output kept', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();
        config(['nativephp-internal.secret' => 'secret-of-the-first-launch']);

        $terminal = startTerminal('shop', ['preset' => 'queue-work']);
        File::append("{$storage}/app/terminals/{$terminal['id']}.log", "Processing jobs\n");

        // The app is opened again within seconds: a new launch has a new secret.
        config(['nativephp-internal.secret' => 'secret-of-the-second-launch']);

        $this->getJson(route('terminals.index'))
            ->assertOk()
            ->assertJsonPath('terminals.0.id', $terminal['id'])
            ->assertJsonPath('terminals.0.status', 'stopped');

        $this->getJson(route('terminals.output', ['terminal' => $terminal['id'], 'offset' => 0]))
            ->assertOk()
            ->assertJsonPath('output', "\$ php artisan queue:work --ansi --no-interaction\n\nProcessing jobs\n");
    });

    test('a terminal just started in this session counts as running while its process starts', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        useTemporaryStorage();
        ChildProcess::fake();
        config(['nativephp-internal.secret' => 'secret-of-this-launch']);

        $terminal = startTerminal('shop', ['preset' => 'queue-work']);

        $this->getJson(route('terminals.index'))
            ->assertOk()
            ->assertJsonPath('terminals.0.id', $terminal['id'])
            ->assertJsonPath('terminals.0.status', 'running');
    });

    test('the session id is a hash and never the secret itself', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();
        config(['nativephp-internal.secret' => 'do-not-store-this-secret']);

        $terminal = startTerminal('shop', ['preset' => 'migrate']);

        expect(File::get("{$storage}/app/terminals/{$terminal['id']}.json"))->not->toContain('do-not-store-this-secret');
    });
});

describe('stop and close', function () {
    test('stop ends the process and marks the terminal stopped', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        $childProcess = ChildProcess::fake();

        $terminal = startTerminal('shop', ['preset' => 'queue-work']);

        $this->postJson(route('terminals.stop', $terminal['id']))->assertOk();
        $childProcess->assertStop("terminal-{$terminal['id']}");

        // The process is killed by a signal, so the runner writes 143 (128 + SIGTERM).
        File::put("{$storage}/app/terminals/{$terminal['id']}.exit", '143');

        $this->getJson(route('terminals.output', $terminal['id']))->assertJsonPath('terminal.status', 'stopped');
    });

    test('stopping a project stops only its running terminals', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']], 'blog' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        $childProcess = ChildProcess::fake();

        $running = startTerminal('shop', ['preset' => 'queue-work']);
        $finished = startTerminal('shop', ['preset' => 'migrate']);
        $other = startTerminal('blog', ['preset' => 'queue-work']);
        File::put("{$storage}/app/terminals/{$finished['id']}.exit", '0');

        $this->postJson(route('terminals.stop-project', 'shop'))
            ->assertOk()
            ->assertJsonPath('stopped', 1);

        expect($childProcess->stops)->toBe(["terminal-{$running['id']}"])
            ->and($childProcess->stops)->not->toContain("terminal-{$other['id']}");
    });

    test('a running terminal cannot be closed', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();

        $terminal = startTerminal('shop', ['preset' => 'queue-work']);

        $this->deleteJson(route('terminals.destroy', $terminal['id']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Stop the command before closing its terminal.');

        expect(File::exists("{$storage}/app/terminals/{$terminal['id']}.log"))->toBeTrue();
    });

    test('closing a finished terminal deletes its files', function () {
        fakeHerdSites(['shop' => ['files' => ['artisan']]]);
        $storage = useTemporaryStorage();
        ChildProcess::fake();

        $terminal = startTerminal('shop', ['preset' => 'migrate']);
        File::put("{$storage}/app/terminals/{$terminal['id']}.exit", '0');

        $this->deleteJson(route('terminals.destroy', $terminal['id']))->assertOk();

        expect(File::glob("{$storage}/app/terminals/*"))->toBe([]);
    });
});
