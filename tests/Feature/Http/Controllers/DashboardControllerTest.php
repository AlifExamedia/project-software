<?php

use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;

test('the dashboard lists the herd projects and the command presets', function () {
    fakeHerdSites(['shop' => ['php' => '8.3', 'isolated' => true, 'files' => ['artisan']]]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('projectsError', null)
            ->has('projects', 1)
            ->where('projects.0.name', 'shop')
            ->where('projects.0.isIsolated', true)
            ->where('projects.0.phpCommand', 'herd php')
            ->where('presets', fn ($presets): bool => collect($presets)->pluck('key')->contains('migrate-fresh-seed'))
        );
});

test('the dashboard shows the herd error instead of failing', function () {
    Process::fake([
        '*herd parked --json*' => Process::result(output: '', errorOutput: 'herd: command not found', exitCode: 127),
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('projects', 0)
            ->where('projectsError', fn (string $error): bool => str_contains($error, 'herd: command not found'))
        );
});
