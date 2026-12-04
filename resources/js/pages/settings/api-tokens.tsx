import { Form, Link, usePage } from '@inertiajs/react';
import { Check, Copy, Unplug } from 'lucide-react';
import { useState } from 'react';
import ApiTokensController from '@/actions/App/Http/Controllers/Settings/ApiTokensController';
import { DeleteButton } from '@/components/delete-button';
import { Field, SelectInput } from '@/components/field';
import { EmptyState, Notice, Page, Panel } from '@/components/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useClipboard } from '@/hooks/use-clipboard';
import { dateTime } from '@/lib/format';
import { handbook } from '@/routes';
import { index } from '@/routes/api-tokens';

type Token = {
    id: string;
    name: string;
    access: string | null;
    made_by: string | null;
    created_at: string | null;
    last_used_at: string | null;
    expires_at: string | null;
    expired: boolean;
};

type App = {
    id: string;
    name: string | null;
    sent_to: string | null;
    connected_at: string | null;
    last_used_at: string | null;
};

type Level = { id: string; name: string; description: string };

/** A value to copy: an address, or the token while it can still be read. */
function Copyable({ label, value }: { label: string; value: string }) {
    const [copied, copy] = useClipboard();

    return (
        <div className="flex gap-2">
            <Input
                readOnly
                value={value}
                aria-label={label}
                className="font-mono text-xs"
                onFocus={(event) => event.currentTarget.select()}
            />
            <Button
                type="button"
                variant="outline"
                onClick={() => void copy(value)}
            >
                {copied === value ? <Check /> : <Copy />}
                {copied === value ? 'Copied' : 'Copy'}
            </Button>
        </div>
    );
}

export default function ApiTokens({
    tokens,
    apps,
    levels,
    days,
    apiUrl,
    mcpUrl,
}: {
    tokens: Token[];
    apps: App[];
    levels: Level[];
    days: number[];
    apiUrl: string;
    mcpUrl: string;
}) {
    const { props, flash } = usePage();
    const labelName = props.label?.name ?? 'this label';
    const made = flash.apiToken as { name: string; token: string } | undefined;
    const [access, setAccess] = useState(levels[0].id);

    return (
        <Page
            title="API tokens"
            description={
                <>
                    A token lets a program work with {labelName} without signing
                    in: a website that shows the releases, a script, or an AI
                    assistant.{' '}
                    <Link
                        href={handbook('53-api-and-mcp')}
                        className="underline underline-offset-4"
                    >
                        How the API and the MCP server work
                    </Link>
                </>
            }
        >
            {made && (
                <Notice title={`Your token “${made.name}”`}>
                    <div className="mt-2 space-y-2">
                        <Copyable label="New token" value={made.token} />
                        <p>
                            Copy it now. It is not shown again: only a
                            fingerprint of it is kept, so nobody can read it
                            here later, you included.
                        </p>
                    </div>
                </Notice>
            )}

            <Panel
                title={`Tokens of ${labelName}`}
                description="Each acts as the admin who made it and stops working when that person no longer runs the label."
                flush
            >
                {tokens.length === 0 ? (
                    <EmptyState compact title="No tokens yet." />
                ) : (
                    <ul className="divide-y text-sm">
                        {tokens.map((token) => (
                            <li
                                key={token.id}
                                className="flex items-center justify-between gap-3 px-3 py-2"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {token.name}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        Made by {token.made_by ?? 'someone'} on{' '}
                                        {dateTime(token.created_at)} ·{' '}
                                        {token.last_used_at
                                            ? `last used ${dateTime(token.last_used_at)}`
                                            : 'never used'}{' '}
                                        ·{' '}
                                        {token.expires_at
                                            ? `${token.expired ? 'ended' : 'ends'} ${dateTime(token.expires_at)}`
                                            : 'no end'}
                                    </span>
                                </span>
                                <span className="flex shrink-0 items-center gap-1">
                                    {token.expired && (
                                        <Badge variant="warning">Ended</Badge>
                                    )}
                                    <Badge variant="outline">
                                        {token.access ?? 'Nothing'}
                                    </Badge>
                                    <DeleteButton
                                        url={ApiTokensController.destroy.url(
                                            token.id,
                                        )}
                                        title={`Delete the token “${token.name}”?`}
                                        triggerLabel={`Delete ${token.name}`}
                                        description="Whatever uses this token stops working at once. This cannot be undone: make a new token to replace it."
                                    />
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            <Panel
                title="Make a token"
                description="Give each program its own token, so one can be deleted without stopping the others."
            >
                <Form
                    {...ApiTokensController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    onSuccess={() => setAccess(levels[0].id)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <Field
                                label="Name"
                                htmlFor="token_name"
                                error={errors.name}
                                required
                                hint="What uses it, for example “Website” or “Accounting script”."
                            >
                                <Input id="token_name" name="name" required />
                            </Field>
                            <Field
                                label="Access"
                                htmlFor="token_access"
                                error={errors.access}
                                required
                                hint={
                                    levels.find((level) => level.id === access)
                                        ?.description
                                }
                            >
                                <SelectInput
                                    id="token_access"
                                    name="access"
                                    value={access}
                                    onChange={(event) =>
                                        setAccess(event.target.value)
                                    }
                                    options={levels}
                                />
                            </Field>
                            <Field
                                label="Ends"
                                htmlFor="token_expires"
                                error={errors.expires}
                                required
                                hint="A token with an end limits what a lost copy is worth. One without an end works until it is deleted."
                            >
                                <SelectInput
                                    id="token_expires"
                                    name="expires"
                                    defaultValue="365"
                                >
                                    {days.map((count) => (
                                        <option key={count} value={count}>
                                            After {count} days
                                        </option>
                                    ))}
                                    <option value="never">No end</option>
                                </SelectInput>
                            </Field>
                            {access === 'website' && (
                                <p className="text-xs text-muted-foreground">
                                    A website token may sit in the code of a
                                    page, where every visitor can read it: it
                                    opens nothing but what the website shows
                                    anyway.
                                </p>
                            )}
                            {access === 'write' && (
                                <p className="text-xs text-muted-foreground">
                                    Keep this token like a password. Whoever
                                    holds it changes and deletes the records of{' '}
                                    {labelName}.
                                </p>
                            )}
                            <div>
                                <Button disabled={processing}>
                                    Make token
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </Panel>

            <Panel
                title="Where programs connect"
                description="A program sends its token with every request, as “Authorization: Bearer” followed by the token."
            >
                <div className="grid gap-4">
                    <Field
                        label="API"
                        hint="For websites and scripts. The website endpoints are under /website."
                    >
                        <Copyable label="Address of the API" value={apiUrl} />
                    </Field>
                    <Field
                        label="MCP server"
                        hint="For AI assistants. An assistant that supports it asks you to sign in here and connect it instead of taking a token."
                    >
                        <Copyable
                            label="Address of the MCP server"
                            value={mcpUrl}
                        />
                    </Field>
                </div>
            </Panel>

            <Panel
                title="Apps connected to your account"
                description="Apps you allowed to act as you, such as an AI assistant using the MCP server. They work in the label you work in and reach every label you run. Other admins see their own here."
                flush
            >
                {apps.length === 0 ? (
                    <EmptyState compact title="No connected apps." />
                ) : (
                    <ul className="divide-y text-sm">
                        {apps.map((app) => (
                            <li
                                key={app.id}
                                className="flex items-center justify-between gap-3 px-3 py-2"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">
                                        {app.name ?? 'Unnamed app'}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {app.sent_to &&
                                            `Access goes to ${app.sent_to} · `}
                                        connected {dateTime(app.connected_at)} ·{' '}
                                        {app.last_used_at
                                            ? `last used ${dateTime(app.last_used_at)}`
                                            : 'never used'}
                                    </span>
                                </span>
                                <DeleteButton
                                    url={ApiTokensController.disconnect.url(
                                        app.id,
                                    )}
                                    icon={
                                        <Unplug className="text-muted-foreground" />
                                    }
                                    confirmLabel="Disconnect"
                                    title={`Disconnect ${app.name ?? 'this app'}?`}
                                    triggerLabel={`Disconnect ${app.name ?? 'app'}`}
                                    description="The app can no longer act as you. To use it again, connect it again from the app."
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </Page>
    );
}

ApiTokens.layout = { breadcrumbs: [{ title: 'API tokens', href: index() }] };
