<?php

namespace App\Support;

use App\Models\AcknowledgmentReceipt;
use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\RsbsaRequest;
use App\Models\User;
use App\Models\ValidationProof;

/**
 * "To do" on Home (panel, Dec 4: each account sees what waits for it): the requests and receipts whose turn is this
 * account's office, plus the approvals the Administrator gives. Each item says what to do and opens where to do it.
 */
final class TodoList
{
    public const LIMIT = 8;

    /** What the account does at each stage. */
    private const REQUEST_ACTIONS = [
        AssistanceRequest::PENDING => 'Check and send on',
        AssistanceRequest::RETURNED => 'Fix and send on again',
        AssistanceRequest::NOT_AVAILABLE => 'Ask DA instead',
        AssistanceRequest::WITH_LGU => 'Confirm if LGU has it',
        AssistanceRequest::WITH_APCO => 'Screen for DA',
        AssistanceRequest::WITH_DA => 'Approve or deny',
    ];

    private const RECEIPT_ACTIONS = [
        AcknowledgmentReceipt::FARMERS => 'Upload signed sheet',
        AcknowledgmentReceipt::OMAG => 'Sign the AR',
        AcknowledgmentReceipt::APCO => 'Sign the AR',
        AcknowledgmentReceipt::RECEIVE => 'Receive the AR',
    ];

    /** @return array{items: list<array{kind: string, title: string, detail: string, action: string, url: string}>, total: int} */
    public static function for(User $user): array
    {
        $items = [];

        // The Administrator's approvals first: a line each, however many farmers wait.
        if ($user->hasPermission('beneficiaries.approve')) {
            $walkIns = Beneficiary::where('verification_status', Beneficiary::VERIFICATION_PENDING)->count();
            if ($walkIns > 0) {
                $items[] = ['kind' => 'Approval', 'title' => "{$walkIns} walk-in ".str('registration')->plural($walkIns), 'detail' => 'Compare the ID photos with the farmer',
                    'action' => 'Approve or reject', 'url' => route('beneficiaries.approvals')];
            }
            $proofs = ValidationProof::where('status', ValidationProof::PENDING)->count();
            if ($proofs > 0) {
                $items[] = ['kind' => 'Approval', 'title' => "{$proofs} status ".str('change')->plural($proofs).' with proof', 'detail' => 'OFW, Bedridden, Deceased and the like',
                    'action' => 'Check the proof', 'url' => route('beneficiaries.approvals')];
            }
        }

        $requests = AssistanceRequest::with(['beneficiary', 'intervention:id,source,name'])
            ->whereIn('status', AssistanceRequest::OPEN)->oldest()->oldest('id')->get()
            ->filter(fn (AssistanceRequest $r) => $r->isTurnOf($user));
        foreach ($requests as $request) {
            $items[] = ['kind' => 'Request', 'title' => $request->auditRecordLabel(), 'detail' => $request->statusLabel().' · filed '.$request->created_at->format('M j'),
                'action' => self::REQUEST_ACTIONS[$request->status], 'url' => route('assistance-requests.show', $request)];
        }

        // RSBSA number requests at this account's office.
        if ($user->hasPermission('rsbsa_requests.view')) {
            $actions = [RsbsaRequest::RETURNED => 'Fix and send again', RsbsaRequest::WITH_APCO => 'Screen for DA', RsbsaRequest::WITH_DA => 'Assign the RSBSA No.'];
            foreach (RsbsaRequest::with('beneficiary')->whereIn('status', RsbsaRequest::OPEN)->oldest('id')->get()->filter(fn (RsbsaRequest $r) => $r->isTurnOf($user)) as $rsbsa) {
                $items[] = ['kind' => 'RSBSA No.', 'title' => $rsbsa->label(), 'detail' => $rsbsa->statusLabel().' · asked '.$rsbsa->created_at->format('M j'),
                    'action' => $actions[$rsbsa->status], 'url' => route('rsbsa-requests.show', $rsbsa)];
            }
        }

        if ($user->hasPermission('ar.view')) {
            AcknowledgmentReceipt::syncFromRecords();
            $receipts = AcknowledgmentReceipt::with(['cycle', 'intervention'])->whereNull('received_at')->get()
                ->filter(fn (AcknowledgmentReceipt $r) => $r->isTurnOf($user) && ($r->stage() !== AcknowledgmentReceipt::FARMERS || $r->cycle?->claimingEnded()));
            foreach ($receipts as $receipt) {
                $items[] = ['kind' => 'AR', 'title' => 'AR '.$receipt->label(), 'detail' => AcknowledgmentReceipt::STAGES[$receipt->stage()],
                    'action' => self::RECEIPT_ACTIONS[$receipt->stage()], 'url' => route('receipts.show', $receipt)];
            }
        }

        return ['items' => array_slice($items, 0, self::LIMIT), 'total' => count($items)];
    }
}
