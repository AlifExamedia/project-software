<?php

namespace App\Services\System;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;

/**
 * How much memory and disk space the Mac has, uses and has left.
 *
 * Memory is counted the way Activity Monitor counts "Memory Used": app memory
 * (anonymous pages that can't be purged) plus wired memory plus what the
 * compressor holds. macOS fills otherwise free memory with file cache, so
 * vm_stat's "Pages free" alone would make memory look full all the time.
 */
class SystemStats
{
    private const int COMMAND_TIMEOUT_SECONDS = 5;

    /**
     * The disk to measure. On APFS every volume of the startup disk shares one
     * container, so the root reports the free space of the whole disk.
     */
    public const string DISK_PATH = '/';

    /**
     * Total, used and free memory in bytes, or null when macOS doesn't answer.
     *
     * @return array{total: int, used: int, free: int}|null
     */
    public function memory(): ?array
    {
        $total = $this->physicalMemory();

        if ($total === null) {
            return null;
        }

        $used = $this->usedMemory();

        if ($used === null) {
            return null;
        }

        $used = min($used, $total);

        return ['total' => $total, 'used' => $used, 'free' => $total - $used];
    }

    /**
     * Total, used and free swap in bytes, or null when macOS doesn't answer.
     *
     * macOS grows and shrinks the swap files on demand, so a total of 0 is
     * normal: it means nothing has been swapped out.
     *
     * @return array{total: int, used: int, free: int}|null
     */
    public function swap(): ?array
    {
        $output = $this->run(['/usr/sbin/sysctl', '-n', 'vm.swapusage']);

        return $output === null ? null : $this->parseSwapUsage($output);
    }

    /**
     * How hard macOS is working to find memory, as Activity Monitor's memory
     * pressure graph shows it, or null when macOS doesn't answer.
     *
     * @return 'normal'|'warning'|'critical'|null
     */
    public function memoryPressure(): ?string
    {
        $output = $this->run(['/usr/sbin/sysctl', '-n', 'kern.memorystatus_vm_pressure_level']);

        return match ($output) {
            '1' => 'normal',
            '2' => 'warning',
            '4' => 'critical',
            default => null,
        };
    }

    /**
     * Swap in bytes, from sysctl's vm.swapusage.
     *
     * Parses output such as:
     *   total = 2048.00M  used = 1024.50M  free = 1023.50M  (encrypted)
     *
     * @return array{total: int, used: int, free: int}|null
     */
    public function parseSwapUsage(string $swapUsage): ?array
    {
        $bytes = [];

        foreach (['total', 'used', 'free'] as $field) {
            if (preg_match('/\b'.$field.'\s*=\s*(\d+(?:\.\d+)?)([KMGT])?\b/i', $swapUsage, $match) !== 1) {
                return null;
            }

            $power = ['' => 0, 'K' => 1, 'M' => 2, 'G' => 3, 'T' => 4][strtoupper($match[2] ?? '')];

            $bytes[$field] = (int) round((float) $match[1] * 1024 ** $power);
        }

        $used = min($bytes['used'], $bytes['total']);

        return ['total' => $bytes['total'], 'used' => $used, 'free' => $bytes['total'] - $used];
    }

    /**
     * Total, used and free space of the disk in bytes, or null when it can't be read.
     *
     * "Free" is the space available to apps right now; Finder may show a little
     * more, because it also counts purgeable space macOS can clear on demand.
     *
     * @return array{total: int, used: int, free: int}|null
     */
    public function storage(string $path = self::DISK_PATH): ?array
    {
        if (! is_dir($path)) {
            return null;
        }

        $total = disk_total_space($path);
        $free = disk_free_space($path);

        if ($total === false || $free === false || $total <= 0) {
            return null;
        }

        $total = (int) $total;
        $free = min((int) $free, $total);

        return ['total' => $total, 'used' => $total - $free, 'free' => $free];
    }

    /**
     * Bytes used, from vm_stat's page counts and the page size in its header.
     *
     * Parses output such as:
     *   Mach Virtual Memory Statistics: (page size of 16384 bytes)
     *   Anonymous pages:                              463360.
     */
    public function parseUsedMemory(string $vmStat): ?int
    {
        if (preg_match('/page size of (\d+) bytes/', $vmStat, $match) !== 1) {
            return null;
        }

        $pageSize = (int) $match[1];

        preg_match_all('/^"?([^:"]+)"?:\s+(\d+)\.?\s*$/m', $vmStat, $matches, PREG_SET_ORDER);

        $pages = [];

        foreach ($matches as $line) {
            $pages[trim($line[1])] = (int) $line[2];
        }

        foreach (['Anonymous pages', 'Pages purgeable', 'Pages wired down', 'Pages occupied by compressor'] as $required) {
            if (! isset($pages[$required])) {
                return null;
            }
        }

        $appPages = max(0, $pages['Anonymous pages'] - $pages['Pages purgeable']);
        $usedPages = $appPages + $pages['Pages wired down'] + $pages['Pages occupied by compressor'];

        return $usedPages * $pageSize;
    }

    private function physicalMemory(): ?int
    {
        $output = $this->run(['/usr/sbin/sysctl', '-n', 'hw.memsize']);

        return $output !== null && ctype_digit($output) && (int) $output > 0 ? (int) $output : null;
    }

    private function usedMemory(): ?int
    {
        $output = $this->run(['/usr/bin/vm_stat']);

        return $output === null ? null : $this->parseUsedMemory($output);
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): ?string
    {
        try {
            $result = Process::timeout(self::COMMAND_TIMEOUT_SECONDS)->run($command);
        } catch (ProcessTimedOutException) {
            return null;
        }

        return $result->successful() ? trim($result->output()) : null;
    }
}
