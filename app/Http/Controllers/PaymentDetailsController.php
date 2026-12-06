<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentDetailsRequest;
use App\Models\Payee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Where a payee is paid, for the people who run the label. It is not
 * among the payee's other details: no page carries it, only these actions
 * show or change it, and the API does not offer them, so a token that
 * leaked reaches no bank account.
 */
class PaymentDetailsController extends Controller
{
    public function show(Payee $payee): JsonResponse
    {
        return response()
            ->json($payee->only(['payment_details', 'previous_payment_details']))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * What the label enters itself it has not to check with the payee.
     * Saving what the payee entered as it is checks nothing: the change
     * stays held until one of the two actions below.
     */
    public function update(PaymentDetailsRequest $request, Payee $payee): RedirectResponse
    {
        if ($request->validated('payment_details') !== $payee->payment_details) {
            $payee->update([...$request->validated(), 'previous_payment_details' => null, 'payment_details_changed_at' => null]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment details saved.')]);

        return back();
    }

    /**
     * The payee confirmed the change they made: the new details stay.
     */
    public function keep(Payee $payee): RedirectResponse
    {
        $payee->settlePaymentDetails(restore: false);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The new payment details are checked.')]);

        return back();
    }

    /**
     * The change was not the payee's: the details from before come back.
     */
    public function restore(Payee $payee): RedirectResponse
    {
        $payee->settlePaymentDetails(restore: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The previous payment details are back.')]);

        return back();
    }
}
