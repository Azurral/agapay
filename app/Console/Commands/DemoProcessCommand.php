<?php

namespace App\Console\Commands;

use App\Models\AcknowledgmentReceipt;
use App\Models\AssistanceRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\DamagePhoto;
use App\Models\DistributionCycle;
use App\Models\FarmerNeed;
use App\Models\Intervention;
use App\Models\SignedSheet;
use App\Models\User;
use App\Services\AcknowledgmentService;
use App\Services\RequestWorkflow;
use App\Services\RsbsaRequestWorkflow;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Demo copies only (panel, Dec 4): moves some sample requests and receipts along their way between offices with the
 * real steps, so every office's account opens to something waiting for it (a request at LGU, at APCO, at DA; an AR
 * for OMAG, APCO and DA to sign or receive). Runs once.
 */
class DemoProcessCommand extends Command
{
    protected $signature = 'agapay:demo-process {--force : Required: confirms this is a demo copy with sample records}';

    protected $description = 'Demo copy: put sample requests and receipts at every step of the process between offices';

    public function handle(RequestWorkflow $requests, AcknowledgmentService $receipts): int
    {
        if (! $this->option('force')) {
            $this->error('This changes sample requests. Run it only on a demo copy, with --force.');

            return self::FAILURE;
        }
        if (AssistanceRequest::where('status', '!=', AssistanceRequest::PENDING)->whereIn('status', AssistanceRequest::OPEN)->exists()) {
            $this->info('The demo process is already set up; nothing was changed.');

            return self::SUCCESS;
        }
        $user = fn (string $username) => User::where('username', $username)->first();
        [$omag, $apco, $da, $lgu] = [$user('Agritech_02'), $user('APCO_01'), $user('DA_01'), $user('LGU_01')];
        if (! $omag || ! $apco || ! $da || ! $lgu) {
            $this->error('The demo accounts of the offices are missing (run the user seeder).');

            return self::FAILURE;
        }

        $open = AssistanceRequest::with('intervention')->where('status', AssistanceRequest::PENDING)->oldest('id')->get();
        $lguRequests = $open->filter(fn ($r) => $r->intervention?->source === Intervention::SOURCE_LGU)->values();
        $daRequests = $open->filter(fn ($r) => $r->intervention?->source === Intervention::SOURCE_DA)->values();
        $this->attempt(fn () => $requests->forward($lguRequests[0], $omag, null, 'Farmer is in the masterlist.'));      // now with LGU
        $this->attempt(fn () => $requests->forward($daRequests[0], $omag, null, 'Damage photos attached.'));          // only DA has it: with DA
        if (isset($lguRequests[1])) {
            $this->attempt(function () use ($requests, $lguRequests, $omag, $lgu) {
                $requests->forward($lguRequests[1], $omag);
                $requests->confirmLgu($lguRequests[1], $lgu, false, 'No stock left this quarter.');                    // back at OMAG to ask DA
            });
        }

        // Receipts of the ongoing cycle: one waiting for OMAG to sign, one for APCO, and one for DA to receive.
        $cycle = DistributionCycle::current();
        $programs = $cycle ? Intervention::whereIn('id', $cycle->records()->pluck('intervention_id'))->get() : collect();
        foreach ($programs->take(3)->values() as $i => $program) {
            $this->attempt(function () use ($cycle, $program, $omag, $apco, $receipts, $i) {
                $receipt = AcknowledgmentReceipt::for($cycle->id, $program->id);
                $path = "signed-sheets/{$cycle->id}/demo-signed-{$program->id}.pdf";
                Storage::disk(DamagePhoto::disk())->put($path, "%PDF-1.4\n% AGAPAY demo: the farmers' signed sheet would be scanned here.\n");
                SignedSheet::create(['distribution_cycle_id' => $cycle->id, 'intervention_id' => $program->id, 'path' => $path,
                    'original_name' => 'signed-sheet-sample.pdf', 'uploaded_by' => $omag->id]);
                $receipts->farmersSigned($receipt, $omag);
                if ($i >= 1) {
                    $receipts->sign($receipt, $omag, $this->sampleSignature($receipt->id, $omag->username));
                }
                if ($i >= 2 && $receipt->fresh()->isDa()) {
                    $receipts->sign($receipt, $apco, $this->sampleSignature($receipt->id, $apco->username));
                }
            });
        }

        // An RSBSA number request waiting for APCO, and a farmer needs survey to plan with.
        $encoder = $user('Encoder_03');
        $noNumber = Beneficiary::whereNull('rsbsa_number')->where('verification_status', Beneficiary::VERIFICATION_VERIFIED)->first();
        if ($encoder && $noNumber) {
            $this->attempt(fn () => app(RsbsaRequestWorkflow::class)->ask($noNumber, $encoder, 'Walk-in farmer; enrollment form printed from the profile.'));
        }
        $survey = [['Certified Rice Seeds', 'da', 'Samoki', 20], ['Certified Rice Seeds', 'da', 'Poblacion', 15], ['Emergency Seedlings', 'lgu', 'Bontoc Ili', 30],
            ['Complete Fertilizer', 'da', 'Samoki', 10], [null, null, 'Poblacion', null]];
        foreach ($survey as [$program, $source, $barangay, $quantity]) {
            $intervention = $program ? Intervention::where(['source' => $source, 'name' => $program])->first() : null;
            FarmerNeed::create(['year' => (int) now()->year + 1, 'barangay_id' => Barangay::where('name', $barangay)->value('id'), 'need' => $intervention?->name ?? 'Hand tractor',
                'intervention_id' => $intervention?->id, 'quantity' => $quantity, 'source' => $program ? 'survey' : 'barangay_meeting',
                'surveyed_on' => today(), 'recorded_by' => $encoder?->id]);
        }

        $this->info('Demo process ready: requests are waiting at LGU, APCO and DA; receipts at OMAG, APCO and DA or LGU.');

        return self::SUCCESS;
    }

    /** A sample signature (a scribble with the account's name) for the receipts this command signs. */
    private function sampleSignature(int $receiptId, string $name): string
    {
        $image = imagecreatetruecolor(300, 90);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $ink = imagecolorallocate($image, 11, 31, 92);
        imagesetthickness($image, 3);
        imagearc($image, 70, 50, 110, 60, 160, 340, $ink);
        imageline($image, 110, 55, 280, 35, $ink);
        imagestring($image, 3, 120, 60, $name, $ink);
        ob_start();
        imagepng($image);
        $path = "signatures/receipt-{$receiptId}/demo-".Str::random(8).'.png';
        Storage::disk(DamagePhoto::disk())->put($path, (string) ob_get_clean());

        return $path;
    }

    /** A step the sample data cannot take (e.g. a program rule) is skipped: the demo still starts. */
    private function attempt(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            $this->warn('Skipped a demo step: '.$e->getMessage());
        }
    }
}
