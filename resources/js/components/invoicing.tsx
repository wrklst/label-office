import { Badge } from '@/components/ui/badge';

export type StatementState = 'not_invoiced' | 'partly' | 'invoiced' | 'paid';

export type InvoiceStatus =
    | 'pending'
    | 'failed'
    | 'draft'
    | 'open'
    | 'paid'
    | 'voided';

const STATEMENT: Record<
    StatementState,
    { label: string; variant: 'warning' | 'info' | 'success' }
> = {
    not_invoiced: { label: 'Not invoiced', variant: 'warning' },
    partly: { label: 'Partly invoiced', variant: 'warning' },
    invoiced: { label: 'Invoiced, not paid', variant: 'info' },
    paid: { label: 'Paid', variant: 'success' },
};

const INVOICE: Record<
    InvoiceStatus,
    {
        label: string;
        variant: 'outline' | 'info' | 'success' | 'destructive';
    }
> = {
    pending: { label: 'Being created', variant: 'outline' },
    failed: { label: 'Check Lexware', variant: 'destructive' },
    draft: { label: 'Draft', variant: 'outline' },
    open: { label: 'Open', variant: 'info' },
    paid: { label: 'Paid', variant: 'success' },
    voided: { label: 'Voided', variant: 'outline' },
};

/** How far a statement a distributor pays only against an invoice is invoiced. */
export function StatementInvoicing({ state }: { state: StatementState }) {
    return (
        <Badge variant={STATEMENT[state].variant}>
            {STATEMENT[state].label}
        </Badge>
    );
}

export function InvoiceStatusBadge({ status }: { status: InvoiceStatus }) {
    return (
        <Badge variant={INVOICE[status].variant}>{INVOICE[status].label}</Badge>
    );
}
