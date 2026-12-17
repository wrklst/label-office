import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { NavItem } from '@/types';

/** A group without a title stands apart from the others, as Dashboard above them and Handbook below. */
export type NavGroup = { title?: string; items: NavItem[] };

/**
 * One titled group is open at a time: the one of the page, or the one
 * whose title was clicked. Open together the groups are longer than a
 * laptop's screen. Folded to icons the sidebar shows every entry, as it
 * has no titles to unfold.
 */
export function NavMain({ groups }: { groups: NavGroup[] }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { state, isMobile } = useSidebar();
    const folds = isMobile || state === 'expanded';
    const current = groups.find(
        (group) =>
            group.title &&
            group.items.some((item) => isCurrentOrParentUrl(item.href)),
    )?.title;
    const [open, setOpen] = useState(current);
    const [seen, setSeen] = useState(current);

    // Arriving in another group opens it; a page outside the groups leaves the open one as it is.
    if (current !== seen) {
        setSeen(current);

        if (current) {
            setOpen(current);
        }
    }

    return (
        <>
            {groups.map((group) => {
                const shown = !group.title || !folds || open === group.title;

                return (
                    <SidebarGroup
                        key={group.title ?? group.items[0]?.title}
                        className="px-2 py-0"
                    >
                        {group.title && (
                            <SidebarGroupLabel asChild>
                                <button
                                    type="button"
                                    aria-expanded={shown}
                                    onClick={() =>
                                        setOpen(shown ? undefined : group.title)
                                    }
                                    className="w-full hover:text-sidebar-foreground"
                                >
                                    {group.title}
                                    <ChevronRight
                                        aria-hidden
                                        className={cn(
                                            'ml-auto transition-transform duration-150',
                                            shown && 'rotate-90',
                                        )}
                                    />
                                </button>
                            </SidebarGroupLabel>
                        )}
                        {shown && (
                            <SidebarMenu>
                                {group.items.map((item) => (
                                    <SidebarMenuItem key={item.title}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={isCurrentOrParentUrl(
                                                item.href,
                                            )}
                                            tooltip={{ children: item.title }}
                                            className="data-[active=true]:[&>svg]:text-spot"
                                        >
                                            <Link href={item.href} prefetch>
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                ))}
                            </SidebarMenu>
                        )}
                    </SidebarGroup>
                );
            })}
        </>
    );
}
