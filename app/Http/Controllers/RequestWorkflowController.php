<?php

namespace App\Http\Controllers;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AssistanceRequest;
use App\Models\Intervention;
use App\Models\Role;
use App\Models\WorkflowMessage;
use App\Services\RequestWorkflow;
use App\Support\OfficeNotifier;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Requests between offices (panel, Dec 4): the list of requests with the office each waits for, one request's page
 * with its stepper, timeline and messages, and the step the current office takes there.
 */
class RequestWorkflowController extends Controller
{
    public function __construct(private readonly RequestWorkflow $workflow) {}

    /** "Waiting for my office" first (the default), or every request. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $all = $request->queryText('show') === 'all';
        $requests = AssistanceRequest::with(['beneficiary.barangay:id,name', 'intervention:id,source,name', 'disaster:id,name', 'record:id,claim_status'])
            ->latest()->latest('id')->get();
        $mine = $requests->filter(fn (AssistanceRequest $r) => $r->isTurnOf($user))->values();

        return view('assistance-requests.index', [
            'requests' => $all ? $requests : $mine,
            'mineCount' => $mine->count(),
            'all' => $all,
        ]);
    }

    public function show(Request $request, AssistanceRequest $assistanceRequest): View
    {
        $assistanceRequest->load(['beneficiary.barangay:id,name', 'intervention', 'disaster', 'crop', 'photos', 'record', 'steps.user:id,username', 'messages.user:id,username']);
        // Opening the request clears its notifications for this account.
        $request->user()->unreadNotifications()->where('data->url', route('assistance-requests.show', $assistanceRequest))->update(['read_at' => now()]);

        return view('assistance-requests.show', [
            'item' => $assistanceRequest,
            'myTurn' => $assistanceRequest->isTurnOf($request->user()),
            'daPrograms' => Intervention::active()->where('source', Intervention::SOURCE_DA)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function forward(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->forward($assistanceRequest, $request->user(),
            $request->integer('intervention_id') ?: null, $this->text($request, 'note')));
    }

    public function decline(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->decline($assistanceRequest, $request->user(), (string) $this->text($request, 'note')));
    }

    public function confirmLgu(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->confirmLgu($assistanceRequest, $request->user(), $request->boolean('available'), $this->text($request, 'note')));
    }

    public function screen(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        $quantity = $request->filled('quantity') ? $request->input('quantity') : null;
        if ($quantity !== null && (! is_numeric($quantity) || $quantity < 0 || $quantity > 99999)) {
            return back()->withErrors(['quantity' => 'Enter the quantity as a number, e.g. 2.'], 'workflow');
        }

        return $this->attempt(fn () => $this->workflow->screen($assistanceRequest, $request->user(), $request->boolean('pass'),
            $this->text($request, 'note'), $quantity !== null ? (float) $quantity : null));
    }

    public function decide(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        return $this->attempt(fn () => $this->workflow->decide($assistanceRequest, $request->user(), $request->boolean('approve'), $this->text($request, 'note')));
    }

    /** A message on the request, for every office along its way. */
    public function message(Request $request, AssistanceRequest $assistanceRequest): RedirectResponse
    {
        $body = trim((string) $this->text($request, 'body'));
        if ($body === '') {
            return back()->withErrors(['body' => 'Write the message first.'], 'workflow');
        }
        $user = $request->user();
        WorkflowMessage::create(['subject_type' => $assistanceRequest->getMorphClass(), 'subject_id' => $assistanceRequest->id,
            'user_id' => $user->id, 'office' => $user->office(), 'body' => mb_substr($body, 0, 2000)]);

        $offices = $assistanceRequest->isDaPath() ? [Role::OFFICE_OMAG, Role::OFFICE_APCO, Role::OFFICE_DA] : [Role::OFFICE_OMAG, Role::OFFICE_LGU];
        foreach (array_diff($offices, [$user->office()]) as $office) {
            OfficeNotifier::notify($office, 'messages.post', $assistanceRequest->auditRecordLabel(),
                "Message from {$user->username}: ".mb_strimwidth($body, 0, 80, '…'), route('assistance-requests.show', $assistanceRequest), $user);
        }

        return back()->with('status', 'Message sent.');
    }

    private function text(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }

    /** Runs a step; a rule break or missing reason returns to the page in the "workflow" error bag. */
    private function attempt(Closure $step): RedirectResponse
    {
        try {
            $request = $step();
        } catch (InterventionRuleViolation $e) {
            return back()->withErrors(['workflow' => $e->getMessage()], 'workflow');
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors(), 'workflow');
        }

        return back()->with('status', "{$request->auditRecordLabel()}: ".$request->statusLabel().'.');
    }
}
