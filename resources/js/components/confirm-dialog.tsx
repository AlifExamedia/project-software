import { useCallback, useEffect, type ReactNode } from 'react';
import { Button } from '@/components/ui';

export type DialogAction = {
    label: string;
    variant?: 'default' | 'primary' | 'danger';
    onSelect: () => void;
};

export type DialogConfig = {
    title: string;
    body: ReactNode;
    actions: DialogAction[];
    /** Runs when the dialog is dismissed without choosing an action. */
    onCancel?: () => void;
};

/**
 * A modal with one or more choices and a Cancel button. Escape cancels.
 */
export function ConfirmDialog({
    dialog,
    onClose,
}: {
    dialog: DialogConfig | null;
    onClose: () => void;
}) {
    const cancel = useCallback(() => {
        onClose();
        dialog?.onCancel?.();
    }, [dialog, onClose]);

    useEffect(() => {
        if (dialog === null) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                cancel();
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [dialog, cancel]);

    if (dialog === null) {
        return null;
    }

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-6"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    cancel();
                }
            }}
        >
            <div
                role="dialog"
                aria-modal="true"
                aria-labelledby="dialog-title"
                className="w-full max-w-md rounded-xl border border-line bg-panel p-5 shadow-2xl"
            >
                <h2 id="dialog-title" className="text-[15px] font-semibold">
                    {dialog.title}
                </h2>
                <div className="mt-2 text-[13px] leading-relaxed text-muted">
                    {dialog.body}
                </div>
                <div className="mt-5 flex flex-wrap justify-end gap-2">
                    <Button onClick={cancel} autoFocus>
                        Cancel
                    </Button>
                    {dialog.actions.map((action) => (
                        <Button
                            key={action.label}
                            variant={action.variant ?? 'primary'}
                            onClick={() => {
                                onClose();
                                action.onSelect();
                            }}
                        >
                            {action.label}
                        </Button>
                    ))}
                </div>
            </div>
        </div>
    );
}
