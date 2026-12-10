<?php

namespace App\Services\Herd;

/**
 * A folder Herd serves as a site.
 */
readonly class Project
{
    public function __construct(
        public string $name,
        public string $path,
        public string $url,
        public string $phpVersion,
        public bool $isIsolated,
        public bool $hasArtisan,
        public bool $hasComposer,
        public bool $hasPackageJson,
    ) {}

    /**
     * The folder name, which VS Code shows in its window title.
     */
    public function folder(): string
    {
        return basename($this->path);
    }

    /**
     * The PHP command for this project: `herd php` runs the isolated version.
     */
    public function phpCommand(): string
    {
        return $this->isIsolated ? 'herd php' : 'php';
    }

    public function composerCommand(): string
    {
        return $this->isIsolated ? 'herd composer' : 'composer';
    }

    /**
     * @return array{name: string, folder: string, path: string, url: string, phpVersion: string, isIsolated: bool, phpCommand: string, composerCommand: string, hasArtisan: bool, hasComposer: bool, hasPackageJson: bool}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'folder' => $this->folder(),
            'path' => $this->path,
            'url' => $this->url,
            'phpVersion' => $this->phpVersion,
            'isIsolated' => $this->isIsolated,
            'phpCommand' => $this->phpCommand(),
            'composerCommand' => $this->composerCommand(),
            'hasArtisan' => $this->hasArtisan,
            'hasComposer' => $this->hasComposer,
            'hasPackageJson' => $this->hasPackageJson,
        ];
    }
}
