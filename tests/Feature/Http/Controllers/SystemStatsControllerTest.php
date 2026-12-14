<?php

use App\Services\System\SystemStats;
use Illuminate\Support\Facades\Process;

/**
 * Real vm_stat output from a 16 GB Mac with 16 KB pages, shortened.
 */
const VM_STAT_OUTPUT = <<<'TEXT'
    Mach Virtual Memory Statistics: (page size of 16384 bytes)
    Pages free:                                    14839.
    Pages active:                                 364032.
    Pages inactive:                               366459.
    Pages speculative:                               906.
    Pages throttled:                                   0.
    Pages wired down:                             114234.
    Pages purgeable:                               10092.
    "Translation faults":                       48555285.
    File-backed pages:                            268037.
    Anonymous pages:                              463360.
    Pages stored in compressor:                   291387.
    Pages occupied by compressor:                 135732.
    Swapouts:                                          0.
    TEXT;

/**
 * Make sysctl and vm_stat answer with the given output.
 */
function fakeMemoryCommands(string $memorySize = '17179869184', string $vmStat = VM_STAT_OUTPUT, int $vmStatExitCode = 0): void
{
    Process::fake([
        '*sysctl*' => Process::result($memorySize."\n"),
        '*vm_stat*' => Process::result(output: $vmStat, exitCode: $vmStatExitCode),
    ]);
}

test('it reports memory the way activity monitor counts it', function () {
    fakeMemoryCommands();

    // App memory (anonymous 463360 - purgeable 10092) + wired 114234 + compressor 135732 = 703234 pages.
    $used = 703234 * 16384;

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('memory', [
            'total' => 17179869184,
            'used' => $used,
            'free' => 17179869184 - $used,
        ]);

    Process::assertRan(fn ($process): bool => $process->command === ['/usr/sbin/sysctl', '-n', 'hw.memsize']);
    Process::assertRan(fn ($process): bool => $process->command === ['/usr/bin/vm_stat']);
});

test('it reports the space on the startup disk', function () {
    fakeMemoryCommands();

    $response = $this->getJson(route('system'))->assertOk();

    $storage = $response->json('storage');

    expect($storage['total'])->toBe((int) disk_total_space('/'))
        ->and($storage['used'] + $storage['free'])->toBe($storage['total'])
        ->and($storage['free'])->toBeGreaterThan(0);
});

test('memory is null when vm_stat fails', function () {
    fakeMemoryCommands(vmStat: '', vmStatExitCode: 1);

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('memory', null)
        ->assertJsonStructure(['storage' => ['total', 'used', 'free']]);
});

test('memory is null when sysctl does not return a number', function () {
    fakeMemoryCommands(memorySize: 'sysctl: unknown oid');

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('memory', null);
});

test('memory is null when vm_stat output is missing a page count', function () {
    fakeMemoryCommands(vmStat: str_replace('Pages wired down:', 'Pages wired:', VM_STAT_OUTPUT));

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('memory', null);
});

test('used memory never exceeds the total', function () {
    fakeMemoryCommands(memorySize: '1073741824');

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('memory', ['total' => 1073741824, 'used' => 1073741824, 'free' => 0]);
});

test('storage is null for a disk that does not exist', function () {
    expect(app(SystemStats::class)->storage('/no/such/disk'))->toBeNull();
});
