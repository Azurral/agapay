<?php

namespace App\Http\Controllers;

use App\Exceptions\InterventionRuleViolation;
use App\Models\AcknowledgmentReceipt;
use App\Models\DamagePhoto;
use App\Models\Role;
use App\Models\WorkflowMessage;
use App\Services\AcknowledgmentService;
use App\Support\OfficeNotifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        return $this->withSignature($request, $receipt, fn (string $signature) => $this->receipts->sign($receipt, $request->user(), $signature));
    }

    public function receive(Request $request, AcknowledgmentReceipt $receipt): RedirectResponse
    {
        return $this->withSignature($request, $receipt, fn (string $signature) => $this->receipts->receive($receipt, $request->user(), $signature));
    }

    /** A signature image on the private disk, shown to the offices that may see the receipt. */
    public function signature(AcknowledgmentReceipt $receipt, string $which): StreamedResponse
    {
        $path = $receipt->{$which.'_signature'} ?? null;
        $disk = Storage::disk(DamagePhoto::disk());
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, "signature-{$which}.png", ['Cache-Control' => 'private, no-store'], 'inline');
    }

    /**
     * The office's signature, drawn on the signing window (a PNG from the drawing pad) or attached as a picture, is
     * kept with the receipt; if the step is refused, the image is removed again.
     */
    private function withSignature(Request $request, AcknowledgmentReceipt $receipt, Closure $step): RedirectResponse
    {
        $disk = Storage::disk(DamagePhoto::disk());
        $folder = "signatures/receipt-{$receipt->id}";
        $drawn = is_string($request->input('signature_data')) ? $request->input('signature_data') : '';

        if ($request->hasFile('signature_file')) {
            $file = $request->file('signature_file');
            if (! $file->isValid() || ! in_array(strtolower($file->guessExtension() ?? ''), ['png', 'jpg', 'jpeg'], true) || $file->getSize() > 2 * 1024 * 1024) {
                return back()->withErrors(['signature' => 'Attach the signature as a PNG or JPG picture of 2 MB or less.'], 'workflow');
            }
            $path = $file->store($folder, DamagePhoto::disk());
        } elseif (preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $drawn, $m) && ($png = base64_decode($m[1], true)) !== false
            && strlen($png) <= 1024 * 1024 && @getimagesizefromstring($png) !== false) {
            $path = $folder.'/'.Str::uuid().'.png';
            $disk->put($path, $png);
        } else {
            return back()->withErrors(['signature' => 'Draw your signature on the pad, or attach a picture of it.'], 'workflow');
        }

        try {
            $signed = $step($path);
        } catch (InterventionRuleViolation $e) {
            $disk->delete($path);

            return back()->withErrors(['workflow' => $e->getMessage()], 'workflow');
        }

        return back()->with('status', 'AR '.$signed->label().': '.AcknowledgmentReceipt::STAGES[$signed->stage()].'.');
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
