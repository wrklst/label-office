<?php

namespace App\Services\Invoicing;

use App\Models\Label;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * The Lexware Office Public API, see https://developers.lexware.io/docs/,
 * with the label's own API key. There is no sandbox: every call reaches
 * the real account. A singleton, so all calls in one process share the
 * throttle.
 *
 * @phpstan-type LexwareInvoice array{id: string, number: string|null, issued_on: string|null, status: string, net_total: string|null, gross_total: string, contact_id: string|null, recipient: string, service_from: string|null, service_until: string|null}
 */
#[Singleton]
class Lexware
{
    public const string BASE_URL = 'https://api.lexware.io/v1';

    /** Lexware allows 2 requests a second and limits clients running exactly at it, so calls start 550 ms apart. */
    private const int MIN_INTERVAL_MS = 550;

    /** Lexware is a German service; its dates are Berlin days. */
    private const string TIMEZONE = 'Europe/Berlin';

    private ?CarbonInterface $lastRequestAt = null;

    /**
     * Read the account a key belongs to, which proves the key.
     *
     * @return array{company_name: string, small_business: bool}
     *
     * @throws LexwareException
     */
    public function account(#[\SensitiveParameter] string $key): array
    {
        $profile = $this->get($key, 'profile');

        return [
            'company_name' => (string) ($profile['companyName'] ?? ''),
            'small_business' => (bool) ($profile['smallBusiness'] ?? false),
        ];
    }

    /**
     * Customers whose name contains the text, at least 3 characters.
     *
     * @return list<array{id: string, name: string}>
     *
     * @throws LexwareException
     */
    public function contacts(Label $label, string $name): array
    {
        // Lexware wants &, < and > HTML-encoded in a contact search, then URL-encoded.
        $result = $this->get($this->key($label), 'contacts', ['name' => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $name), 'customer' => 'true', 'size' => 100]);

        return array_values(array_map(fn (array $contact): array => [
            'id' => (string) $contact['id'],
            'name' => (string) ($contact['company']['name'] ?? trim(($contact['person']['firstName'] ?? '').' '.($contact['person']['lastName'] ?? ''))),
        ], array_filter((array) ($result['content'] ?? []), fn (mixed $contact): bool => is_array($contact) && isset($contact['id']))));
    }

    /**
     * The invoices addressed to a contact, newest first, drafts and voided ones included.
     *
     * @return list<array{id: string, number: string|null, issued_on: string|null, status: string, gross_total: string, recipient: string}>
     *
     * @throws LexwareException
     */
    public function invoicesOf(Label $label, string $contactId): array
    {
        $invoices = [];

        // ponytail: the first 250 are plenty for one distributor's invoices; page on when a label has more.
        $result = $this->get($this->key($label), 'voucherlist', [
            'voucherType' => 'invoice',
            'voucherStatus' => 'draft,open,paid,paidoff,voided',
            'contactId' => $contactId,
            'sort' => 'voucherDate,DESC',
            'size' => 250,
        ]);

        foreach ((array) ($result['content'] ?? []) as $voucher) {
            $invoices[] = [
                'id' => (string) $voucher['id'],
                'number' => isset($voucher['voucherNumber']) ? (string) $voucher['voucherNumber'] : null,
                'issued_on' => self::day($voucher['voucherDate'] ?? null),
                'status' => self::status((string) ($voucher['voucherStatus'] ?? 'open')),
                'gross_total' => number_format((float) ($voucher['totalAmount'] ?? 0), 2, '.', ''),
                'recipient' => (string) ($voucher['contactName'] ?? ''),
            ];
        }

        return $invoices;
    }

    /**
     * One invoice as it is now.
     *
     * @return LexwareInvoice
     *
     * @throws LexwareException
     */
    public function invoice(Label $label, string $id): array
    {
        $invoice = $this->get($this->key($label), 'invoices/'.rawurlencode($id));

        return [
            'id' => $id,
            'number' => isset($invoice['voucherNumber']) ? (string) $invoice['voucherNumber'] : null,
            'issued_on' => self::day($invoice['voucherDate'] ?? null),
            'status' => self::status((string) ($invoice['voucherStatus'] ?? 'open')),
            'net_total' => isset($invoice['totalPrice']['totalNetAmount']) ? number_format((float) $invoice['totalPrice']['totalNetAmount'], 2, '.', '') : null,
            'gross_total' => number_format((float) ($invoice['totalPrice']['totalGrossAmount'] ?? 0), 2, '.', ''),
            'contact_id' => isset($invoice['address']['contactId']) ? (string) $invoice['address']['contactId'] : null,
            'recipient' => (string) ($invoice['address']['name'] ?? ''),
            // The service period, or the one day of service; null for an invoice without either.
            'service_from' => self::day($invoice['shippingConditions']['shippingDate'] ?? null),
            'service_until' => self::day($invoice['shippingConditions']['shippingEndDate'] ?? $invoice['shippingConditions']['shippingDate'] ?? null),
        ];
    }

    /**
     * The day the last payment of an invoice was booked, or null while it is not paid in full.
     *
     * @throws LexwareException
     */
    public function paidOn(Label $label, string $id): ?string
    {
        $payments = $this->get($this->key($label), 'payments/'.rawurlencode($id));

        if ((float) ($payments['openAmount'] ?? 1) > 0) {
            return null;
        }

        $days = array_filter(array_map(fn (mixed $item): ?string => is_array($item) ? self::day($item['postingDate'] ?? null) : null, (array) ($payments['paymentItems'] ?? [])));

        return $days === [] ? null : max($days);
    }

    /**
     * Create an invoice draft and return its id. Without ?finalize=true it
     * stays a draft, which only the Lexware web app can finalize. Never
     * retried: a timeout or a 5xx may still have created it.
     *
     * @param  array<string, mixed>  $invoice
     *
     * @throws LexwareException With `mayHaveSucceeded` after a timeout or a 5xx.
     */
    public function createDraft(Label $label, array $invoice): string
    {
        $unknown = fn (string $reason): LexwareException => new LexwareException(
            __(':reason Lexware may still have created the draft: check your drafts there before trying again.', ['reason' => $reason]),
            mayHaveSucceeded: true,
        );

        try {
            // Longer than Lexware's own 30 second gateway timeout, so its 504 arrives instead of ours.
            $response = $this->request($this->key($label))->timeout(40)->post('invoices', $invoice);
        } catch (ConnectionException) {
            throw $unknown(__('Lexware Office did not answer within 40 seconds.'));
        }

        if ($response->serverError()) {
            throw $unknown(__('Lexware Office answered with an error (:status).', ['status' => $response->status()]));
        }

        if ($response->failed()) {
            throw new LexwareException(in_array($response->status(), [401, 402, 403, 429], true)
                ? self::messageFor($response->status())
                : __('Lexware Office rejected the draft (:status): :message', ['status' => $response->status(), 'message' => self::lexwareMessage($response)]));
        }

        $id = $response->json('id');

        return is_string($id) ? $id : throw $unknown(__('Lexware Office answered without the draft\'s id.'));
    }

    /**
     * A day of Lexware's as Y-m-d, e.g. 2026-05-04 for 2026-05-04T00:00:00.000+02:00.
     */
    public static function day(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->setTimezone(self::TIMEZONE)->toDateString() : null;
    }

    /**
     * A day as the midnight Lexware wants, e.g. 2026-12-01T00:00:00.000+01:00.
     */
    public static function midnight(string $day): string
    {
        return CarbonImmutable::parse($day, self::TIMEZONE)->startOfDay()->format('Y-m-d\TH:i:s.vP');
    }

    /**
     * Lexware's status in the terms of an invoice here: paid off by a credit note counts as paid, overdue as open.
     */
    private static function status(string $status): string
    {
        return match ($status) {
            'draft', 'open', 'paid', 'voided' => $status,
            'paidoff' => 'paid',
            default => 'open',
        };
    }

    /**
     * @throws LexwareException
     */
    private function key(Label $label): string
    {
        return $label->lexware_key ?? throw new LexwareException(__('Connect Lexware Office under Settings → Connections first.'));
    }

    /**
     * GET a path below the base URL and return the decoded JSON.
     *
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     *
     * @throws LexwareException
     */
    private function get(#[\SensitiveParameter] string $key, string $path, array $query = []): array
    {
        try {
            $response = $this->request($key)->timeout(15)->get($path, $query);
        } catch (ConnectionException) {
            throw new LexwareException(__('Lexware Office could not be reached within 15 seconds. Try again in a moment.'));
        }

        if ($response->failed()) {
            throw new LexwareException(self::messageFor($response->status()));
        }

        return (array) $response->json();
    }

    private function request(#[\SensitiveParameter] string $key): PendingRequest
    {
        $this->throttle();

        return Http::baseUrl(self::BASE_URL)->withToken($key)->acceptJson()->asJson();
    }

    /**
     * Lexware's own explanation of a rejected draft, field by field, e.g. "line 1, unit name: darf nicht leer sein".
     */
    private static function lexwareMessage(Response $response): string
    {
        $field = fn (string $path): string => collect(explode('.', $path))
            ->map(fn (string $part): string => preg_match('/^lineItems\[(\d+)\]$/', $part, $line) === 1
                ? __('line :number', ['number' => (int) $line[1] + 1])
                : Str::snake($part, ' '))
            ->implode(', ');
        $details = collect((array) $response->json('details'))
            ->filter(fn (mixed $detail): bool => is_array($detail))
            ->map(fn (array $detail): string => trim($field((string) ($detail['field'] ?? '')).': '.($detail['message'] ?? $detail['violation'] ?? ''), ': '))
            ->filter();
        $message = $response->json('message');

        return $details->isNotEmpty() ? $details->implode('; ') : (is_string($message) && $message !== '' ? $message : __('no reason given.'));
    }

    /**
     * What a failed status means for the user; Lexware's own messages are not meant for end users.
     */
    private static function messageFor(int $status): string
    {
        return match ($status) {
            401 => __('Lexware Office refused the API key (401): it is wrong, expired or deactivated. Create a new one at app.lexware.de/addons/public-api and connect it under Settings → Connections.'),
            402 => __('Lexware Office reports a problem with your contract (402). The Public API needs a plan that includes it.'),
            403 => __('The API key lacks a permission for this (403). Permissions are fixed when a key is created: create a new key with access to the profile, contacts, invoices, vouchers and payments.'),
            404 => __('Lexware Office does not know this invoice (404). It may have been deleted there.'),
            429, 500 => __('Lexware Office is busy or limited the requests from this app (:status). Try again in a few seconds.', ['status' => $status]),
            default => __('Lexware Office answered with an error (:status). Try again later.', ['status' => $status]),
        };
    }

    /**
     * Wait until the previous call started at least MIN_INTERVAL_MS ago, never longer, even when the clock jumps back.
     */
    private function throttle(): void
    {
        if ($this->lastRequestAt !== null) {
            $wait = min(self::MIN_INTERVAL_MS, self::MIN_INTERVAL_MS - $this->lastRequestAt->diffInMilliseconds(now()));

            if ($wait > 0) {
                Sleep::for((int) ceil($wait))->milliseconds();
            }
        }

        $this->lastRequestAt = now();
    }
}
