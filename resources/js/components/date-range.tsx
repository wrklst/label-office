import { SelectInput, Field } from '@/components/field';
import { Input } from '@/components/ui/input';
import { useFilters } from '@/hooks/use-filters';

type Values = {
    from?: string | null;
    to?: string | null;
    date?: string | null;
};

type Preset = { key: string; label: string; from: string; to: string };

/** A day as Y-m-d, in the browser's own time. */
const day = (date: Date) => date.toLocaleDateString('sv-SE');

/**
 * The ranges on offer, counted from today in this browser. Day 0 of a
 * month is the last day of the month before, and a month below zero or
 * above eleven is one of the year before or after.
 */
function presets(): Preset[] {
    const now = new Date();
    const year = now.getFullYear();
    const month = now.getMonth();
    const quarter = month - (month % 3);
    const range = (
        key: string,
        label: string,
        from: Date,
        to: Date,
    ): Preset => ({ key, label, from: day(from), to: day(to) });

    return [
        range(
            'this-month',
            'This month',
            new Date(year, month, 1),
            new Date(year, month + 1, 0),
        ),
        range(
            'last-month',
            'Last month',
            new Date(year, month - 1, 1),
            new Date(year, month, 0),
        ),
        range(
            'this-quarter',
            'This quarter',
            new Date(year, quarter, 1),
            new Date(year, quarter + 3, 0),
        ),
        range(
            'last-quarter',
            'Last quarter',
            new Date(year, quarter - 3, 1),
            new Date(year, quarter, 0),
        ),
        range(
            'this-year',
            'This year',
            new Date(year, 0, 1),
            new Date(year, 11, 31),
        ),
        range(
            'last-year',
            'Last year',
            new Date(year - 1, 0, 1),
            new Date(year - 1, 11, 31),
        ),
        range(
            'last-12-months',
            'Last 12 months',
            new Date(year, month - 11, 1),
            new Date(year, month + 1, 0),
        ),
    ];
}

/**
 * From and to dates, and which date they count: the sale date or the paid
 * date (`date=paid`). The one control for every page with a date range.
 *
 * With a `url` it filters that list as the dates are typed, and offers the
 * usual ranges in a list in front of the two fields: this and last month,
 * quarter and year, the last twelve months, and no dates at all. Without
 * one it is two fields of the surrounding form, labelled "Paid from" and
 * "Paid until" for a royalty tool, which always counts paid dates.
 *
 * Native date fields show dates the way the browser is set to; only the
 * rest of the page is fixed to one format.
 */
export function DateRange(
    props:
        | {
              url: string;
              filters: object;
              /** What an empty range means, for a page that does not show all time. */
              note?: string;
              /** Offer the choice between sale date and paid date. */
              byDate?: boolean;
          }
        | {
              url?: undefined;
              defaults: Values;
              errors: Record<string, string>;
              required?: boolean;
          },
) {
    if (props.url === undefined) {
        return <RangeFields {...props} />;
    }

    return <LiveRange {...props} />;
}

function LiveRange({
    url,
    filters,
    note,
    byDate = true,
}: {
    url: string;
    filters: object;
    note?: string;
    byDate?: boolean;
}) {
    const current = filters as Values &
        Record<string, string | number | boolean | null | undefined>;
    const { apply } = useFilters(url, current);
    const ranges = presets();
    // Dates typed by hand that are none of the ranges are named as such, so the list never claims a range that is not set.
    const chosen =
        !current.from && !current.to
            ? ''
            : (ranges.find(
                  (range) =>
                      range.from === current.from && range.to === current.to,
              )?.key ?? 'other');

    return (
        <div className="flex flex-wrap items-center gap-3">
            {byDate && (
                <SelectInput
                    aria-label="Date used"
                    value={current.date ?? ''}
                    onChange={(event) => apply({ date: event.target.value })}
                    className="w-40"
                >
                    <option value="">By sale date</option>
                    <option value="paid">By paid date</option>
                </SelectInput>
            )}
            <SelectInput
                aria-label="Dates"
                value={chosen}
                onChange={(event) => {
                    const range = ranges.find(
                        (range) => range.key === event.target.value,
                    );

                    if (range) {
                        apply({ from: range.from, to: range.to });
                    } else if (event.target.value === '') {
                        apply({ from: '', to: '' });
                    }
                }}
                className="w-40"
            >
                {/* A page that says what no dates mean shows that range, never all time. */}
                {!note && <option value="">All time</option>}
                {ranges.map((range) => (
                    <option key={range.key} value={range.key}>
                        {range.label}
                    </option>
                ))}
                {chosen === 'other' && (
                    <option value="other">Other dates</option>
                )}
            </SelectInput>
            <Input
                aria-label="From"
                type="date"
                key={`from-${current.from ?? ''}`}
                defaultValue={current.from ?? ''}
                onChange={(event) => apply({ from: event.target.value }, true)}
                className="w-40"
            />
            <span className="text-sm text-muted-foreground">to</span>
            <Input
                aria-label="To"
                type="date"
                key={`to-${current.to ?? ''}`}
                defaultValue={current.to ?? ''}
                onChange={(event) => apply({ to: event.target.value }, true)}
                className="w-40"
            />
            {note && (
                <span className="text-xs text-muted-foreground">{note}</span>
            )}
        </div>
    );
}

function RangeFields({
    defaults,
    errors,
    required = true,
}: {
    defaults: Values;
    errors: Record<string, string>;
    required?: boolean;
}) {
    return (
        <>
            <Field
                label="Paid from"
                htmlFor="from"
                error={errors.from}
                required={required}
            >
                <Input
                    id="from"
                    name="from"
                    type="date"
                    defaultValue={defaults.from ?? ''}
                    required={required}
                />
            </Field>
            <Field
                label="Paid until"
                htmlFor="to"
                error={errors.to}
                required={required}
            >
                <Input
                    id="to"
                    name="to"
                    type="date"
                    defaultValue={defaults.to ?? ''}
                    required={required}
                />
            </Field>
        </>
    );
}
