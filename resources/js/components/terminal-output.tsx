import { useCallback, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { output as outputRoute } from '@/actions/App/Http/Controllers/TerminalController';
import { usePolling } from '@/hooks/use-polling';
import { parseAnsi } from '@/lib/ansi';
import { api } from '@/lib/api';
import type { TerminalOutput as OutputResponse } from '@/types/launcher';

type Buffer = {
    text: string;
    offset: number | null;
    truncated: boolean;
    done: boolean;
};

// The most text kept per terminal in the window; older lines are dropped.
const MAX_CHARS = 300_000;

// Output already loaded, kept while switching tabs.
const buffers = new Map<string, Buffer>();

function emptyBuffer(): Buffer {
    return { text: '', offset: null, truncated: false, done: false };
}

function append(buffer: Buffer, response: OutputResponse): Buffer {
    let text = buffer.text + response.output;
    let truncated = buffer.truncated || response.truncated;

    if (text.length > MAX_CHARS) {
        const cut = text.indexOf('\n', text.length - MAX_CHARS);
        text = text.slice(cut === -1 ? text.length - MAX_CHARS : cut + 1);
        truncated = true;
    }

    return {
        text,
        offset: response.offset,
        truncated,
        // Status is read before the output, so a finished status with no new
        // output means everything has been loaded.
        done: response.terminal.status !== 'running' && response.output === '',
    };
}

/**
 * The output loaded so far, as raw text with colour codes.
 */
export function loadedOutput(terminalId: string): string {
    return buffers.get(terminalId)?.text ?? '';
}

/**
 * Live output of one terminal. Render it with `key={terminalId}`, so each
 * terminal gets its own instance.
 */
export function TerminalOutput({ terminalId }: { terminalId: string }) {
    const [buffer, setBuffer] = useState<Buffer>(
        () => buffers.get(terminalId) ?? emptyBuffer(),
    );
    const [error, setError] = useState<string | null>(null);
    const scrollRef = useRef<HTMLPreElement>(null);
    const stickToBottom = useRef(true);
    const bufferRef = useRef(buffer);

    const fetchMore = useCallback(async () => {
        const current = bufferRef.current;

        try {
            const response = await api<OutputResponse>(
                outputRoute(terminalId, {
                    query:
                        current.offset === null
                            ? {}
                            : { offset: current.offset },
                }),
            );

            const next = append(current, response);
            buffers.set(terminalId, next);

            bufferRef.current = next;
            setBuffer(next);

            setError(null);
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : 'Could not load the output.',
            );
        }
    }, [terminalId]);

    usePolling(fetchMore, 500, !buffer.done);

    useLayoutEffect(() => {
        const element = scrollRef.current;

        if (element && stickToBottom.current) {
            element.scrollTop = element.scrollHeight;
        }
    }, [buffer.text]);

    const segments = useMemo(() => parseAnsi(buffer.text), [buffer.text]);

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            {error !== null && (
                <div className="bg-red-500/15 px-4 py-1.5 text-[12px] text-red-300">
                    {error}
                </div>
            )}
            <pre
                ref={scrollRef}
                onScroll={(event) => {
                    const element = event.currentTarget;
                    stickToBottom.current =
                        element.scrollHeight -
                            element.scrollTop -
                            element.clientHeight <
                        40;
                }}
                className="min-h-0 flex-1 overflow-auto bg-console px-4 py-3 font-mono text-[12px] leading-[1.55] break-words whitespace-pre-wrap text-zinc-200"
            >
                {buffer.truncated && (
                    <span className="text-zinc-500">
                        … earlier output not shown …{'\n'}
                    </span>
                )}
                {segments.map((segment, index) => (
                    <span key={index} style={segment.style}>
                        {segment.text}
                    </span>
                ))}
            </pre>
        </div>
    );
}
