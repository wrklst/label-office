const formatters = new Map<string, Intl.NumberFormat>();

function formatter(
    key: string,
    options: Intl.NumberFormatOptions,
): Intl.NumberFormat {
    let instance = formatters.get(key);

    if (!instance) {
        instance = new Intl.NumberFormat('en-GB', options);
        formatters.set(key, instance);
    }

    return instance;
}

const HIDE_MONEY = 'hide-money';

/** What stands where an amount would, while amounts are hidden. */
export const HIDDEN_MONEY = '•••';

let hidden: boolean | null = null;

/**
 * Whether amounts are hidden in this browser, for showing the application
 * to someone who is not to read the figures. Read once per page load:
 * switching it loads the page anew.
 */
export function moneyHidden(): boolean {
    hidden ??=
        typeof localStorage !== 'undefined' &&
        localStorage.getItem(HIDE_MONEY) === '1';

    return hidden;
}

// ponytail: kept in this browser and applied by loading the page anew, and only where an amount is written out: fields of a form and the bars of a chart keep their size. Keep it on the account and blur those too if that is ever not enough.
export function hideMoney(hide: boolean): void {
    if (hide) {
        localStorage.setItem(HIDE_MONEY, '1');
    } else {
        localStorage.removeItem(HIDE_MONEY);
    }

    window.location.reload();
}

/**
 * Format a decimal string as money. Streaming lines are often fractions of
 * a cent, so `precise` keeps up to six decimals instead of rounding to 0.00.
 */
export function money(
    value: string | number | null | undefined,
    currency = 'EUR',
    precise = false,
): string {
    if (value === null || value === undefined || value === '') {
        return '–';
    }

    if (moneyHidden()) {
        return HIDDEN_MONEY;
    }

    const amount = Number(value);

    if (Number.isNaN(amount)) {
        return '–';
    }

    return formatter(`${currency}-${precise}`, {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
        maximumFractionDigits: precise ? 6 : 2,
    }).format(shownAmount(amount, precise));
}

/**
 * An amount as it is shown: one that rounds to nothing at the places it is
 * written with is nothing, so a balance of -0.004 reads "€0.00" and neither
 * "-€0.00" nor red.
 */
export function shownAmount(
    value: string | number | null | undefined,
    precise = false,
): number {
    const amount = Number(value);

    return Number(amount.toFixed(precise ? 6 : 2)) === 0 ? 0 : amount;
}

export function quantity(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '–';
    }

    return formatter('quantity', { maximumFractionDigits: 2 }).format(
        Number(value),
    );
}

/** A whole number such as a row count: "12,345". */
export function count(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
        return '–';
    }

    return formatter('count', { maximumFractionDigits: 0 }).format(
        Number(value),
    );
}

/** A short number for a chart axis: "1.2K". */
export function compact(value: number): string {
    return formatter('compact', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);
}

/** A number with at most `digits` decimals, for a value that is neither money nor a count. */
export function decimal(value: number, digits: number): string {
    return formatter(`decimal-${digits}`, {
        maximumFractionDigits: digits,
    }).format(value);
}

/** A count with its noun: plural(1, 'track') is "1 track", plural(2, 'track') is "2 tracks". */
export function plural(
    amount: number,
    singular: string,
    plural = `${singular}s`,
): string {
    return `${count(amount)} ${amount === 1 ? singular : plural}`;
}

/**
 * Format a split fraction such as "0.250000000" as "25%". `digits` is the
 * most decimals shown.
 */
export function percent(
    fraction: string | number | null | undefined,
    digits = 4,
): string {
    if (fraction === null || fraction === undefined || fraction === '') {
        return '–';
    }

    return `${formatter(`percent-${digits}`, { maximumFractionDigits: digits }).format(Number(fraction) * 100)}%`;
}

/** A file size: "3.4 MB". */
export function fileSize(bytes: number): string {
    if (bytes >= 1024 ** 3) {
        return `${formatter('size-2', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(bytes / 1024 ** 3)} GB`;
    }

    if (bytes >= 1024 ** 2) {
        return `${formatter('size-1', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(bytes / 1024 ** 2)} MB`;
    }

    return `${formatter('size-0', { maximumFractionDigits: 0 }).format(Math.max(1, bytes / 1024))} KB`;
}

// Month names are spelled out here instead of asking Intl: Node and Safari
// disagree on "Sep" vs "Sept", which breaks hydration of server-rendered pages.
const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
];

export function date(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }

    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
    const name = match ? MONTHS[Number(match[2]) - 1] : undefined;

    // Non-breaking spaces: a narrow column would put the year under the day.
    return match && name ? `${match[3]} ${name} ${match[1]}` : value;
}

/** A moment from an ISO string, in the browser's own time: "19 Nov 2026, 14:03". */
export function dateTime(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }

    const moment = new Date(value);

    if (Number.isNaN(moment.getTime())) {
        return value;
    }

    const pad = (part: number) => String(part).padStart(2, '0');

    return `${pad(moment.getDate())} ${MONTHS[moment.getMonth()]} ${moment.getFullYear()}, ${pad(moment.getHours())}:${pad(moment.getMinutes())}`;
}

/** The local date as Y-m-d: toISOString() is UTC and gives yesterday shortly after midnight. */
export function today(): string {
    return new Date().toLocaleDateString('sv-SE');
}

export function month(value: string | null | undefined): string {
    if (!value) {
        return '–';
    }

    const match = /^(\d{4})-(\d{2})/.exec(value);
    const name = match ? MONTHS[Number(match[2]) - 1] : undefined;

    return match && name ? `${name} ${match[1].slice(2)}` : value;
}

let regionNames: Intl.DisplayNames | null = null;

export function country(code: string | null | undefined): string {
    if (!code) {
        return 'Unknown';
    }

    try {
        regionNames ??= new Intl.DisplayNames(['en'], { type: 'region' });

        return regionNames.of(code) ?? code;
    } catch {
        return code;
    }
}

export function duration(seconds: number | null | undefined): string {
    if (!seconds) {
        return '–';
    }

    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}
