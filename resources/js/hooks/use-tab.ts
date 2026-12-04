import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * The tab of a page that is open. A click shows it at once, and the
 * address and the page's `filters` follow, so sorting, paging, saving and
 * a reload stay on it, and opening one asks the server nothing. The first
 * key is the tab the page opens on; it is left out of the address.
 *
 * What is shown is kept here and not read from the page: an answer of the
 * server that was already on its way when the tab was opened (a prop that
 * loads later, an upload that finishes) still names the tab it was asked
 * on, and must not bring that tab back. The address is put right again
 * whenever the page names another tab than the one shown.
 */
export function useTab<K extends string>(
    keys: readonly K[],
    current: string | null | undefined,
): [K, (key: string) => void] {
    const page = usePage();
    const named = keys.find((key) => key === current) ?? keys[0];
    const [tab, setTab] = useState<K>(named);

    useEffect(() => {
        if (named === tab) {
            return;
        }

        const url = new URL(page.url, window.location.origin);
        const first = tab === keys[0];

        if (first) {
            url.searchParams.delete('tab');
        } else {
            url.searchParams.set('tab', tab);
        }

        router.replace({
            url: url.pathname + url.search,
            props: (props) => ({
                ...props,
                filters: {
                    ...(props.filters as Record<string, unknown>),
                    tab: first ? null : tab,
                },
            }),
            preserveScroll: true,
            preserveState: true,
        });
        // `page` is a new object with every answer of the server, so the address is looked at again after each.
    }, [keys, named, page, tab]);

    return [
        tab,
        (key) => setTab(keys.find((candidate) => candidate === key) ?? keys[0]),
    ];
}
