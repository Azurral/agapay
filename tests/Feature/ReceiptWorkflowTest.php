<?php

use App\Models\AcknowledgmentReceipt;
use App\Models\AuditLog;
use App\Models\DistributionCycle;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// The acknowledgment receipt's way between offices (panel, Dec 4; Canva demo process).

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
    $this->cycle = DistributionCycle::where('code', '2026-Q3')->sole();
    $this->upload = fn (string $source, string $program) => ($this->as)('Agritech_02')->post(route('claiming.signed', $this->cycle), [
        'intervention_id' => program($source, $program)->id, 'file' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf'),
    ])->assertSessionHasNoErrors();
});

it('takes a DA program AR from the farmers through OMAG and APCO to DA', function () {
    $receipt = AcknowledgmentReceipt::for($this->cycle->id, program('da', 'Certified Rice Seeds')->id);
    expect($receipt->stage())->toBe('farmers');

    ($this->upload)('da', 'Certified Rice Seeds');
    expect($receipt->fresh()->stage())->toBe('omag')
        ->and(User::where('username', 'Admin_01')->sole()->unreadNotifications->pluck('data.body'))->toContain('The farmers signed the AR. It is your turn.');

    ($this->as)('APCO_01')->post(route('receipts.sign', $receipt))->assertSessionHasErrorsIn('workflow', ['workflow' => 'Waiting for OMAG to sign (Office of the Municipal Agriculturist (OMAG)).']);
    ($this->as)('Agritech_02')->post(route('receipts.sign', $receipt))->assertSessionHasNoErrors();
    ($this->as)('APCO_01')->post(route('receipts.sign', $receipt))->assertSessionHasNoErrors();
    ($this->as)('LGU_01')->post(route('receipts.receive', $receipt))->assertSessionHasErrorsIn('workflow');
    ($this->as)('DA_01')->post(route('receipts.receive', $receipt))->assertSessionHasNoErrors();

    $receipt = $receipt->fresh();
    expect($receipt->stage())->toBe('done')
        ->and($receipt->omagSigner->username)->toBe('Agritech_02')
        ->and($receipt->apcoSigner->username)->toBe('APCO_01')
        ->and($receipt->receiver->username)->toBe('DA_01')
        ->and($receipt->steps()->pluck('action')->all())->toBe(['farmers_signed', 'omag_signed', 'apco_signed', 'received'])
        ->and(AuditLog::where('action', 'like', 'Acknowledgment Receipt: Received by DA%')->exists())->toBeTrue();
    ($this->as)('DA_01')->post(route('receipts.receive', $receipt))->assertSessionHasErrorsIn('workflow', ['workflow' => 'This receipt was already received.']);
});

it('takes an LGU program AR from OMAG straight to LGU, without APCO', function () {
    $receipt = AcknowledgmentReceipt::for($this->cycle->id, program('lgu', 'Emergency Seedlings')->id);
    ($this->upload)('lgu', 'Emergency Seedlings');
    ($this->as)('Admin_01')->post(route('receipts.sign', $receipt));

    expect($receipt->fresh()->stage())->toBe('receive')
        ->and(collect($receipt->fresh()->stepper())->pluck('label')->all())->toBe(['Farmers signed', 'OMAG signs', 'LGU receives']);
    ($this->as)('LGU_01')->post(route('receipts.receive', $receipt))->assertSessionHasNoErrors();
    expect($receipt->fresh()->stage())->toBe('done');
});

it('lists the receipts waiting for each office and shows the stepper and signatures', function () {
    $receipt = AcknowledgmentReceipt::for($this->cycle->id, program('da', 'Certified Rice Seeds')->id);
    ($this->upload)('da', 'Certified Rice Seeds');
    ($this->as)('Agritech_02')->post(route('receipts.sign', $receipt));

    ($this->as)('APCO_01')->get('/receipts')->assertOk()->assertSee('Waiting for my office (1)')->assertSee('Certified Rice Seeds');
    ($this->as)('APCO_01')->get(route('receipts.show', $receipt))->assertOk()
        ->assertSeeInOrder(['Farmers signed', 'OMAG signs', 'APCO signs', 'NOW', 'DA receives'])
        ->assertSee('Sign the AR')->assertSee('Daniel B. Fagyan');
    ($this->as)('DA_01')->get(route('receipts.show', $receipt))->assertOk()->assertDontSee('Receive the AR');
    ($this->as)('APCO_01')->get(route('receipts.print', $receipt))->assertOk();
});

it('keeps signing and receiving behind their permissions', function () {
    $receipt = AcknowledgmentReceipt::for($this->cycle->id, program('da', 'Certified Rice Seeds')->id);

    ($this->as)('LGU_01')->post(route('receipts.sign', $receipt))->assertForbidden();
    ($this->as)('APCO_01')->post(route('receipts.receive', $receipt))->assertForbidden();
});
