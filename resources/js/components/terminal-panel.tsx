import { useState } from 'react';
import { loadedOutput, TerminalOutput } from '@/components/terminal-output';
import { Button, StatusDot, statusText } from '@/components/ui';
import { stripAnsi } from '@/lib/ansi';
import { cn } from '@/lib/utils';
import type { Terminal } from '@/types/launcher';

export function TerminalPanel({
    terminals,
    activeId,
    onSelect,
    onStop,
    onClose,
    onRerun,
    onStopAll,
}: {
    terminals: Terminal[];
    activeId: string | null;
    onSelect: (id: string) => void;
    onStop: (terminal: Terminal) => void;
    onClose: (terminal: Terminal) => void;
    onRerun: (terminal: Terminal) => void;
    onStopAll: () => void;
}) {
    const [copied, setCopied] = useState(false);
    const active = terminals.find((terminal) => terminal.id === activeId);
    const runningCount = terminals.filter(
        (terminal) => terminal.status === 'running',
    ).length;

    if (terminals.length === 0) {
        return (
            <div className="flex flex-1 items-center justify-center bg-console px-6 text-center text-[13px] text-zinc-500">
                Run a command above. Each one opens in its own terminal tab
                here, so queue:work can keep running while you run others.
            </div>
        );
    }

    const copy = async () => {
        if (!active) {
            return;
        }

        await navigator.clipboard.writeText(stripAnsi(loadedOutput(active.id)));
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };

    return (
        <div className="flex min-h-0 flex-1 flex-col bg-console">
            <div className="flex items-stretch border-b border-white/10 bg-zinc-900">
                <div
                    role="tablist"
                    className="flex min-w-0 flex-1 overflow-x-auto"
                >
                    {terminals.map((terminal) => (
                        <div
                            key={terminal.id}
                            role="tab"
                            aria-selected={terminal.id === activeId}
                            className={cn(
                                'group flex max-w-56 shrink-0 cursor-default items-center gap-2 border-r border-white/10 py-1.5 pr-1.5 pl-3 text-[12px]',
                                terminal.id === activeId
                                    ? 'bg-console text-zinc-100'
                                    : 'text-zinc-400 hover:bg-white/5',
                            )}
                            onClick={() => onSelect(terminal.id)}
                            title={terminal.command}
                        >
                            <StatusDot status={terminal.status} />
                            <span className="truncate">{terminal.label}</span>
                            <button
                                type="button"
                                className="rounded px-1 text-zinc-500 opacity-0 group-hover:opacity-100 group-aria-selected:opacity-100 hover:bg-white/10 hover:text-zinc-200"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    onClose(terminal);
                                }}
                                title={
                                    terminal.status === 'running'
                                        ? 'Stop and close'
                                        : 'Close'
                                }
                                aria-label={`Close terminal ${terminal.label}`}
                            >
                                ✕
                            </button>
                        </div>
                    ))}
                </div>
                {runningCount > 1 && (
                    <button
                        type="button"
                        className="shrink-0 border-l border-white/10 px-3 text-[12px] text-zinc-400 hover:bg-white/5 hover:text-zinc-100"
                        onClick={onStopAll}
                    >
                        Stop all ({runningCount})
                    </button>
                )}
            </div>

            {active ? (
                <>
                    <div className="flex items-center gap-3 border-b border-white/5 px-4 py-1.5 text-[12px]">
                        <StatusDot status={active.status} />
                        <span
                            className={cn(
                                'font-medium',
                                active.status === 'failed'
                                    ? 'text-red-400'
                                    : 'text-zinc-300',
                            )}
                        >
                            {statusText[active.status]}
                            {active.exitCode !== null &&
                                active.status !== 'running' &&
                                ` (exit code ${active.exitCode})`}
                        </span>
                        <code className="min-w-0 flex-1 truncate font-mono text-zinc-500">
                            {active.command}
                        </code>
                        <div className="flex shrink-0 gap-1.5">
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-zinc-400 hover:bg-white/10 hover:text-zinc-100"
                                onClick={() => void copy()}
                            >
                                {copied ? 'Copied' : 'Copy output'}
                            </Button>
                            {active.status === 'running' ? (
                                <Button
                                    size="sm"
                                    variant="danger"
                                    onClick={() => onStop(active)}
                                >
                                    Stop
                                </Button>
                            ) : (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    className="text-zinc-400 hover:bg-white/10 hover:text-zinc-100"
                                    onClick={() => onRerun(active)}
                                >
                                    Run again
                                </Button>
                            )}
                        </div>
                    </div>
                    <TerminalOutput key={active.id} terminalId={active.id} />
                </>
            ) : (
                <div className="flex flex-1 items-center justify-center text-[13px] text-zinc-500">
                    Select a terminal tab.
                </div>
            )}
        </div>
    );
}
