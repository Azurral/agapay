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
 * A request's way between offices (panel, Dec 4; group, Nov 30: LGU first, then DA):
 *
 *   filed → OMAG checks → LGU has it (approved) or not (back to OMAG, which asks DA) → DA approves or denies
 *
 * A program only DA has goes from OMAG straight to DA. APCO is not on a request's way; it signs the AR.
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
     * OMAG checked the request and names the program (group, Dec 3: the farmers type what they need): an LGU program
     * sends it to LGU, a DA program to DA. When LGU did not have it, OMAG asks DA for the same program (or names
     * another DA program).
     */
    public function forward(AssistanceRequest $request, User $actor, ?int $programId = null, ?string $note = null): AssistanceRequest
    {
        return $this->step($request, $actor, function (AssistanceRequest $request) use ($programId, $note) {
            $lguLacked = $request->status === AssistanceRequest::NOT_AVAILABLE;
            if ($lguLacked) {
                $da = Intervention::active()->where('source', Intervention::SOURCE_DA);
                $program = $programId ? $da->find($programId) : $da->whereRaw('LOWER(name) = ?', [mb_strtolower($request->itemName())])->first();
                if ($program === null) {
                    throw ValidationException::withMessages(['intervention_id' => 'DA has no program by that name: choose the DA program to ask for, or decline.']);
                }
            } else {
                $program = $programId ? Intervention::active()->find($programId) : $request->intervention;
                if ($program === null) {
                    throw ValidationException::withMessages(['intervention_id' => "Choose the program for \"{$request->itemName()}\" before sending it on."]);
                }
            }
            $request->intervention_id = $program->id;
            $request->setRelation('intervention', $program);
            $toDa = $lguLacked || $program->source === Intervention::SOURCE_DA;
            $request->status = $toDa ? AssistanceRequest::WITH_DA : AssistanceRequest::WITH_LGU;

            return [match (true) {
                $lguLacked => 'LGU does not have it: OMAG asked DA',
                $toDa => 'Checked by OMAG and sent to DA (only DA has it)',
                default => 'Checked by OMAG and sent to LGU',
            }, 'forwarded', $note];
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
