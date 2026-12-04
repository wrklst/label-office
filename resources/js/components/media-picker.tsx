import { Images } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

export type MediaLibrary = {
    title: string;
    description: string;
    /** The stored files that can be taken, in the order they are offered: those of the record itself first. */
    groups: {
        heading: string;
        items: { id: number; name: string; thumb: string }[];
        onPick: (id: number) => void;
    }[];
    /** Said in place of the files when there is none to take. */
    empty: string;
};

/**
 * Takes one of the files that are stored already, in place of an upload:
 * a button that opens them as pictures to click. Every place that takes
 * a file for a slot offers it beside its upload.
 */
export function MediaPicker({
    title,
    description,
    groups,
    empty,
}: MediaLibrary) {
    const [open, setOpen] = useState(false);
    const filled = groups.filter((group) => group.items.length > 0);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    <Images />
                    Choose from files
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                {filled.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{empty}</p>
                ) : (
                    <div
                        data-media-library
                        className="grid max-h-[60vh] gap-4 overflow-y-auto p-1"
                    >
                        {filled.map((group) => (
                            <section key={group.heading} className="grid gap-2">
                                <h3 className="text-sm font-medium">
                                    {group.heading}
                                </h3>
                                <ul className="grid grid-cols-3 gap-3 sm:grid-cols-4">
                                    {group.items.map((item) => (
                                        <li key={item.id}>
                                            <button
                                                type="button"
                                                aria-label={`Use ${item.name}`}
                                                title={item.name}
                                                className="grid w-full gap-1 rounded-lg border p-1 text-left hover:border-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                onClick={() => {
                                                    setOpen(false);
                                                    group.onPick(item.id);
                                                }}
                                            >
                                                <img
                                                    src={item.thumb}
                                                    alt=""
                                                    width={96}
                                                    height={96}
                                                    loading="lazy"
                                                    decoding="async"
                                                    className="aspect-square w-full rounded-md bg-muted object-cover"
                                                />
                                                <span className="truncate text-xs">
                                                    {item.name}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
