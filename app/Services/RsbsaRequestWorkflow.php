<?php

namespace App\Services;

use App\Exceptions\InterventionRuleViolation;
use App\Models\Beneficiary;
use App\Models\Role;
use App\Models\RsbsaRequest;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Support\OfficeNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A farmer's RSBSA number, asked of DA (Canva "Users"): OMAG asks for a farmer without one, APCO screens it (or returns
 * it to OMAG with what to fix), DA assigns the number, which is written on the farmer's profile, or denies it. Each step
 * is the turn of one office, kept on the request's timeline and the audit trail, and the next office is told.
 */
final class RsbsaRequestWorkflow
{
    public function ask(Beneficiary $farmer, User $actor, ?string $note = null): RsbsaRequest
    {
        if ($farmer->rsbsa_number) {
            throw new InterventionRuleViolation("{$farmer->fullName()} already has RSBSA No. {$farmer->rsbsa_number}.");
        }
        if (RsbsaRequest::where('beneficiary_id', $farmer->id)->whereIn('status', RsbsaRequest::OPEN)->exists()) {
            throw new InterventionRuleViolation("An RSBSA number request for {$farmer->fullName()} is already on its way.");
        }

        return DB::transaction(function () use ($farmer, $actor, $note) {
            $request = RsbsaRequest::create(['beneficiary_id' => $farmer->id, 'status' => RsbsaRequest::WITH_APCO, 'note' => $note, 'created_by' => $actor->id]);
            WorkflowStep::record($request, $actor, 'asked', 'Asked by OMAG', $note);
            AuditLogger::record('RSBSA No. request: asked', $request, $request->label(), [], ['status' => $request->status], $actor);
            $this->tell($request, $actor, 'OMAG asks for an RSBSA number');

            return $request;
        });
    }

    /** OMAG sends a returned request again (after fixing what APCO asked). */
    public function resend(RsbsaRequest $request, User $actor, ?string $note = null): RsbsaRequest
    {
        return $this->step($request, $actor, fn (RsbsaRequest $r) => [$r->status = RsbsaRequest::WITH_APCO, 'resent', 'Sent again by OMAG', $note]);
    }

    public function screen(RsbsaRequest $request, User $actor, bool $pass, ?string $note = null): RsbsaRequest
    {
        if (! $pass && Beneficiary::squish((string) $note) === null) {
            throw ValidationException::withMessages(['note' => 'Say what OMAG must fix.']);
        }

        return $this->step($request, $actor, fn (RsbsaRequest $r) => $pass
            ? [$r->status = RsbsaRequest::WITH_DA, 'passed', 'Screened by APCO and sent to DA', $note]
            : [$r->status = RsbsaRequest::RETURNED, 'returned', 'Returned to OMAG by APCO', $note]);
    }

    /** DA assigns the number (unique, written on the profile) or denies the request with the reason. */
    public function decide(RsbsaRequest $request, User $actor, bool $assign, ?string $number = null, ?string $note = null): RsbsaRequest
    {
        $number = Beneficiary::squish((string) $number);
        if ($assign && $number === null) {
            throw ValidationException::withMessages(['number' => 'Enter the RSBSA number DA assigned.']);
        }
        if ($assign && Beneficiary::withTrashed()->whereRaw('LOWER(TRIM(rsbsa_number)) = ?', [mb_strtolower($number)])->exists()) {
            throw ValidationException::withMessages(['number' => "RSBSA number {$number} is already on another farmer's profile."]);
        }
        if (! $assign && Beneficiary::squish((string) $note) === null) {
            throw ValidationException::withMessages(['note' => 'Say why DA denies the request.']);
        }

        return $this->step($request, $actor, function (RsbsaRequest $r) use ($assign, $number, $note) {
            if (! $assign) {
                $r->status = RsbsaRequest::DENIED;

                return [null, 'denied', 'Denied by DA', $note];
            }
            $r->forceFill(['status' => RsbsaRequest::ASSIGNED, 'assigned_number' => $number]);
            $r->beneficiary->update(['rsbsa_number' => $number, 'rsbsa_status' => Beneficiary::RSBSA_REGISTERED]);   // audited as a profile update

            return [null, 'assigned', "RSBSA No. {$number} assigned by DA", $note];
        });
    }

    /** @param  callable(RsbsaRequest): array{0: mixed, 1: string, 2: string, 3: ?string}  $change */
    private function step(RsbsaRequest $request, User $actor, callable $change): RsbsaRequest
    {
        return DB::transaction(function () use ($request, $actor, $change) {
            $request = RsbsaRequest::with('beneficiary')->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $request->isOpen()) {
                throw new InterventionRuleViolation('This request was already decided.');
            }
            if (! $request->isTurnOf($actor)) {
                throw new InterventionRuleViolation('This request is waiting for '.(Role::OFFICES[$request->currentOffice()] ?? 'another office').', not your office.');
            }
            $before = $request->status;
            [, $action, $label, $note] = $change($request);
            $request->save();
            WorkflowStep::record($request, $actor, $action, $label, $note);
            AuditLogger::record('RSBSA No. request: '.$label, $request, $request->label(), ['status' => $before], ['status' => $request->status], $actor);
            $this->tell($request, $actor, $label);

            return $request;
        });
    }

    private function tell(RsbsaRequest $request, User $actor, string $what): void
    {
        $url = route('rsbsa-requests.show', $request);
        if ($turn = RsbsaRequest::TURNS[$request->status] ?? null) {
            OfficeNotifier::notify($turn[0], $turn[1], $request->label(), "{$what}. It is your turn.", $url, $actor);
        } else {
            OfficeNotifier::notify(Role::OFFICE_OMAG, 'rsbsa.register', $request->label(), "{$what}.", $url, $actor);
        }
    }
}
