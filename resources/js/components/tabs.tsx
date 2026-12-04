import { cn } from '@/lib/utils';

export type Tab = { key: string; label: string; count?: number };

/**
 * The tabs that divide a page into parts, one shown at a time.
 */
export function Tabs({
    tabs,
    value,
    onChange,
    label,
}: {
    tabs: Tab[];
    value: string;
    onChange: (key: string) => void;
    /** What the tabs divide, for screen readers. */
    label: string;
}) {
    return (
        <div
            role="tablist"
            aria-label={label}
            className="flex flex-wrap gap-1 border-b"
        >
            {tabs.map((tab) => (
                <button
                    key={tab.key}
                    type="button"
                    role="tab"
                    aria-selected={value === tab.key}
                    onClick={() => onChange(tab.key)}
                    className={cn(
                        '-mb-px border-b-2 px-3 py-2 text-sm font-medium transition-colors',
                        value === tab.key
                            ? 'border-foreground text-foreground'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    {tab.label}
                    {tab.count !== undefined && (
                        <span className="ml-1.5 text-xs font-normal text-muted-foreground tabular-nums">
                            {tab.count}
                        </span>
                    )}
                </button>
            ))}
        </div>
    );
}
