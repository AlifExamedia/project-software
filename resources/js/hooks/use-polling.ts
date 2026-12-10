import { useEffect, useRef } from 'react';

/**
 * Calls `task` now, then again `intervalMs` after each call finishes. Calls
 * never overlap, so a slow request (the app's PHP server handles one at a
 * time) can't pile up behind itself.
 */
export function usePolling(
    task: () => Promise<unknown>,
    intervalMs: number,
    enabled = true,
): void {
    const taskRef = useRef(task);

    useEffect(() => {
        taskRef.current = task;
    }, [task]);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let cancelled = false;
        let timer: ReturnType<typeof setTimeout> | undefined;

        const tick = async () => {
            try {
                await taskRef.current();
            } catch {
                // The task reports its own errors; keep polling.
            }

            if (!cancelled) {
                timer = setTimeout(() => void tick(), intervalMs);
            }
        };

        void tick();

        return () => {
            cancelled = true;

            if (timer !== undefined) {
                clearTimeout(timer);
            }
        };
    }, [intervalMs, enabled]);
}
