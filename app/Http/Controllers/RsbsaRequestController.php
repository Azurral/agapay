<?php

namespace App\Http\Controllers;

use App\Exceptions\InterventionRuleViolation;
use App\Models\Beneficiary;
use App\Models\Role;
use App\Models\RsbsaRequest;
use App\Models\WorkflowMessage;
use App\Services\RsbsaRequestWorkflow;
use App\Support\OfficeNotifier;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** RSBSA number requests between OMAG, APCO and DA: the list, one request's page, and each office's step. */
class RsbsaRequestController extends Controller
{
    public function __construct(private readonly RsbsaRequestWorkflow $workflow) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $all = $request->queryText('show') === 'all';
        $requests = RsbsaRequest::with('beneficiary.barangay:id,name')->latest()->latest('id')->get();
        $mine = $requests->filter(fn (RsbsaRequest $r) => $r->isTurnOf($user))->values();

        return view('rsbsa-requests.index', ['requests' => $all ? $requests : $mine, 'mineCount' => $mine->count(), 'all' => $all]);
    }

    public function show(Request $request, RsbsaRequest $rsbsaRequest): View
    {
        $rsbsaRequest->load(['beneficiary.barangay:id,name', 'steps.user:id,username', 'messages.user:id,username', 'creator:id,username']);
        $request->user()->unreadNotifications()->where('data->url', route('rsbsa-requests.show', $rsbsaRequest))->update(['read_at' => now()]);

        return view('rsbsa-requests.show', ['item' => $rsbsaRequest, 'myTurn' => $rsbsaRequest->isTurnOf($request->user())]);
    }

    /** From a farmer's profile: OMAG asks DA for the farmer's RSBSA number. */
    public function store(Request $request, Beneficiary $beneficiary): RedirectResponse
    {
        try {
            $asked = $this->workflow->ask($beneficiary, $request->user(), $this->text($request, 'note'));
        } catch (InterventionRuleViolation $e) {
            return back()->withErrors(['rsbsa_request' => $e->getMessage()]);
        }

        return redirect()->route('rsbsa-requests.show', $asked)->with('status', 'RSBSA number requested for '.$beneficiary->fullName().'. APCO screens it next.');
    }

    public function resend(Request $request, RsbsaRequest $rsbsaRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->resend($rsbsaRequest, $request->user(), $this->text($request, 'note')));
    }

    public function screen(Request $request, RsbsaRequest $rsbsaRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->screen($rsbsaRequest, $request->user(), $request->boolean('pass'), $this->text($request, 'note')));
    }

    public function decide(Request $request, RsbsaRequest $rsbsaRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->decide($rsbsaRequest, $request->user(), $request->boolean('assign'),
            $this->text($request, 'number'), $this->text($request, 'note')));
    }

    public function message(Request $request, RsbsaRequest $rsbsaRequest): RedirectResponse
    {
        $body = trim((string) $this->text($request, 'body'));
        if ($body === '') {
            return back()->withErrors(['body' => 'Write the message first.'], 'workflow');
        }
        $user = $request->user();
        WorkflowMessage::create(['subject_type' => $rsbsaRequest->getMorphClass(), 'subject_id' => $rsbsaRequest->id,
            'user_id' => $user->id, 'office' => $user->office(), 'body' => mb_substr($body, 0, 2000)]);
        foreach (array_diff([Role::OFFICE_OMAG, Role::OFFICE_APCO, Role::OFFICE_DA], [$user->office()]) as $office) {
            OfficeNotifier::notify($office, 'messages.post', $rsbsaRequest->label(), "Message from {$user->username}: ".mb_strimwidth($body, 0, 80, '…'),
                route('rsbsa-requests.show', $rsbsaRequest), $user);
        }

        return back()->with('status', 'Message sent.');
    }

    private function text(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }

    private function attempt(Closure $step): RedirectResponse
    {
        try {
            $request = $step();
        } catch (InterventionRuleViolation $e) {
            return back()->withErrors(['workflow' => $e->getMessage()], 'workflow');
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors(), 'workflow');
        }

        return back()->with('status', "{$request->label()}: {$request->statusLabel()}.");
    }
}
