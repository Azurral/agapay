<?php

namespace App\Services;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\Intervention;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Support\OfficeNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A request's way between offices (panel, Dec 4; Canva "OMAG > LGU" and "OMAG > DA" workflows):
 *
 *   LGU program: filed → OMAG checks → LGU has it (approved) or not (back to OMAG, which asks DA)
 *   DA program:  filed → OMAG checks → APCO screens (or returns it to OMAG) → DA approves or denies
 *
 * Each step is taken by the office whose turn it is, written to the request's timeline and the audit trail, and the
 * next office is notified. An approval puts the farmer on the program in the current cycle (AssistanceRequestService).
 */
final class RequestWorkflow
{
    public function __construct(private readonly AssistanceRequestService $requests) {}

    /** Written when the request is filed: the first step of its timeline, and OMAG is told. */
    public function filed(AssistanceRequest $request, User $actor): void
    {
        WorkflowStep::record($request, $actor, 'filed', "Filed by {$actor->username}");
        $this->tell($request, $actor, 'A new request to check');
    }

    /**
     * OMAG checked the request: an LGU program goes to LGU; a DA program, or one LGU did not have, goes to APCO. When
     * LGU lacked it, OMAG names the DA program to ask for instead.
     */
    public function forward(AssistanceRequest $request, User $actor, ?int $daProgramId = null, ?string $note = null): AssistanceRequest
    {
        return $this->step($request, $actor, function (AssistanceRequest $request) use ($daProgramId, $note) {
            $toDa = $request->status === AssistanceRequest::NOT_AVAILABLE || $request->intervention->source === Intervention::SOURCE_DA;
            if ($request->status === AssistanceRequest::NOT_AVAILABLE) {
                $program = $daProgramId ? Intervention::where('source', Intervention::SOURCE_DA)->find($daProgramId) : null;
                if ($program === null) {
                    throw ValidationException::withMessages(['intervention_id' => 'LGU does not have it: choose the DA program to ask for.']);
                }
                $request->intervention_id = $program->id;
            }
            $request->status = $toDa ? AssistanceRequest::WITH_APCO : AssistanceRequest::WITH_LGU;

            return [$toDa ? 'Checked by OMAG and sent to APCO' : 'Checked by OMAG and sent to LGU', 'forwarded', $note];
        });
    }

    /** OMAG turns down a request that should not go on (e.g. not a farmer of Bontoc), with the reason. */
    public function decline(AssistanceRequest $request, User $actor, string $note): AssistanceRequest
    {
        $note = $this->reason($note, 'Say why OMAG declines the request.');

        return $this->step($request, $actor, function (AssistanceRequest $request) use ($actor, $note) {
            $this->close($request, AssistanceRequest::DENIED, $note, $actor);

            return ['Declined by OMAG', 'declined', $note];
        });
    }

    /** LGU says whether it has the program: yes approves the request; no sends it back to OMAG to ask DA. */
    public function confirmLgu(AssistanceRequest $request, User $actor, bool $available, ?string $note = null): AssistanceRequest
    {
        if (! $available) {
            $note = $this->reason((string) $note, 'Say why LGU cannot give it (e.g. no stock).');
        }

        return $this->step($request, $actor, function (AssistanceRequest $request) use ($actor, $available, $note) {
            if ($available) {
                $this->approve($request, $actor, $note);

                return ['LGU has it: approved', 'available', $note];
            }
            $request->status = AssistanceRequest::NOT_AVAILABLE;

            return ['LGU does not have it: back to OMAG to ask DA', 'not_available', $note];
        });
    }

    /** APCO screens the request: sends it on to DA (the quantity may be corrected) or returns it to OMAG with a note. */
    public function screen(AssistanceRequest $request, User $actor, bool $pass, ?string $note = null, ?float $quantity = null): AssistanceRequest
    {
        if (! $pass) {
            $note = $this->reason((string) $note, 'Say what OMAG must fix before APCO sends it to DA.');
        }

        return $this->step($request, $actor, function (AssistanceRequest $request) use ($pass, $note, $quantity) {
            if (! $pass) {
                $request->status = AssistanceRequest::RETURNED;

                return ['Returned to OMAG by APCO', 'returned', $note];
            }
            if ($quantity !== null) {
                $request->quantity = $quantity;
            }
            $request->status = AssistanceRequest::WITH_DA;

            return ['Screened by APCO and sent to DA', 'passed', $note];
        });
    }

    /** DA approves (the farmer gets the program in the current cycle) or denies, with the reason. */
    public function decide(AssistanceRequest $request, User $actor, bool $approve, ?string $note = null): AssistanceRequest
    {
        if (! $approve) {
            $note = $this->reason((string) $note, 'Say why DA denies the request.');
        }

        return $this->step($request, $actor, function (AssistanceRequest $request) use ($actor, $approve, $note) {
            if ($approve) {
                $this->approve($request, $actor, $note);

                return ['Approved by DA', 'approved', $note];
            }
            $this->close($request, AssistanceRequest::DENIED, $note, $actor);

            return ['Denied by DA', 'denied', $note];
        });
    }

    /**
     * Locks the request, checks that it is this office's turn, applies the change, writes the step and the audit, and
     * tells the next office.
     *
     * @param  callable(AssistanceRequest): array{0: string, 1: string, 2: ?string}  $change  label, action, note
     */
    private function step(AssistanceRequest $request, User $actor, callable $change): AssistanceRequest
    {
        return DB::transaction(function () use ($request, $actor, $change) {
            $request = AssistanceRequest::with(['intervention', 'beneficiary', 'steps'])->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $request->isPending()) {
                throw new InterventionRuleViolation('This request was already decided.');
            }
            if (! $request->isTurnOf($actor)) {
                $office = Role::OFFICES[$request->currentOffice()] ?? 'another office';
                throw new InterventionRuleViolation("This request is waiting for {$office}, not your office.");
            }

            $before = $request->status;
            [$label, $action, $note] = $change($request);
            $request->saveQuietly();   // the step has its own audit entry
            WorkflowStep::record($request, $actor, $action, $label, $note);
            AuditLogger::record('Request: '.$label, $request, null, ['status' => $before], ['status' => $request->status, 'note' => $note], $actor);
            $this->tell($request->fresh(['intervention', 'beneficiary']), $actor, $label);

            return $request->fresh();
        });
    }

    private function approve(AssistanceRequest $request, User $actor, ?string $note): void
    {
        $request->saveQuietly();   // a program changed by OMAG is the one approved
        $approved = $this->requests->approve($request, $actor);
        $request->setRawAttributes($approved->getAttributes(), true);
        $request->decision_note = $note;
    }

    private function close(AssistanceRequest $request, string $status, string $note, User $actor): void
    {
        $request->forceFill(['status' => $status, 'decision_note' => $note, 'decided_by' => $actor->id, 'decided_at' => now()]);
    }

    private function reason(string $note, string $message): string
    {
        return Beneficiary::squish($note) ?? throw ValidationException::withMessages(['note' => $message]);
    }

    /** Notifies the office whose turn it is now; once decided, OMAG (who releases it) and the barangay are told. */
    private function tell(AssistanceRequest $request, User $actor, string $what): void
    {
        $title = $request->auditRecordLabel();
        $url = route('assistance-requests.show', $request);
        if ($turn = AssistanceRequest::TURNS[$request->status] ?? null) {
            OfficeNotifier::notify($turn[0], $turn[1], $title, "{$what}. It is your turn.", $url, $actor);

            return;
        }
        OfficeNotifier::notify(Role::OFFICE_OMAG, 'requests.forward', $title, "{$what}.", $url, $actor);
        OfficeNotifier::notify(Role::OFFICE_BARANGAY, 'requests.create', $title, "{$what}.", $url, $actor, (int) $request->beneficiary?->barangay_id);
    }
}
