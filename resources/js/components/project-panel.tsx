import { useState, type FormEvent } from 'react';
import { Badge, Button, SectionTitle } from '@/components/ui';
import type { Preset, PresetGroup, Project } from '@/types/launcher';

const GROUPS: { group: PresetGroup; title: string }[] = [
    { group: 'artisan', title: 'Artisan' },
    { group: 'composer', title: 'Composer' },
    { group: 'npm', title: 'npm' },
];

/**
 * The command line a preset runs, shown in tooltips and confirmations.
 * The server builds the real command the same way.
 */
export function presetCommand(preset: Preset, project: Project): string {
    if (preset.group === 'artisan') {
        return `${project.phpCommand} artisan ${preset.label}`;
    }

    if (preset.group === 'composer') {
        return `${project.composerCommand} ${preset.label.replace(/^composer /, '')}`;
    }

    return preset.label;
}

function isAvailable(preset: Preset, project: Project): boolean {
    if (preset.group === 'artisan') {
        return project.hasArtisan;
    }

    if (preset.group === 'composer') {
        return project.hasComposer;
    }

    return project.hasPackageJson;
}

export function ProjectPanel({
    project,
    presets,
    isOpenInVsCode,
    busy,
    onOpenVsCode,
    onFocusVsCode,
    onCloseVsCode,
    onOpenSite,
    onRunPreset,
    onRunCustom,
}: {
    project: Project;
    presets: Preset[];
    isOpenInVsCode: boolean;
    busy: string | null;
    onOpenVsCode: () => void;
    onFocusVsCode: () => void;
    onCloseVsCode: () => void;
    onOpenSite: () => void;
    onRunPreset: (preset: Preset) => void;
    onRunCustom: (command: string) => Promise<boolean>;
}) {
    const [command, setCommand] = useState('');

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (command.trim() === '') {
            return;
        }

        if (await onRunCustom(command)) {
            setCommand('');
        }
    };

    return (
        <div className="flex flex-col gap-4 border-b border-line px-5 pt-4 pb-4">
            <header className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <div className="flex items-center gap-2">
                        <h1 className="truncate text-lg font-semibold">
                            {project.name}
                        </h1>
                        {isOpenInVsCode && (
                            <Badge tone="accent">Open in VS Code</Badge>
                        )}
                    </div>
                    <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] text-muted">
                        <span className="truncate" title={project.path}>
                            {project.path}
                        </span>
                        <span>{project.url}</span>
                        <span>
                            PHP {project.phpVersion}{' '}
                            {project.isIsolated ? (
                                <Badge
                                    tone="amber"
                                    title="This site is isolated, so commands run with herd php / herd composer"
                                >
                                    isolated · herd php
                                </Badge>
                            ) : (
                                <Badge title="Commands run with the global php">
                                    global · php
                                </Badge>
                            )}
                        </span>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {isOpenInVsCode ? (
                        <>
                            <Button onClick={onFocusVsCode}>
                                Show in VS Code
                            </Button>
                            <Button
                                variant="ghost"
                                onClick={onCloseVsCode}
                                disabled={busy === 'close-project-window'}
                            >
                                Close VS Code window
                            </Button>
                        </>
                    ) : (
                        <Button
                            variant="primary"
                            onClick={onOpenVsCode}
                            disabled={busy === 'open:vscode'}
                        >
                            Open in VS Code
                        </Button>
                    )}
                    <Button
                        onClick={onOpenSite}
                        disabled={busy === 'open:chrome'}
                        title={`Open ${project.url} in Chrome`}
                    >
                        Open site in Chrome
                    </Button>
                </div>
            </header>

            <div className="flex flex-col gap-3">
                {GROUPS.map(({ group, title }) => {
                    const groupPresets = presets.filter(
                        (preset) => preset.group === group,
                    );
                    const available =
                        groupPresets.length > 0 &&
                        isAvailable(groupPresets[0], project);

                    return (
                        <div
                            key={group}
                            className="flex flex-wrap items-center gap-1.5"
                        >
                            <span className="w-16 shrink-0 text-[11px] font-semibold tracking-wider text-muted uppercase">
                                {title}
                            </span>
                            {available ? (
                                groupPresets.map((preset) => (
                                    <Button
                                        key={preset.key}
                                        size="sm"
                                        variant="default"
                                        className={
                                            preset.destructive
                                                ? 'text-red-600 dark:text-red-400'
                                                : undefined
                                        }
                                        onClick={() => onRunPreset(preset)}
                                        title={`Runs: ${presetCommand(preset, project)}`}
                                    >
                                        {preset.label}
                                    </Button>
                                ))
                            ) : (
                                <span className="text-[12px] text-muted">
                                    {group === 'artisan'
                                        ? 'Not a Laravel project (no artisan file).'
                                        : group === 'composer'
                                          ? 'No composer.json.'
                                          : 'No package.json.'}
                                </span>
                            )}
                        </div>
                    );
                })}
            </div>

            <form onSubmit={submit} className="flex flex-col gap-1">
                <SectionTitle>Run a command</SectionTitle>
                <div className="flex gap-2">
                    <div className="flex min-w-0 flex-1 items-center rounded-md border border-line bg-panel font-mono focus-within:border-accent">
                        <span className="pl-2.5 text-muted select-none">$</span>
                        <input
                            value={command}
                            onChange={(event) => setCommand(event.target.value)}
                            placeholder="php artisan make:model Post -m"
                            spellCheck={false}
                            autoCorrect="off"
                            autoCapitalize="off"
                            className="h-8 min-w-0 flex-1 bg-transparent px-2 text-[12px] outline-none placeholder:text-muted/70"
                        />
                    </div>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={command.trim() === '' || busy === 'run'}
                    >
                        Run
                    </Button>
                </div>
                <p className="text-[11px] text-muted">
                    Runs in {project.path}.{' '}
                    {project.isIsolated
                        ? `php, composer and vendor/bin/… are run with herd (PHP ${project.phpVersion}).`
                        : `php runs the global PHP ${project.phpVersion}.`}{' '}
                    No keyboard input: commands that ask questions get no
                    answer, so add --no-interaction or --force where needed.
                </p>
            </form>
        </div>
    );
}
