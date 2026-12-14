export type Project = {
    name: string;
    folder: string;
    path: string;
    url: string;
    phpVersion: string;
    isIsolated: boolean;
    phpCommand: string;
    composerCommand: string;
    hasArtisan: boolean;
    hasComposer: boolean;
    hasPackageJson: boolean;
};

export type PresetGroup = 'artisan' | 'composer' | 'npm';

export type Preset = {
    key: string;
    label: string;
    group: PresetGroup;
    destructive: boolean;
};

export type AppKey = 'vscode' | 'chrome';

export type AppWindow = {
    id: string;
    title: string;
    minimized: boolean;
    tabs: number | null;
    project: string | null;
};

export type AppPermissionError =
    | 'accessibility'
    | 'automation'
    | 'timeout'
    | 'unknown'
    | 'unknown_app';

export type AppState = {
    running: boolean;
    windows: AppWindow[];
    error: AppPermissionError | null;
    message: string | null;
};

export type AppsState = Record<AppKey, AppState>;

export type TerminalStatus = 'running' | 'succeeded' | 'failed' | 'stopped';

export type Terminal = {
    id: string;
    project: string;
    label: string;
    command: string;
    startedAt: string;
    status: TerminalStatus;
    exitCode: number | null;
};

/** Bytes. */
export type Usage = {
    total: number;
    used: number;
    free: number;
};

export type MemoryPressure = 'normal' | 'warning' | 'critical';

/** Null when macOS didn't answer. */
export type SystemStats = {
    memory: Usage | null;
    swap: Usage | null;
    pressure: MemoryPressure | null;
    storage: Usage | null;
};

export type TerminalCounts = {
    open: number;
    running: number;
};

export type TerminalOutput = {
    output: string;
    offset: number;
    truncated: boolean;
    terminal: Terminal;
};
