<?php

namespace App\Http\Controllers;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AcknowledgmentReceipt;
use App\Models\Role;
use App\Models\WorkflowMessage;
use App\Services\AcknowledgmentService;
use App\Support\OfficeNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Acknowledgment receipts between offices (panel, Dec 4): the list, one receipt's page, signing and receiving. */
class AcknowledgmentReceiptController extends Controller
{
    public function __construct(private readonly AcknowledgmentService $receipts) {}

    public function index(Request $request): View
    {
        AcknowledgmentReceipt::syncFromRecords();
        $user = $request->user();
        $all = $request->queryText('show') === 'all';
        $receipts = AcknowledgmentReceipt::with(['cycle', 'intervention'])->get()
            ->sortByDesc(fn (AcknowledgmentReceipt $r) => [$r->cycle?->schedule_date?->timestamp ?? 0, $r->id])->values();
        $mine = $receipts->filter(fn (AcknowledgmentReceipt $r) => $r->isTurnOf($user))->values();

        return view('receipts.index', ['receipts' => $all ? $receipts : $mine, 'mineCount' => $mine->count(), 'all' => $all]);
    }

    public function show(Request $request, AcknowledgmentReceipt $receipt): View
    {
        $receipt->load(['cycle', 'intervention', 'omagSigner', 'apcoSigner', 'receiver', 'steps.user:id,username', 'messages.user:id,username']);
        $request->user()->unreadNotifications()->where('data->url', route('receipts.show', $receipt))->update(['read_at' => now()]);

        return view('receipts.show', ['receipt' => $receipt, 'myTurn' => $receipt->isTurnOf($request->user())]);
    }

    /** The printable AR with the farmers' rows and each office's signature stamp. */
    public function print(AcknowledgmentReceipt $receipt): Response
    {
        $data = app(ClaimingController::class)->sheetData($receipt->cycle, $receipt->intervention);

        return Pdf::loadView('claiming.sheet', [...$data, 'receipt' => $receipt->load(['omagSigner', 'apcoSigner', 'receiver'])])
            ->setPaper('a4', 'landscape')
            ->stream("Acknowledgment-{$receipt->cycle->code}-".str($receipt->intervention->name)->slug().'.pdf');
    }

    public function sign(Request $request, AcknowledgmentReceipt $receipt): RedirectResponse
    {
        return $this->attempt(fn () => $this->receipts->sign($receipt, $request->user()));
    }

    public function receive(Request $request, AcknowledgmentReceipt $receipt): RedirectResponse
    {
        return $this->attempt(fn () => $this->receipts->receive($receipt, $request->user()));
    }

    public function message(Request $request, AcknowledgmentReceipt $receipt): RedirectResponse
    {
        $body = trim((string) (is_string($request->input('body')) ? $request->input('body') : ''));
        if ($body === '') {
            return back()->withErrors(['body' => 'Write the message first.'], 'workflow');
        }
        $user = $request->user();
        WorkflowMessage::create(['subject_type' => $receipt->getMorphClass(), 'subject_id' => $receipt->id,
            'user_id' => $user->id, 'office' => $user->office(), 'body' => mb_substr($body, 0, 2000)]);
        $offices = $receipt->isDa() ? [Role::OFFICE_OMAG, Role::OFFICE_APCO, Role::OFFICE_DA] : [Role::OFFICE_OMAG, Role::OFFICE_LGU];
        foreach (array_diff($offices, [$user->office()]) as $office) {
            OfficeNotifier::notify($office, 'messages.post', 'AR '.$receipt->label(),
                "Message from {$user->username}: ".mb_strimwidth($body, 0, 80, '…'), route('receipts.show', $receipt), $user);
        }

        return back()->with('status', 'Message sent.');
    }

    private function attempt(Closure $step): RedirectResponse
    {
        try {
            $receipt = $step();
        } catch (InterventionRuleViolation $e) {
            return back()->withErrors(['workflow' => $e->getMessage()], 'workflow');
        }

        return back()->with('status', 'AR '.$receipt->label().': '.AcknowledgmentReceipt::STAGES[$receipt->stage()].'.');
    }
}
