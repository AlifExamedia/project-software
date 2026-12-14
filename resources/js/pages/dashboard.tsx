import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    closeWindow as closeWindowRoute,
    focusWindow as focusWindowRoute,
    index as appsRoute,
    open as openAppRoute,
    openSettings as openSettingsRoute,
    quit as quitAppRoute,
} from '@/actions/App/Http/Controllers/DesktopAppController';
import { refresh as refreshProjectsRoute } from '@/actions/App/Http/Controllers/ProjectController';
import systemStatsRoute from '@/actions/App/Http/Controllers/SystemStatsController';
import {
    destroy as destroyTerminalRoute,
    index as terminalsRoute,
    stop as stopTerminalRoute,
    stopProject as stopProjectRoute,
    store as storeTerminalRoute,
} from '@/actions/App/Http/Controllers/TerminalController';
import { AppsPanel } from '@/components/apps-panel';
import { ConfirmDialog, type DialogConfig } from '@/components/confirm-dialog';
import { ProjectList } from '@/components/project-list';
import { presetCommand, ProjectPanel } from '@/components/project-panel';
import { SystemPanel } from '@/components/system-panel';
import { TerminalPanel } from '@/components/terminal-panel';
import { usePolling } from '@/hooks/use-polling';
import { api, errorMessage } from '@/lib/api';
import { cn } from '@/lib/utils';
import type {
    AppKey,
    AppsState,
    AppWindow,
    Preset,
    Project,
    SystemStats,
    Terminal,
    TerminalCounts,
} from '@/types/launcher';

type Notice = { tone: 'error' | 'info'; text: string };

const SELECTED_PROJECT_KEY = 'launcher.selectedProject';

const APP_NAMES: Record<AppKey, string> = {
    vscode: 'VS Code',
    chrome: 'Chrome',
};

const wait = (milliseconds: number) =>
    new Promise((resolve) => setTimeout(resolve, milliseconds));

function initialProject(projects: Project[]): string | null {
    const stored = window.localStorage.getItem(SELECTED_PROJECT_KEY);

    if (stored && projects.some((project) => project.name === stored)) {
        return stored;
    }

    return (
        projects.find((project) => project.hasArtisan)?.name ??
        projects[0]?.name ??
        null
    );
}

function terminalList(terminals: Terminal[]) {
    return (
        <ul className="mt-2 list-inside list-disc">
            {terminals.map((terminal) => (
                <li key={terminal.id}>
                    <span className="font-mono text-fg">{terminal.label}</span>{' '}
                    ({terminal.project})
                </li>
            ))}
        </ul>
    );
}

export default function Dashboard({
    projects,
    projectsError,
    presets,
}: {
    projects: Project[];
    projectsError: string | null;
    presets: Preset[];
}) {
    const [selectedName, setSelectedName] = useState<string | null>(() =>
        initialProject(projects),
    );
    const [apps, setApps] = useState<AppsState | null>(null);
    const [systemStats, setSystemStats] = useState<SystemStats | null>(null);
    const [terminals, setTerminals] = useState<Terminal[]>([]);
    const [activeTerminals, setActiveTerminals] = useState<
        Record<string, string>
    >({});
    const [busy, setBusy] = useState<string | null>(null);
    const [notice, setNotice] = useState<Notice | null>(null);
    const [dialog, setDialog] = useState<DialogConfig | null>(null);
    const [refreshingProjects, setRefreshingProjects] = useState(false);

    const project = projects.find((item) => item.name === selectedName) ?? null;

    useEffect(() => {
        if (selectedName !== null) {
            window.localStorage.setItem(SELECTED_PROJECT_KEY, selectedName);
        }
    }, [selectedName]);

    useEffect(() => {
        if (notice === null) {
            return;
        }

        const timer = setTimeout(() => setNotice(null), 7000);

        return () => clearTimeout(timer);
    }, [notice]);

    const showError = useCallback((error: unknown) => {
        setNotice({ tone: 'error', text: errorMessage(error) });
    }, []);

    // ---------------------------------------------------------------
    // Polling
    // ---------------------------------------------------------------

    const loadApps = useCallback(async () => {
        setApps(await api<AppsState>(appsRoute()));
    }, []);

    const loadTerminals = useCallback(async () => {
        const response = await api<{ terminals: Terminal[] }>(terminalsRoute());
        setTerminals(response.terminals);

        return response.terminals;
    }, []);

    const loadSystemStats = useCallback(async () => {
        setSystemStats(await api<SystemStats>(systemStatsRoute()));
    }, []);

    usePolling(loadApps, 3000);
    usePolling(loadTerminals, 1500);
    usePolling(loadSystemStats, 5000);

    // ---------------------------------------------------------------
    // Derived state
    // ---------------------------------------------------------------

    const projectsOpenInVsCode = useMemo(
        () =>
            new Set(
                (apps?.vscode.windows ?? [])
                    .map((window) => window.project)
                    .filter((name): name is string => name !== null),
            ),
        [apps],
    );

    const terminalCounts = useMemo(() => {
        const counts: Record<string, TerminalCounts> = {};

        for (const terminal of terminals) {
            const count = (counts[terminal.project] ??= {
                open: 0,
                running: 0,
            });

            count.open++;

            if (terminal.status === 'running') {
                count.running++;
            }
        }

        return counts;
    }, [terminals]);

    const projectTerminals = useMemo(
        () => terminals.filter((terminal) => terminal.project === selectedName),
        [terminals, selectedName],
    );

    const runningFor = useCallback(
        (projectNames: string[]) =>
            terminals.filter(
                (terminal) =>
                    terminal.status === 'running' &&
                    projectNames.includes(terminal.project),
            ),
        [terminals],
    );

    const storedActiveId =
        selectedName !== null ? activeTerminals[selectedName] : undefined;
    const activeTerminalId = projectTerminals.some(
        (terminal) => terminal.id === storedActiveId,
    )
        ? (storedActiveId ?? null)
        : (projectTerminals[projectTerminals.length - 1]?.id ?? null);

    // ---------------------------------------------------------------
    // Actions
    // ---------------------------------------------------------------

    const run = async (key: string, action: () => Promise<unknown>) => {
        setBusy(key);

        try {
            await action();
        } catch (error) {
            showError(error);
        } finally {
            setBusy(null);
        }
    };

    const stopTerminals = async (list: Terminal[]) => {
        const projectNames = [...new Set(list.map((item) => item.project))];

        for (const name of projectNames) {
            await api(stopProjectRoute(name));
        }

        await loadTerminals();
    };

    const openApp = (app: AppKey, projectName?: string) =>
        run(`open:${app}`, async () => {
            await api(
                openAppRoute(app),
                projectName ? { project: projectName } : {},
            );
            await wait(800);
            await loadApps();
        });

    const quitApp = (app: AppKey) => {
        const windows = apps?.[app].windows ?? [];
        const quit = (stopFirst: Terminal[]) =>
            run(`quit:${app}`, async () => {
                if (stopFirst.length > 0) {
                    await stopTerminals(stopFirst);
                }

                await api(quitAppRoute(app));
                await wait(1200);
                await loadApps();
            });

        const running =
            app === 'vscode' ? runningFor([...projectsOpenInVsCode]) : [];

        const body = (
            <>
                <p>
                    {windows.length === 0
                        ? `${APP_NAMES[app]} has no open windows.`
                        : windows.length === 1
                          ? 'Its window will close.'
                          : `All ${windows.length} of its windows will close.`}{' '}
                    {APP_NAMES[app]} asks about unsaved work as usual.
                </p>
                {running.length > 0 && (
                    <div className="mt-3">
                        These terminals are still running for projects open in
                        VS Code:
                        {terminalList(running)}
                    </div>
                )}
            </>
        );

        setDialog({
            title: `Quit ${APP_NAMES[app]}?`,
            body,
            actions:
                running.length > 0
                    ? [
                          {
                              label: 'Quit, keep terminals running',
                              variant: 'default',
                              onSelect: () => void quit([]),
                          },
                          {
                              label: 'Quit and stop terminals',
                              variant: 'danger',
                              onSelect: () => void quit(running),
                          },
                      ]
                    : [
                          {
                              label: `Quit ${APP_NAMES[app]}`,
                              variant: 'danger',
                              onSelect: () => void quit([]),
                          },
                      ],
        });
    };

    const focusWindow = (app: AppKey, window: AppWindow) =>
        run(`focus:${window.id}`, async () => {
            await api(focusWindowRoute(app), {
                match: app === 'chrome' ? 'id' : 'title',
                value: window.id,
            });
        }).finally(() => void loadApps());

    /**
     * Close a VS Code window (by exact title, or by project folder) or a
     * Chrome window. If the VS Code project still has running terminals,
     * ask whether to stop them as well.
     */
    const closeWindow = (
        app: AppKey,
        match: { match: 'title' | 'folder' | 'id'; value: string },
        projectName: string | null,
        busyKey: string,
    ) => {
        const close = (stopFirst: Terminal[]) =>
            run(busyKey, async () => {
                if (stopFirst.length > 0) {
                    await stopTerminals(stopFirst);
                }

                await api(closeWindowRoute(app), match);
                await wait(700);
            }).finally(() => void loadApps());

        const running =
            app === 'vscode' && projectName !== null
                ? runningFor([projectName])
                : [];

        if (running.length === 0) {
            void close([]);

            return;
        }

        setDialog({
            title: `Close the VS Code window for ${projectName}?`,
            body: (
                <div>
                    These terminals are still running for {projectName}:
                    {terminalList(running)}
                </div>
            ),
            actions: [
                {
                    label: 'Close, keep terminals running',
                    variant: 'default',
                    onSelect: () => void close([]),
                },
                {
                    label: 'Close and stop terminals',
                    variant: 'danger',
                    onSelect: () => void close(running),
                },
            ],
        });
    };

    const openSettings = (pane: 'accessibility' | 'automation') =>
        void run('settings', () => api(openSettingsRoute(pane)));

    const refreshProjects = () => {
        setRefreshingProjects(true);
        router.post(
            refreshProjectsRoute.url(),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setRefreshingProjects(false),
            },
        );
    };

    const startTerminal = async (
        payload: Record<string, string>,
    ): Promise<boolean> => {
        if (project === null) {
            return false;
        }

        setBusy('run');

        try {
            const response = await api<{ terminal: Terminal }>(
                storeTerminalRoute(project.name),
                payload,
            );

            setTerminals((current) => [...current, response.terminal]);
            setActiveTerminals((current) => ({
                ...current,
                [project.name]: response.terminal.id,
            }));

            return true;
        } catch (error) {
            showError(error);

            return false;
        } finally {
            setBusy(null);
        }
    };

    const confirmDestructive = (
        label: string,
        command: string,
        onConfirm: () => void,
    ) => {
        setDialog({
            title: `Run ${label} on ${project?.name}?`,
            body: (
                <>
                    <p>
                        This drops every table in the {project?.name} database,
                        then runs all migrations again
                        {label.includes('--seed') ? ' and the seeders' : ''}.
                        All data in it is lost.
                    </p>
                    <code className="mt-3 block rounded bg-raised px-2 py-1.5 font-mono text-[12px] text-fg">
                        {command}
                    </code>
                </>
            ),
            actions: [
                {
                    label: `Run ${label}`,
                    variant: 'danger',
                    onSelect: onConfirm,
                },
            ],
        });
    };

    const runPreset = (preset: Preset) => {
        if (project === null) {
            return;
        }

        if (preset.destructive) {
            confirmDestructive(
                preset.label,
                presetCommand(preset, project),
                () => void startTerminal({ preset: preset.key }),
            );

            return;
        }

        setDialog({
            title: `Run ${preset.label} on ${project.name}?`,
            body: (
                <code className="block rounded bg-raised px-2 py-1.5 font-mono text-[12px] text-fg">
                    {presetCommand(preset, project)}
                </code>
            ),
            actions: [
                {
                    label: `Run ${preset.label}`,
                    variant: 'primary',
                    onSelect: () => void startTerminal({ preset: preset.key }),
                },
            ],
        });
    };

    const rerunTerminal = (terminal: Terminal) => {
        const destructive = presets.find(
            (preset) => preset.destructive && preset.label === terminal.label,
        );

        if (destructive) {
            confirmDestructive(
                terminal.label,
                terminal.command,
                () => void startTerminal({ rerun: terminal.id }),
            );

            return;
        }

        setDialog({
            title: `Run ${terminal.label} again on ${terminal.project}?`,
            body: (
                <code className="block rounded bg-raised px-2 py-1.5 font-mono text-[12px] text-fg">
                    {terminal.command}
                </code>
            ),
            actions: [
                {
                    label: `Run ${terminal.label}`,
                    variant: 'primary',
                    onSelect: () => void startTerminal({ rerun: terminal.id }),
                },
            ],
        });
    };

    const stopTerminal = (terminal: Terminal) =>
        void run(`stop:${terminal.id}`, async () => {
            await api(stopTerminalRoute(terminal.id));
            await loadTerminals();
        });

    const removeTerminal = (terminal: Terminal) =>
        run(`close:${terminal.id}`, async () => {
            if (terminal.status === 'running') {
                await api(stopTerminalRoute(terminal.id));

                // Wait for the process to end before deleting its output.
                for (let attempt = 0; attempt < 25; attempt++) {
                    await wait(300);
                    const latest = await loadTerminals();
                    const current = latest.find(
                        (item) => item.id === terminal.id,
                    );

                    if (!current || current.status !== 'running') {
                        break;
                    }
                }
            }

            await api(destroyTerminalRoute(terminal.id));
            await loadTerminals();
        });

    const closeTerminal = (terminal: Terminal) => {
        if (terminal.status !== 'running') {
            void removeTerminal(terminal);

            return;
        }

        setDialog({
            title: `Stop ${terminal.label}?`,
            body: 'It is still running. Closing the tab stops it and deletes its output.',
            actions: [
                {
                    label: 'Stop and close',
                    variant: 'danger',
                    onSelect: () => void removeTerminal(terminal),
                },
            ],
        });
    };

    const stopAllForProject = () => {
        if (project === null) {
            return;
        }

        void run('stop-all', async () => {
            await api(stopProjectRoute(project.name));
            await loadTerminals();
        });
    };

    // ---------------------------------------------------------------
    // Render
    // ---------------------------------------------------------------

    return (
        <>
            <Head title="Projects" />
            <div className="flex h-screen overflow-hidden">
                <aside className="flex w-[300px] shrink-0 flex-col gap-5 overflow-y-auto border-r border-line bg-surface p-4">
                    <SystemPanel stats={systemStats} />

                    <AppsPanel
                        apps={apps}
                        busy={busy}
                        onOpen={(app) => void openApp(app)}
                        onQuit={quitApp}
                        onFocusWindow={(app, window) =>
                            void focusWindow(app, window)
                        }
                        onCloseWindow={(app, window) =>
                            closeWindow(
                                app,
                                app === 'chrome'
                                    ? { match: 'id', value: window.id }
                                    : { match: 'title', value: window.title },
                                window.project,
                                `close:${window.id}`,
                            )
                        }
                        onOpenSettings={openSettings}
                        onSelectProject={setSelectedName}
                    />

                    {projectsError !== null && (
                        <div className="rounded-md bg-red-500/10 p-3 text-[12px] text-red-700 dark:text-red-300">
                            Could not read the Herd projects: {projectsError}
                        </div>
                    )}

                    <ProjectList
                        projects={projects}
                        selected={selectedName}
                        openInVsCode={projectsOpenInVsCode}
                        terminalCounts={terminalCounts}
                        refreshing={refreshingProjects}
                        onSelect={setSelectedName}
                        onRefresh={refreshProjects}
                    />
                </aside>

                <main className="flex min-w-0 flex-1 flex-col bg-panel">
                    {notice !== null && (
                        <div
                            role="alert"
                            className={cn(
                                'flex items-start gap-3 px-5 py-2 text-[12px]',
                                notice.tone === 'error'
                                    ? 'bg-red-600 text-white'
                                    : 'bg-accent text-accent-fg',
                            )}
                        >
                            <span className="flex-1">{notice.text}</span>
                            <button
                                type="button"
                                onClick={() => setNotice(null)}
                                aria-label="Dismiss"
                            >
                                ✕
                            </button>
                        </div>
                    )}

                    {project === null ? (
                        <div className="flex flex-1 items-center justify-center text-muted">
                            {projects.length === 0
                                ? 'No Herd projects found.'
                                : 'Choose a project.'}
                        </div>
                    ) : (
                        <>
                            <ProjectPanel
                                project={project}
                                presets={presets}
                                isOpenInVsCode={projectsOpenInVsCode.has(
                                    project.name,
                                )}
                                busy={busy}
                                onOpenVsCode={() =>
                                    void openApp('vscode', project.name)
                                }
                                onFocusVsCode={() =>
                                    void run('focus-project-window', () =>
                                        api(focusWindowRoute('vscode'), {
                                            match: 'folder',
                                            value: project.folder,
                                        }),
                                    )
                                }
                                onCloseVsCode={() =>
                                    closeWindow(
                                        'vscode',
                                        {
                                            match: 'folder',
                                            value: project.folder,
                                        },
                                        project.name,
                                        'close-project-window',
                                    )
                                }
                                onOpenSite={() =>
                                    void openApp('chrome', project.name)
                                }
                                onRunPreset={runPreset}
                                onRunCustom={(command) =>
                                    startTerminal({ command })
                                }
                            />
                            <TerminalPanel
                                terminals={projectTerminals}
                                activeId={activeTerminalId}
                                onSelect={(id) =>
                                    setActiveTerminals((current) => ({
                                        ...current,
                                        [project.name]: id,
                                    }))
                                }
                                onStop={stopTerminal}
                                onClose={closeTerminal}
                                onRerun={rerunTerminal}
                                onStopAll={stopAllForProject}
                            />
                        </>
                    )}
                </main>
            </div>

            <ConfirmDialog dialog={dialog} onClose={() => setDialog(null)} />
        </>
    );
}
