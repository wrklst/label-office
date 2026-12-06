import { usePage } from '@inertiajs/react';
import { money, shownAmount } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * A money value in the label currency; negatives are shown in red.
 */
export function Amount({
    value,
    currency,
    precise = false,
    className,
    muted = false,
}: {
    value: string | number | null | undefined;
    currency?: string;
    precise?: boolean;
    className?: string;
    muted?: boolean;
}) {
    const { label } = usePage().props;
    const amount = shownAmount(value, precise);
    const zero = amount === 0;

    return (
        <span
            className={cn(
                // An amount stays on one line: a narrow column would put the minus sign above its digits.
                'whitespace-nowrap tabular-nums',
                amount < 0 && 'text-red-600 dark:text-red-400',
                (muted || zero) && 'text-muted-foreground',
                className,
            )}
        >
            {money(value, currency ?? label?.currency ?? 'EUR', precise)}
        </span>
    );
}
