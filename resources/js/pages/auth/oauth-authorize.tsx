import { Head } from '@inertiajs/react';
import { Notice } from '@/components/page';
import { Button } from '@/components/ui/button';
import { approve, deny } from '@/routes/passport/authorizations';

/**
 * What both answers send back. Plain forms on purpose: the answer leads
 * out of the application to the app that asked, where only the browser
 * itself can follow.
 */
function Answer({
    clientId,
    authToken,
    csrfToken,
}: {
    clientId: string;
    authToken: string;
    csrfToken: string;
}) {
    return (
        <>
            <input type="hidden" name="_token" value={csrfToken} />
            <input type="hidden" name="state" value="" />
            <input type="hidden" name="client_id" value={clientId} />
            <input type="hidden" name="auth_token" value={authToken} />
        </>
    );
}

export default function OAuthAuthorize({
    client,
    sentTo,
    onThisComputer,
    authToken,
    csrfToken,
    user,
    worksIn,
    labelsRun,
}: {
    client: { id: string; name: string };
    sentTo: string;
    onThisComputer: boolean;
    authToken: string;
    csrfToken: string;
    user: { name: string; email: string };
    worksIn: string | null;
    labelsRun: number;
}) {
    const answer = (
        <Answer
            clientId={client.id}
            authToken={authToken}
            csrfToken={csrfToken}
        />
    );

    return (
        <>
            <Head title="Connect an app" />

            <div className="space-y-6 text-sm">
                <div className="space-y-3 rounded-xl border bg-card p-4">
                    <p>
                        <span className="font-medium break-words">
                            {client.name}
                        </span>{' '}
                        asks to act as you.
                    </p>
                    <dl className="grid gap-2">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Access is sent to
                            </dt>
                            <dd className="font-mono break-all">
                                {sentTo}
                                {onThisComputer && (
                                    <span className="font-sans text-muted-foreground">
                                        {' '}
                                        (a program on this computer)
                                    </span>
                                )}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                It could
                            </dt>
                            <dd>
                                Read and change everything you can
                                {worksIn
                                    ? labelsRun > 1
                                        ? ` in the label you work in, now ${worksIn}, and so in each of the ${labelsRun} labels you run.`
                                        : ` in ${worksIn}.`
                                    : '.'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                You are
                            </dt>
                            <dd>
                                {user.name}{' '}
                                <span className="text-muted-foreground">
                                    {user.email}
                                </span>
                            </dd>
                        </div>
                    </dl>
                </div>

                {worksIn ? (
                    <p className="text-muted-foreground">
                        Anyone can give an app any name. Connect it only if you
                        started this yourself, just now, from an app you trust,
                        and the address above is where you expect it to go. You
                        disconnect it again under Settings, API tokens.
                    </p>
                ) : (
                    <Notice title="You run no label">
                        An app can only be connected to a label you run as an
                        admin, so there is nothing to connect here.
                    </Notice>
                )}

                <div className="flex gap-3">
                    <form {...deny.form()} className="flex-1">
                        {answer}
                        <Button
                            type="submit"
                            variant="outline"
                            className="w-full"
                        >
                            Cancel
                        </Button>
                    </form>
                    {worksIn && (
                        <form {...approve.form()} className="flex-1">
                            {answer}
                            <Button type="submit" className="w-full">
                                Connect
                            </Button>
                        </form>
                    )}
                </div>
            </div>
        </>
    );
}

OAuthAuthorize.layout = {
    title: 'Connect an app',
    description:
        'An app asks to be connected to your account. Nothing is connected until you say so.',
};
