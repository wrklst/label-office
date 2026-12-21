<?php

namespace App\Http\Controllers;

use App\Http\Requests\MyDetailsRequest;
use App\Models\Label;
use App\Models\ReleaseIntake;
use App\Support\PayeeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a payee checks what each of their labels has on file about them
 * and where it pays them. Nothing here goes by the label the user works
 * in: a payee is reached only through the user's own memberships.
 */
class MyDetailsController extends Controller
{
    public function index(Request $request): Response
    {
        $access = new PayeeAccess($request->user());

        return Inertia::render('my-details/index', [
            'groups' => $access->labels()->map(function (Label $label) use ($access): ?array {
                $payee = $access->payee($label->id);

                return $payee === null ? null : [
                    'label' => $label->only(['id', 'name']),
                    'details' => $payee->only(['name', 'legal_name', 'address', 'country', 'vat_id', 'payment_details']),
                    'confirmed_on' => $payee->details_confirmed_at?->toDateString(),
                ];
            })->filter()->values(),
        ]);
    }

    public function update(MyDetailsRequest $request, int $label): RedirectResponse
    {
        $payee = (new PayeeAccess($request->user()))->payee($label) ?? abort(404);

        $payee->confirmDetails($request->validated());

        // An intake that asks for the payee's details has them now, when they are complete.
        ReleaseIntake::query()->withoutGlobalScope('label')->where('payee_id', $payee->id)->where('status', ReleaseIntake::OPEN)->get()
            ->each(function (ReleaseIntake $intake): void {
                $wasWaiting = ! $intake->isAllDelivered();
                $intake->noteDetails();
                $intake->tellLabelIfAllDelivered($wasWaiting);
            });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Details confirmed.')]);

        return back();
    }
}
