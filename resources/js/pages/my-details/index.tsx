import { Form } from '@inertiajs/react';
import MyDetailsController from '@/actions/App/Http/Controllers/MyDetailsController';
import { Field } from '@/components/field';
import { EmptyState, Notice, Page, Panel } from '@/components/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { date } from '@/lib/format';
import { index } from '@/routes/my-details';

type Group = {
    label: { id: number; name: string };
    details: {
        name: string;
        legal_name: string | null;
        address: string | null;
        country: string | null;
        vat_id: string | null;
        payment_details: string | null;
    };
    confirmed_on: string | null;
};

export default function MyDetails({ groups }: { groups: Group[] }) {
    return (
        <Page
            title="My details"
            description="What each label has on file about you and where it pays you. Check it, correct what is out of date, and confirm."
        >
            {groups.length === 0 && (
                <EmptyState
                    title="Nothing to confirm"
                    description="Once a label has linked your account to a payee, the details it has about you appear here."
                />
            )}
            {groups.map(({ label, details, confirmed_on }) => (
                <Panel
                    key={label.id}
                    title={label.name}
                    description={
                        confirmed_on
                            ? `You confirmed these details on ${date(confirmed_on)}.`
                            : `Listed as ${details.name}.`
                    }
                >
                    <Form
                        {...MyDetailsController.update.form(label.id)}
                        options={{ preserveScroll: true }}
                        className="grid max-w-2xl gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {!confirmed_on && (
                                    <Notice title="Not confirmed yet">
                                        {label.name} pays you by what is on this
                                        page. Fill it in, or check what the
                                        label entered, and confirm.
                                    </Notice>
                                )}
                                <Field
                                    label="Legal name"
                                    htmlFor={`legal_name_${label.id}`}
                                    error={errors.legal_name}
                                    hint="The person or company that signs agreements and is paid."
                                >
                                    <Input
                                        id={`legal_name_${label.id}`}
                                        name="legal_name"
                                        defaultValue={details.legal_name ?? ''}
                                    />
                                </Field>
                                <Field
                                    label="Address"
                                    htmlFor={`address_${label.id}`}
                                    error={errors.address}
                                >
                                    <Textarea
                                        id={`address_${label.id}`}
                                        name="address"
                                        rows={3}
                                        defaultValue={details.address ?? ''}
                                    />
                                </Field>
                                <div className="grid grid-cols-2 gap-4">
                                    <Field
                                        label="Country"
                                        htmlFor={`country_${label.id}`}
                                        error={errors.country}
                                        hint="Two-letter code of your tax residence."
                                    >
                                        <Input
                                            id={`country_${label.id}`}
                                            name="country"
                                            maxLength={2}
                                            className="w-20 uppercase"
                                            defaultValue={details.country ?? ''}
                                            placeholder="DE"
                                        />
                                    </Field>
                                    <Field
                                        label="VAT ID"
                                        htmlFor={`vat_id_${label.id}`}
                                        error={errors.vat_id}
                                    >
                                        <Input
                                            id={`vat_id_${label.id}`}
                                            name="vat_id"
                                            defaultValue={details.vat_id ?? ''}
                                        />
                                    </Field>
                                </div>
                                <Field
                                    label="Payment details"
                                    htmlFor={`payment_details_${label.id}`}
                                    error={errors.payment_details}
                                    hint={`Account holder, IBAN and BIC, or the account you are paid on otherwise. Stored encrypted and shown only to the people who run ${label.name}. After a change the label asks you about it before it pays to the new account.`}
                                >
                                    <Textarea
                                        id={`payment_details_${label.id}`}
                                        name="payment_details"
                                        rows={4}
                                        autoComplete="off"
                                        defaultValue={
                                            details.payment_details ?? ''
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="justify-self-start"
                                >
                                    Confirm these details
                                </Button>
                            </>
                        )}
                    </Form>
                </Panel>
            ))}
        </Page>
    );
}

MyDetails.layout = { breadcrumbs: [{ title: 'My details', href: index() }] };
