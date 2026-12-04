import { useId } from 'react';
import { cn } from '@/lib/utils';
import marks from './platform-marks.json';

/**
 * The marks of the platforms, drawn in the colour of the text around
 * them. From the Simple Icons set (CC0), except Anghami and Qobuz, which
 * are the public domain and CC0 files of Wikimedia Commons, and Subvert,
 * whose mark is Subvert's own as its site draws it. The marks remain
 * trademarks of their owners and only name the service here.
 * They are kept as data, so the public link page, which is drawn by
 * the server, shows the same ones.
 */
const MARKS: Record<string, { box: string; paths: string[] }> = marks;

/** Qobuz's record with its handle, cut out of one colour so it suits light and dark. */
function Qobuz({ className }: { className?: string }) {
    const id = useId();

    return (
        <svg viewBox="0 0 31.08 31.12" aria-hidden className={className}>
            <mask id={id}>
                <path
                    fill="#fff"
                    d="M27.8,24.64c1.92-2.57,3.07-5.75,3.07-9.21C30.86,6.91,23.96,0,15.43,0,6.91,0,0,6.91,0,15.43s6.91,15.43,15.43,15.43c3.44,0,6.61-1.14,9.18-3.05l-.05.06,3.15,3.25,3.37-3.25-3.28-3.23Z"
                />
                <circle cx="15.43" cy="15.43" r="14.26" fill="#000" />
                <path
                    fill="#fff"
                    fillRule="evenodd"
                    d="M15.43,3.95c-6.34,0-11.48,5.14-11.48,11.48s5.14,11.48,11.48,11.48,11.48-5.14,11.48-11.48S21.77,3.95,15.43,3.95ZM15.43,19.95c-2.49,0-4.52-2.02-4.52-4.52s2.02-4.52,4.52-4.52,4.52,2.02,4.52,4.52-2.02,4.52-4.52,4.52Z"
                />
                <circle cx="15.43" cy="15.43" r=".98" fill="#fff" />
                <path
                    fill="#000"
                    d="M29.53,27.9l-7.69-7.71c-.23-.3-.59-.5-.99-.5-.69,0-1.24.56-1.24,1.24,0,.33.13.64.35.86h0s.03.03.05.04l7.84,7.66,1.69-1.61Z"
                />
            </mask>
            <rect
                width="31.08"
                height="31.12"
                fill="currentColor"
                mask={`url(#${id})`}
            />
        </svg>
    );
}

/**
 * The mark of a platform by its key. A platform without one gets its
 * first letter in a ring, so every row of a list starts the same way.
 */
export function PlatformIcon({
    platform,
    name,
    className,
}: {
    platform: string;
    name: string;
    className?: string;
}) {
    const classes = cn('size-4 shrink-0', className);
    const mark = MARKS[platform];

    if (platform === 'qobuz') {
        return <Qobuz className={classes} />;
    }

    if (!mark) {
        return (
            <span
                aria-hidden
                className={cn(
                    classes,
                    'inline-flex items-center justify-center rounded-full border border-current text-[9px] leading-none font-semibold uppercase',
                )}
            >
                {name.trim().charAt(0)}
            </span>
        );
    }

    return (
        <svg
            viewBox={mark.box}
            aria-hidden
            fill="currentColor"
            className={classes}
        >
            {mark.paths.map((path) => (
                <path key={path} d={path} />
            ))}
        </svg>
    );
}
