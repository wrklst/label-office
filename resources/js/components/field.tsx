import { Check, ChevronDown, Search } from 'lucide-react';
import {
    Children,
    Fragment,
    isValidElement,
    useEffect,
    useRef,
    useState,
} from 'react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

export function Field({
    label,
    htmlFor,
    error,
    hint,
    children,
    className,
    required,
}: {
    label: string;
    htmlFor?: string;
    error?: string;
    hint?: ReactNode;
    children: ReactNode;
    className?: string;
    required?: boolean;
}) {
    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={htmlFor}>
                {label}
                {required && <span className="text-red-600"> *</span>}
            </Label>
            {children}
            {hint && !error && (
                <p className="text-xs text-muted-foreground">{hint}</p>
            )}
            <InputError message={error} />
        </div>
    );
}

const CHEVRON =
    "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23888' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E\")";

/** A list longer than this gets a search box. */
const SEARCHABLE_ABOVE = 10;

type Entry = {
    value: string;
    label: string;
    group: string | null;
    disabled: boolean;
};

/** The <option>s among the children of a select, through fragments and groups. */
function entriesOf(children: ReactNode, group: string | null = null): Entry[] {
    return Children.toArray(children).flatMap((child) => {
        if (
            !isValidElement<{
                value?: string | number;
                label?: string;
                disabled?: boolean;
                children?: ReactNode;
            }>(child)
        ) {
            return [];
        }

        if (child.type !== 'option') {
            return entriesOf(
                child.props.children,
                child.type === 'optgroup' ? (child.props.label ?? null) : group,
            );
        }

        // An option reads as its text; what else stands in it has no words.
        const label = Children.toArray(child.props.children)
            .filter(
                (part): part is string | number =>
                    typeof part === 'string' || typeof part === 'number',
            )
            .join('');

        return [
            {
                value: String(child.props.value ?? label),
                label,
                group,
                disabled: !!child.props.disabled,
            },
        ];
    });
}

/**
 * The one select, styled like the inputs. Up to ten choices it is the
 * browser's own; with more it opens a list with a search box. Either
 * way a real <select> holds the value, so `name`, `value`, `onChange`
 * and `required` work the same.
 */
export function SelectInput({
    options,
    placeholder,
    className,
    children,
    ...props
}: ComponentProps<'select'> & {
    options?: (Option | { id: string; name: string } | string)[];
    placeholder?: string;
}) {
    const listed = (
        <>
            {placeholder !== undefined && (
                <option value="">{placeholder}</option>
            )}
            {options?.map((option) =>
                typeof option === 'string' ? (
                    <option key={option} value={option}>
                        {option}
                    </option>
                ) : (
                    <option key={option.id} value={option.id}>
                        {option.name}
                    </option>
                ),
            )}
            {children}
        </>
    );
    const entries = entriesOf(listed);

    // A list that grows past ten while the page is open is built anew as the searchable one.
    if (
        !props.multiple &&
        entries.filter((entry) => entry.value !== '').length > SEARCHABLE_ABOVE
    ) {
        return (
            <SearchableSelect
                entries={entries}
                className={className}
                {...props}
            >
                {listed}
            </SearchableSelect>
        );
    }

    return (
        <select
            style={{ backgroundImage: CHEVRON }}
            className={cn(
                'h-9 w-full min-w-0 appearance-none truncate rounded-md border border-input bg-transparent bg-[length:1rem] bg-[position:right_0.5rem_center] bg-no-repeat pr-8 pl-2.5 text-sm leading-[2.125rem] shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30',
                className,
            )}
            {...props}
        >
            {listed}
        </select>
    );
}

/**
 * A select with a search box, for a list too long to scan. The <select>
 * itself stays in the page, unseen: the form sends it and the page
 * controls it as before, and choosing from the list changes it the way
 * a person would.
 */
function SearchableSelect({
    entries,
    className,
    children,
    id,
    onChange,
    ...props
}: ComponentProps<'select'> & { entries: Entry[] }) {
    const root = useRef<HTMLDivElement>(null);
    const select = useRef<HTMLSelectElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const [inner, setInner] = useState(
        String(props.defaultValue ?? entries[0]?.value ?? ''),
    );
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [active, setActive] = useState(0);
    const [upward, setUpward] = useState(false);

    const current = props.value !== undefined ? String(props.value) : inner;
    const chosen = entries.find((entry) => entry.value === current);
    const term = search.trim().toLowerCase();
    const found = entries.filter(
        (entry) => term === '' || entry.label.toLowerCase().includes(term),
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        const close = (event: MouseEvent) => {
            if (!root.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', close);

        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    // A form that is reset puts its select back; the button follows.
    useEffect(() => {
        const form = select.current?.form;
        const reset = () =>
            setTimeout(() => setInner(select.current?.value ?? ''));

        form?.addEventListener('reset', reset);

        return () => form?.removeEventListener('reset', reset);
    }, []);

    const shut = () => {
        setOpen(false);
        setSearch('');
        setActive(0);
        button.current?.focus();
    };

    const choose = (entry: Entry | undefined) => {
        if (!entry || entry.disabled || !select.current) {
            return;
        }

        // Set and announced as the browser does when a person chooses, so `onChange` of the page hears it.
        select.current.value = entry.value;
        select.current.dispatchEvent(new Event('change', { bubbles: true }));
        shut();
    };

    return (
        <div
            ref={root}
            className={cn('relative h-9 w-full min-w-0 text-sm', className)}
        >
            <select
                ref={select}
                tabIndex={-1}
                aria-hidden
                // Unseen, but in the page: an empty required one still stops the form.
                className="pointer-events-none absolute bottom-0 left-4 size-px opacity-0"
                {...props}
                onChange={(event) => {
                    setInner(event.target.value);
                    onChange?.(event);
                }}
            >
                {children}
            </select>
            <button
                ref={button}
                type="button"
                id={id}
                disabled={props.disabled}
                aria-label={props['aria-label']}
                aria-haspopup="listbox"
                aria-expanded={open}
                onClick={(event) => {
                    // Without room below, the list opens above the field.
                    const { top, bottom } =
                        event.currentTarget.getBoundingClientRect();

                    setUpward(
                        window.innerHeight - bottom < 340 &&
                            top > window.innerHeight - bottom,
                    );
                    setOpen(!open);
                }}
                className="flex h-full w-full min-w-0 items-center gap-2 rounded-md border border-input bg-transparent pr-2 pl-2.5 text-left shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30"
            >
                <span
                    className={cn(
                        'min-w-0 flex-1 truncate',
                        current === '' && 'text-muted-foreground',
                    )}
                >
                    {chosen?.label ?? ''}
                </span>
                <ChevronDown className="size-4 shrink-0 text-muted-foreground" />
            </button>

            {open && (
                <div
                    className={cn(
                        'absolute z-50 w-full min-w-64 rounded-md border bg-popover text-sm text-popover-foreground shadow-md',
                        upward ? 'bottom-full mb-1' : 'mt-1',
                    )}
                >
                    <div className="flex items-center gap-2 border-b px-2.5">
                        <Search className="size-4 shrink-0 text-muted-foreground" />
                        <input
                            autoFocus
                            value={search}
                            onChange={(event) => {
                                setSearch(event.target.value);
                                setActive(0);
                            }}
                            onKeyDown={(event) => {
                                if (event.key === 'Escape') {
                                    shut();
                                } else if (event.key === 'ArrowDown') {
                                    event.preventDefault();
                                    setActive(
                                        Math.min(active + 1, found.length - 1),
                                    );
                                } else if (event.key === 'ArrowUp') {
                                    event.preventDefault();
                                    setActive(Math.max(active - 1, 0));
                                } else if (event.key === 'Enter') {
                                    // Enter takes the marked match and must not send the form around it.
                                    event.preventDefault();
                                    choose(found[active]);
                                }
                            }}
                            placeholder="Search…"
                            aria-label="Search"
                            className="h-9 w-full bg-transparent text-sm outline-none"
                        />
                    </div>
                    <ul role="listbox" className="max-h-72 overflow-y-auto p-1">
                        {found.map((entry, position) => (
                            <Fragment key={`${entry.group} ${entry.value}`}>
                                {entry.group !== null &&
                                    entry.group !==
                                        found[position - 1]?.group && (
                                        <li
                                            role="presentation"
                                            className="px-2 pt-2 pb-1 text-xs text-muted-foreground"
                                        >
                                            {entry.group}
                                        </li>
                                    )}
                                <li
                                    ref={
                                        position === active
                                            ? (item) =>
                                                  item?.scrollIntoView({
                                                      block: 'nearest',
                                                  })
                                            : undefined
                                    }
                                    role="option"
                                    aria-selected={entry.value === current}
                                    aria-disabled={entry.disabled}
                                    onClick={() => choose(entry)}
                                    onMouseEnter={() => setActive(position)}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-2 rounded px-2 py-1.5',
                                        position === active && 'bg-accent',
                                        entry.value === '' &&
                                            'text-muted-foreground',
                                        entry.disabled &&
                                            'cursor-not-allowed opacity-50',
                                    )}
                                >
                                    <span className="min-w-0 flex-1 truncate">
                                        {entry.label}
                                    </span>
                                    {entry.value === current && (
                                        <Check className="size-4 shrink-0" />
                                    )}
                                </li>
                            </Fragment>
                        ))}
                        {found.length === 0 && (
                            <li className="px-2 py-1.5 text-muted-foreground">
                                Nothing found
                            </li>
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
}

/**
 * The one checkbox. `withZero` also sends "0" when it is unchecked, for
 * plain forms whose server reads the field as a boolean.
 */
export function CheckField({
    label,
    hint,
    className,
    withZero,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
    label: string;
    hint?: ReactNode;
    withZero?: boolean;
}) {
    return (
        <label className={cn('flex items-start gap-2.5 text-sm', className)}>
            {withZero && <input type="hidden" name={props.name} value="0" />}
            <input
                type="checkbox"
                className="mt-0.5 size-4 rounded border-input accent-primary"
                {...(withZero ? { value: '1' } : {})}
                {...props}
            />
            <span>
                <span className="font-medium">{label}</span>
                {hint && (
                    <span className="block text-xs text-muted-foreground">
                        {hint}
                    </span>
                )}
            </span>
        </label>
    );
}
