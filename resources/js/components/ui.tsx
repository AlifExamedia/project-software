import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import type { TerminalStatus } from '@/types/launcher';

type ButtonVariant = 'default' | 'primary' | 'danger' | 'ghost';

const buttonVariants: Record<ButtonVariant, string> = {
    default: 'border-line bg-panel text-fg hover:bg-raised',
    primary: 'border-transparent bg-accent text-accent-fg hover:brightness-110',
    danger: 'border-transparent bg-red-600 text-white hover:bg-red-500',
    ghost: 'border-transparent bg-transparent text-muted hover:bg-raised hover:text-fg',
};

export function Button({
    variant = 'default',
    size = 'md',
    className,
    type = 'button',
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: ButtonVariant;
    size?: 'sm' | 'md';
}) {
    return (
        <button
            type={type}
            className={cn(
                'inline-flex shrink-0 items-center justify-center gap-1.5 rounded-md border font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-accent/50 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50',
                size === 'sm' ? 'h-6 px-2 text-xs' : 'h-8 px-3 text-[13px]',
                buttonVariants[variant],
                className,
            )}
            {...props}
        />
    );
}

export function Badge({
    children,
    tone = 'neutral',
    className,
    title,
}: {
    children: ReactNode;
    tone?: 'neutral' | 'accent' | 'green' | 'amber' | 'red';
    className?: string;
    title?: string;
}) {
    const tones = {
        neutral: 'bg-raised text-muted',
        accent: 'bg-accent/15 text-accent',
        green: 'bg-green-500/15 text-green-700 dark:text-green-400',
        amber: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
        red: 'bg-red-500/15 text-red-700 dark:text-red-400',
    };

    return (
        <span
            title={title}
            className={cn(
                'inline-flex items-center gap-1 rounded px-1.5 py-px text-[11px] font-medium whitespace-nowrap',
                tones[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}

const statusDot: Record<TerminalStatus, string> = {
    running: 'bg-green-500 animate-pulse',
    succeeded: 'bg-zinc-500',
    failed: 'bg-red-500',
    stopped: 'bg-amber-500',
};

export const statusText: Record<TerminalStatus, string> = {
    running: 'Running',
    succeeded: 'Finished',
    failed: 'Failed',
    stopped: 'Stopped',
};

export function StatusDot({
    status,
    className,
}: {
    status: TerminalStatus;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-block size-2 shrink-0 rounded-full',
                statusDot[status],
                className,
            )}
        />
    );
}

export function SectionTitle({
    children,
    action,
}: {
    children: ReactNode;
    action?: ReactNode;
}) {
    return (
        <div className="flex items-center justify-between gap-2">
            <h2 className="text-[11px] font-semibold tracking-wider text-muted uppercase">
                {children}
            </h2>
            {action}
        </div>
    );
}
