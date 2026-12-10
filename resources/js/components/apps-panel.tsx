import { Badge, Button, SectionTitle } from '@/components/ui';
import { cn } from '@/lib/utils';
import type { AppKey, AppState, AppsState, AppWindow } from '@/types/launcher';

const APPS: { key: AppKey; name: string }[] = [
    { key: 'vscode', name: 'VS Code' },
    { key: 'chrome', name: 'Chrome' },
];

type Props = {
    apps: AppsState | null;
    busy: string | null;
    onOpen: (app: AppKey) => void;
    onQuit: (app: AppKey) => void;
    onFocusWindow: (app: AppKey, window: AppWindow) => void;
    onCloseWindow: (app: AppKey, window: AppWindow) => void;
    onOpenSettings: (pane: 'accessibility' | 'automation') => void;
    onSelectProject: (name: string) => void;
};

export function AppsPanel(props: Props) {
    return (
        <section className="flex flex-col gap-2">
            <SectionTitle>Apps</SectionTitle>
            {APPS.map((app) => (
                <AppCard
                    key={app.key}
                    appKey={app.key}
                    name={app.name}
                    state={props.apps?.[app.key] ?? null}
                    {...props}
                />
            ))}
        </section>
    );
}

function AppCard({
    appKey,
    name,
    state,
    busy,
    onOpen,
    onQuit,
    onFocusWindow,
    onCloseWindow,
    onOpenSettings,
    onSelectProject,
}: Props & { appKey: AppKey; name: string; state: AppState | null }) {
    const running = state?.running ?? false;
    const windows = state?.windows ?? [];

    return (
        <div className="rounded-lg border border-line bg-panel">
            <div className="flex items-center gap-2 px-3 py-2">
                <span
                    className={cn(
                        'size-2 shrink-0 rounded-full',
                        state === null
                            ? 'bg-line'
                            : running
                              ? 'bg-green-500'
                              : 'bg-zinc-400 dark:bg-zinc-600',
                    )}
                />
                <div className="min-w-0 flex-1">
                    <div className="font-medium">{name}</div>
                    <div className="text-[11px] text-muted">
                        {state === null
                            ? 'Checking…'
                            : running
                              ? `${windows.length} ${windows.length === 1 ? 'window' : 'windows'} open`
                              : 'Not running'}
                    </div>
                </div>
                <Button
                    size="sm"
                    onClick={() => onOpen(appKey)}
                    disabled={busy === `open:${appKey}`}
                    title={
                        appKey === 'chrome'
                            ? 'Open a new Chrome window'
                            : 'Open VS Code'
                    }
                >
                    {appKey === 'chrome' ? 'New window' : 'Open'}
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => onQuit(appKey)}
                    disabled={!running || busy === `quit:${appKey}`}
                    title={`Quit ${name} and close all of its windows`}
                >
                    Quit
                </Button>
            </div>

            {state?.error === 'accessibility' && (
                <PermissionNotice
                    text="To list and close VS Code windows, allow Accessibility access: System Settings → Privacy & Security → Accessibility, then turn on the app this launcher runs in (Electron while developing)."
                    onOpen={() => onOpenSettings('accessibility')}
                />
            )}
            {state?.error === 'automation' && (
                <PermissionNotice
                    text={`To list and close ${name} windows, allow Automation access: System Settings → Privacy & Security → Automation, then allow this launcher (Electron while developing) to control ${name}.`}
                    onOpen={() => onOpenSettings('automation')}
                />
            )}
            {(state?.error === 'timeout' || state?.error === 'unknown') && (
                <p className="border-t border-line px-3 py-2 text-[11px] text-red-600 dark:text-red-400">
                    {state.message ?? 'Could not read the windows.'}
                </p>
            )}

            {windows.length > 0 && (
                <ul className="flex flex-col border-t border-line py-1">
                    {windows.map((window) => (
                        <li
                            key={window.id}
                            className="group flex items-center gap-2 px-3 py-1 hover:bg-raised"
                        >
                            <button
                                type="button"
                                className="min-w-0 flex-1 text-left"
                                onClick={() => onFocusWindow(appKey, window)}
                                title={`Bring to front: ${window.title}`}
                            >
                                <div
                                    className={cn(
                                        'truncate text-[12px]',
                                        window.minimized && 'text-muted italic',
                                    )}
                                >
                                    {window.title}
                                </div>
                                <div className="flex items-center gap-1.5 text-[11px] text-muted">
                                    {window.minimized && <span>Minimized</span>}
                                    {window.tabs !== null && (
                                        <span>
                                            {window.tabs}{' '}
                                            {window.tabs === 1 ? 'tab' : 'tabs'}
                                        </span>
                                    )}
                                </div>
                            </button>
                            {window.project !== null && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        onSelectProject(window.project!)
                                    }
                                    title="Show this project"
                                >
                                    <Badge tone="accent">
                                        {window.project}
                                    </Badge>
                                </button>
                            )}
                            <Button
                                size="sm"
                                variant="ghost"
                                className="opacity-60 group-hover:opacity-100"
                                onClick={() => onCloseWindow(appKey, window)}
                                title="Close this window"
                                aria-label={`Close window ${window.title}`}
                            >
                                ✕
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function PermissionNotice({
    text,
    onOpen,
}: {
    text: string;
    onOpen: () => void;
}) {
    return (
        <div className="flex flex-col gap-2 border-t border-line bg-amber-500/10 px-3 py-2 text-[11px] leading-snug text-amber-800 dark:text-amber-300">
            <p>{text}</p>
            <Button size="sm" className="self-start" onClick={onOpen}>
                Open System Settings
            </Button>
        </div>
    );
}
