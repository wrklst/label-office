import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

export type Tab = { key: string; label: string; count?: number };

const STYLES = {
    // Divides a page.
    underline: {
        list: 'flex flex-wrap gap-1 border-b',
        tab: '-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors',
        selected: 'border-foreground text-foreground',
        other: 'border-transparent text-muted-foreground hover:text-foreground',
    },
    // Narrows a list inside a panel.
    pills: {
        list: 'flex flex-wrap gap-1 border-b px-4 py-2',
        tab: 'rounded-md px-3 py-1.5 text-sm transition-colors',
        selected: 'bg-muted font-medium',
        other: 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
    },
};

/**
 * The tabs that divide a page into parts, one shown at a time. They work
 * from the keyboard as tabs do: the tab key reaches the open one, the
 * arrow keys, Home and End move to another and open it.
 */
export function Tabs({
    tabs,
    value,
    onChange,
    label,
    variant = 'underline',
}: {
    tabs: Tab[];
    value: string;
    onChange: (key: string) => void;
    /** What the tabs divide, for screen readers. */
    label: string;
    variant?: keyof typeof STYLES;
}) {
    const styles = STYLES[variant];
    const open = Math.max(
        0,
        tabs.findIndex((tab) => tab.key === value),
    );

    const move = (event: KeyboardEvent<HTMLDivElement>) => {
        const next = {
            ArrowRight: (open + 1) % tabs.length,
            ArrowLeft: (open - 1 + tabs.length) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];

        if (next === undefined) {
            return;
        }

        event.preventDefault();
        onChange(tabs[next].key);
        (event.currentTarget.children[next] as HTMLElement).focus();
    };

    return (
        <div
            role="tablist"
            aria-label={label}
            onKeyDown={move}
            className={styles.list}
        >
            {tabs.map((tab, index) => (
                <button
                    key={tab.key}
                    type="button"
                    role="tab"
                    aria-selected={value === tab.key}
                    tabIndex={index === open ? 0 : -1}
                    onClick={() => onChange(tab.key)}
                    className={cn(
                        styles.tab,
                        value === tab.key ? styles.selected : styles.other,
                    )}
                >
                    {tab.label}
                    {tab.count !== undefined && (
                        <>
                            {' '}
                            <span className="ml-1 text-xs font-normal text-muted-foreground tabular-nums">
                                {tab.count}
                            </span>
                        </>
                    )}
                </button>
            ))}
        </div>
    );
}
