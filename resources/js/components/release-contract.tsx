import { Link, router } from '@inertiajs/react';
import CatalogController from '@/actions/App/Http/Controllers/CatalogController';
import ReleaseController from '@/actions/App/Http/Controllers/ReleaseController';
import { CheckField, Field } from '@/components/field';
import { FormDialog } from '@/components/form-dialog';
import { RecordLink } from '@/components/record-link';
import { RecordSelect } from '@/components/record-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { plural } from '@/lib/format';
import type { Option } from '@/types';

/**
 * What the contracts of a release's tracks add up to: the one contract they
 * share, how many they have when they differ, or a warning that tracks have
 * none. Only that last case is a missing contract; with `href` the warning
 * links to where it is added. A release has no contract of its own.
 */
export function ReleaseContract({
    contract,
    contracts,
    tracksWithoutContract,
    href,
    className,
}: {
    contract: Option | null;
    contracts: number;
    tracksWithoutContract: number;
    href?: string;
    className?: string;
}) {
    if (contract) {
        return (
            <RecordLink to="contract" id={contract.id} className={className}>
                {contract.name}
            </RecordLink>
        );
    }

    if (tracksWithoutContract > 0) {
        const text =
            contracts === 0
                ? 'No contract'
                : `${plural(tracksWithoutContract, 'track')} without contract`;

        return (
            <Badge variant="warning" asChild={href !== undefined}>
                {href === undefined ? text : <Link href={href}>{text}</Link>}
            </Badge>
        );
    }

    if (contracts === 0) {
        return <span className="text-muted-foreground">–</span>;
    }

    return (
        <Badge
            variant="outline"
            title="Every track has a contract; the tracks have different ones."
        >
            {plural(contracts, 'contract')}
        </Badge>
    );
}

/** Sets or clears the contract of one track, saved at once. */
export function assignTrackContract(trackId: number, value: number | '') {
    router.patch(
        CatalogController.assign.url(),
        { id: trackId, contract_id: value === '' ? null : value },
        { preserveScroll: true, preserveState: true },
    );
}

/**
 * Writes one contract on the tracks of a release: on those without one, or
 * on all of them.
 */
export function SetContractDialog({ releaseId }: { releaseId: number }) {
    return (
        <FormDialog
            title="Set contract on all tracks"
            description="A release has no contract of its own. This writes the contract on its tracks."
            form={ReleaseController.contract.form(releaseId)}
            submitLabel="Set contract"
            trigger={
                <Button type="button" variant="outline" size="sm">
                    Set contract on all tracks
                </Button>
            }
        >
            {(errors) => (
                <>
                    <Field
                        label="Contract"
                        htmlFor="contract_id"
                        error={errors.contract_id}
                        hint="Leave empty to remove the contract."
                    >
                        <RecordSelect
                            id="contract_id"
                            name="contract_id"
                            records="contracts"
                            placeholder="No contract"
                        />
                    </Field>
                    <CheckField
                        name="replace"
                        value="1"
                        label="Also replace the contracts tracks already have"
                        hint="Without it, tracks that have a contract keep it."
                    />
                </>
            )}
        </FormDialog>
    );
}
