<?php

namespace App\Services;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AcknowledgmentReceipt;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Support\OfficeNotifier;
use Illuminate\Support\Facades\DB;

/**
 * The acknowledgment receipt's way between offices (panel, Dec 4): once the farmers' signed sheet is uploaded, OMAG
 * signs, APCO signs (DA programs), and DA or LGU receives it. Each signature is the drawn or attached signature, the account, its name and the time,
 * written on the receipt, its timeline and the audit trail; the next office is notified.
 */
final class AcknowledgmentService
{
    /** The farmers' signed sheet was uploaded: OMAG is told to sign. */
    public function farmersSigned(AcknowledgmentReceipt $receipt, User $actor): void
    {
        if ($receipt->steps()->where('action', 'farmers_signed')->exists()) {
            return;   // a second scan of the same receipt
        }
        WorkflowStep::record($receipt, $actor, 'farmers_signed', 'Farmers\' signed sheet uploaded');
        $this->tell($receipt->fresh(['intervention', 'cycle']), $actor, 'The farmers signed the AR');
    }

    /** OMAG signs; then APCO signs a DA program's receipt. */
    public function sign(AcknowledgmentReceipt $receipt, User $actor, string $signature): AcknowledgmentReceipt
    {
        return $this->step($receipt, $actor, function (AcknowledgmentReceipt $receipt) use ($actor, $signature) {
            if ($receipt->stage() === AcknowledgmentReceipt::OMAG) {
                $receipt->forceFill(['omag_signed_by' => $actor->id, 'omag_signed_at' => now(), 'omag_signature' => $signature]);

                return ['omag_signed', "Signed by OMAG ({$actor->displayName()})"];
            }
            $receipt->forceFill(['apco_signed_by' => $actor->id, 'apco_signed_at' => now(), 'apco_signature' => $signature]);

            return ['apco_signed', "Signed by APCO ({$actor->displayName()})"];
        }, [AcknowledgmentReceipt::OMAG, AcknowledgmentReceipt::APCO]);
    }

    /** DA (DA programs) or LGU (LGU programs) receives the signed receipt: its way ends. */
    public function receive(AcknowledgmentReceipt $receipt, User $actor, string $signature): AcknowledgmentReceipt
    {
        return $this->step($receipt, $actor, function (AcknowledgmentReceipt $receipt) use ($actor, $signature) {
            $receipt->forceFill(['received_by' => $actor->id, 'received_at' => now(), 'receiver_signature' => $signature]);
            $office = $receipt->isDa() ? 'DA' : 'LGU';

            return ['received', "Received by {$office} ({$actor->displayName()})"];
        }, [AcknowledgmentReceipt::RECEIVE]);
    }

    /**
     * @param  callable(AcknowledgmentReceipt): array{0: string, 1: string}  $change  action, label
     * @param  list<string>  $stages  the stages this step belongs to
     */
    private function step(AcknowledgmentReceipt $receipt, User $actor, callable $change, array $stages): AcknowledgmentReceipt
    {
        return DB::transaction(function () use ($receipt, $actor, $change, $stages) {
            $receipt = AcknowledgmentReceipt::with(['intervention', 'cycle'])->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            $stage = $receipt->stage();
            if (! in_array($stage, $stages, true) || ! $receipt->isTurnOf($actor)) {
                $why = $stage === AcknowledgmentReceipt::DONE ? 'This receipt was already received.'
                    : AcknowledgmentReceipt::STAGES[$stage].' ('.(Role::OFFICES[$receipt->turn()[0] ?? ''] ?? 'another office').').';
                throw new InterventionRuleViolation($why);
            }

            [$action, $label] = $change($receipt);
            $receipt->save();
            WorkflowStep::record($receipt, $actor, $action, $label);
            AuditLogger::record('Acknowledgment Receipt: '.$label, null, $receipt->label(), [], ['stage' => $receipt->stage()], $actor);
            $this->tell($receipt, $actor, $label);

            return $receipt;
        });
    }

    private function tell(AcknowledgmentReceipt $receipt, User $actor, string $what): void
    {
        if ($turn = $receipt->turn()) {
            OfficeNotifier::notify($turn[0], $turn[1], 'AR '.$receipt->label(), "{$what}. It is your turn.", route('receipts.show', $receipt), $actor);
        }
    }
}
