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
 * Real vm.swapusage output from a Mac that has swapped out about 1 GB.
 */
const SWAP_USAGE_OUTPUT = 'total = 2048.00M  used = 1024.50M  free = 1023.50M  (encrypted)';

/**
 * Make sysctl and vm_stat answer with the given output.
 */
function fakeMemoryCommands(
    string $memorySize = '17179869184',
    string $vmStat = VM_STAT_OUTPUT,
    int $vmStatExitCode = 0,
    string $swapUsage = SWAP_USAGE_OUTPUT,
    int $swapExitCode = 0,
    string $pressureLevel = '1',
): void {
    Process::fake([
        '*hw.memsize*' => Process::result($memorySize."\n"),
        '*vm.swapusage*' => Process::result(output: $swapUsage."\n", exitCode: $swapExitCode),
        '*kern.memorystatus_vm_pressure_level*' => Process::result($pressureLevel."\n"),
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

test('it reports swap in bytes', function () {
    fakeMemoryCommands();

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('swap', [
            'total' => 2048 * 1024 * 1024,
            'used' => (int) round(1024.5 * 1024 * 1024),
            'free' => (int) round(1023.5 * 1024 * 1024),
        ]);

    Process::assertRan(fn ($process): bool => $process->command === ['/usr/sbin/sysctl', '-n', 'vm.swapusage']);
});

test('swap is zero when nothing has been swapped out', function () {
    fakeMemoryCommands(swapUsage: 'total = 0.00M  used = 0.00M  free = 0.00M  (encrypted)');

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('swap', ['total' => 0, 'used' => 0, 'free' => 0]);
});

test('swap reads sizes in gigabytes', function () {
    expect(app(SystemStats::class)->parseSwapUsage('total = 3.00G  used = 1.50G  free = 1.50G'))
        ->toBe(['total' => 3221225472, 'used' => 1610612736, 'free' => 1610612736]);
});

test('swap is null when sysctl fails', function () {
    fakeMemoryCommands(swapUsage: '', swapExitCode: 1);

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('swap', null)
        ->assertJsonPath('memory.total', 17179869184);
});

test('swap is null when the output is not swap usage', function () {
    fakeMemoryCommands(swapUsage: 'sysctl: unknown oid');

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('swap', null);
});

test('it reports memory pressure', function (string $level, ?string $pressure) {
    fakeMemoryCommands(pressureLevel: $level);

    $this->getJson(route('system'))
        ->assertOk()
        ->assertJsonPath('pressure', $pressure);

    Process::assertRan(fn ($process): bool => $process->command === ['/usr/sbin/sysctl', '-n', 'kern.memorystatus_vm_pressure_level']);
})->with([
    'normal' => ['1', 'normal'],
    'warning' => ['2', 'warning'],
    'critical' => ['4', 'critical'],
    'unknown' => ['sysctl: unknown oid', null],
]);

test('storage is null for a disk that does not exist', function () {
    expect(app(SystemStats::class)->storage('/no/such/disk'))->toBeNull();
});
