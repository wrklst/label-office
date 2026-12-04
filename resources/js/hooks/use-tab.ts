import { router } from '@inertiajs/react';

/**
 * The tab of a page that is open. It is part of the address and of the
 * page's `filters`, so sorting, paging, saving and a reload stay on it,
 * and opening one asks the server nothing. The first key is the tab the
 * page opens on; it is left out of the address.
 */
export function useTab<K extends string>(
    keys: readonly K[],
    current: string | null | undefined,
): [K, (key: string) => void] {
    const tab = keys.find((key) => key === current) ?? keys[0];

    const open = (key: string) => {
        const url = new URL(window.location.href);
        const first = key === keys[0];

        if (first) {
            url.searchParams.delete('tab');
        } else {
            url.searchParams.set('tab', key);
        }

        router.replace({
            url: url.pathname + url.search,
            props: (props) => ({
                ...props,
                filters: {
                    ...(props.filters as Record<string, unknown>),
                    tab: first ? null : key,
                },
            }),
            preserveScroll: true,
            preserveState: true,
        });
    };

    return [tab, open];
}
