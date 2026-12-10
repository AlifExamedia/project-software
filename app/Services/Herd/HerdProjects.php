<?php

namespace App\Services\Herd;

use App\Services\Shell\LoginShell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Lists the sites in Herd's parked folders (~/Herd by default), with the PHP
 * version each one runs on and whether that version is isolated to the site.
 */
class HerdProjects
{
    private const string CACHE_KEY = 'herd-projects';

    private const int CACHE_SECONDS = 600;

    public function __construct(private LoginShell $shell) {}

    /**
     * @return Collection<int, Project>
     */
    public function all(): Collection
    {
        /** @var list<array{name: string, path: string, url: string, phpVersion: string, isIsolated: bool}> $sites */
        $sites = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->loadSites());

        return collect($sites)
            ->filter(fn (array $site): bool => is_dir($site['path']))
            ->map(fn (array $site): Project => new Project(
                name: $site['name'],
                path: $site['path'],
                url: $site['url'],
                phpVersion: $site['phpVersion'],
                isIsolated: $site['isIsolated'],
                hasArtisan: is_file($site['path'].'/artisan'),
                hasComposer: is_file($site['path'].'/composer.json'),
                hasPackageJson: is_file($site['path'].'/package.json'),
            ))
            ->values();
    }

    public function find(string $name): ?Project
    {
        return $this->all()->first(fn (Project $project): bool => $project->name === $name);
    }

    /**
     * Forget the cached list, so the next call asks Herd again.
     */
    public function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return list<array{name: string, path: string, url: string, phpVersion: string, isIsolated: bool}>
     */
    private function loadSites(): array
    {
        /** @var list<array{site: string, url: string, path: string, phpVersion: string}> $parked */
        $parked = $this->herdJson('parked');

        /** @var list<array{url: string, version: string}> $isolated */
        $isolated = $this->herdJson('isolated');

        $isolatedHosts = collect($isolated)
            ->map(fn (array $site): string => $this->host($site['url']))
            ->all();

        return array_values(collect($parked)
            ->map(fn (array $site): array => [
                'name' => $site['site'],
                'path' => rtrim($site['path'], '/'),
                'url' => $site['url'],
                'phpVersion' => $site['phpVersion'],
                'isIsolated' => in_array($this->host($site['url']), $isolatedHosts, true),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->all());
    }

    /**
     * Run `herd <command> --json` and decode its output.
     *
     * @return list<array<string, mixed>>
     */
    private function herdJson(string $command): array
    {
        $result = Process::path($this->shell->homeDirectory())
            ->timeout(30)
            ->run($this->shell->command("herd {$command} --json"));

        if ($result->failed()) {
            throw new RuntimeException(trim("`herd {$command} --json` failed: ".$result->errorOutput().' '.$result->output()));
        }

        // Shell start-up files may print lines of their own: the JSON is the last line.
        $line = collect(preg_split('/\R/', trim($result->output())) ?: [])
            ->last(fn (string $line): bool => str_starts_with(ltrim($line), '['));

        $decoded = is_string($line) ? json_decode($line, true) : null;

        if (! is_array($decoded)) {
            throw new RuntimeException("Could not read the output of `herd {$command} --json`.");
        }

        return array_values($decoded);
    }

    /**
     * `http://gmaca.test` and `gmaca.test` both become `gmaca.test`.
     */
    private function host(string $url): string
    {
        $host = parse_url(str_contains($url, '://') ? $url : 'http://'.$url, PHP_URL_HOST);

        return mb_strtolower(is_string($host) ? $host : $url);
    }
}
