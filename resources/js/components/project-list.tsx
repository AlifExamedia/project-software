import { useState } from 'react';
import { Badge, SectionTitle } from '@/components/ui';
import { cn } from '@/lib/utils';
import type { Project, TerminalCounts } from '@/types/launcher';

export function ProjectList({
    projects,
    selected,
    openInVsCode,
    terminalCounts,
    refreshing,
    onSelect,
    onRefresh,
}: {
    projects: Project[];
    selected: string | null;
    openInVsCode: Set<string>;
    terminalCounts: Record<string, TerminalCounts>;
    refreshing: boolean;
    onSelect: (name: string) => void;
    onRefresh: () => void;
}) {
    const [search, setSearch] = useState('');

    const visible = projects.filter((project) =>
        project.name.toLowerCase().includes(search.trim().toLowerCase()),
    );

    return (
        <section className="flex min-h-0 flex-1 flex-col gap-2">
            <SectionTitle
                action={
                    <button
                        type="button"
                        className="text-[11px] text-muted hover:text-fg disabled:opacity-50"
                        onClick={onRefresh}
                        disabled={refreshing}
                        title="Ask Herd for the project list again"
                    >
                        {refreshing ? 'Refreshing…' : 'Refresh'}
                    </button>
                }
            >
                Herd projects
            </SectionTitle>

            <input
                type="search"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Filter projects"
                className="h-8 rounded-md border border-line bg-panel px-2.5 text-[13px] outline-none placeholder:text-muted focus:border-accent"
            />

            <ul className="-mx-1 flex min-h-0 flex-1 flex-col gap-px overflow-y-auto px-1">
                {visible.map((project) => {
                    const { open, running } = terminalCounts[project.name] ?? {
                        open: 0,
                        running: 0,
                    };
                    const isOpen = openInVsCode.has(project.name);

                    return (
                        <li key={project.name}>
                            <button
                                type="button"
                                onClick={() => onSelect(project.name)}
                                className={cn(
                                    'flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left',
                                    selected === project.name
                                        ? 'bg-accent/15'
                                        : 'hover:bg-raised',
                                )}
                            >
                                <span
                                    className={cn(
                                        'size-1.5 shrink-0 rounded-full',
                                        isOpen ? 'bg-accent' : 'bg-transparent',
                                    )}
                                    title={
                                        isOpen ? 'Open in VS Code' : undefined
                                    }
                                />
                                <span className="min-w-0 flex-1 truncate font-medium">
                                    {project.name}
                                </span>
                                {open > 0 && (
                                    <Badge
                                        tone={running > 0 ? 'green' : 'neutral'}
                                        title={`${open} ${open === 1 ? 'terminal' : 'terminals'} open, ${running} running`}
                                    >
                                        <span className="font-mono">&gt;_</span>{' '}
                                        {open}
                                        {running > 0 && <> · ● {running}</>}
                                    </Badge>
                                )}
                                <Badge
                                    tone={
                                        project.isIsolated ? 'amber' : 'neutral'
                                    }
                                    title={
                                        project.isIsolated
                                            ? `Isolated to PHP ${project.phpVersion}: commands use "herd php"`
                                            : `Global PHP ${project.phpVersion}`
                                    }
                                >
                                    {project.phpVersion}
                                </Badge>
                            </button>
                        </li>
                    );
                })}
                {visible.length === 0 && (
                    <li className="px-2 py-3 text-[12px] text-muted">
                        No projects match.
                    </li>
                )}
            </ul>
        </section>
    );
}
