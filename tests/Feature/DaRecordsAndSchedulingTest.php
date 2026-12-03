<?php

use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\InterventionRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

// Group, Dec 3: DA gets the Intervention Records tab and adds the records (with a barangay filter); OMAG no longer adds
// them; OMAG schedules claiming from the Claiming Calendar; a profile opened from the list has a Back button.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->da = User::where('username', 'DA_01')->sole();
    $this->admin = User::where('username', 'Admin_01')->sole();
    $this->encoder = User::where('username', 'Encoder_03')->sole();
});

function daRecordInput(array $overrides = []): array
{
    return [
        'beneficiary_id' => Beneficiary::where(['first_name' => 'Maria', 'last_name' => 'Santos'])->value('id'),
        'source' => 'da', 'intervention_id' => program('da', 'Certified Rice Seeds')->id, 'quantity' => 2,
        'distribution_cycle_id' => DistributionCycle::where('code', '2026-Q3')->value('id'),
        'distribution_status' => 'not_distributed', 'date_distributed' => '',
        ...$overrides,
    ];
}

it('lets DA open Intervention Records and add a record', function () {
    $this->actingAs($this->da)->get('/intervention-records')->assertOk()->assertSee('+ Add Record');
    $this->actingAs($this->da)->get('/intervention-records/create')->assertOk()
        ->assertSee('DA - Department of Agriculture')->assertDontSee('LGU - Local Government Unit');

    $this->actingAs($this->da)->post('/intervention-records', daRecordInput())
        ->assertRedirect(route('intervention-records.index'))->assertSessionHasNoErrors();

    expect(InterventionRecord::where('beneficiary_id', daRecordInput()['beneficiary_id'])
        ->where('intervention_id', daRecordInput()['intervention_id'])->exists())->toBeTrue();
});

it('keeps DA to its own DA programs', function () {
    $this->actingAs($this->da)->get('/intervention-records')
        ->assertSee('DA - Certified Rice Seeds')->assertDontSee('LGU - Emergency Seedlings');

    $this->actingAs($this->da)->post('/intervention-records', daRecordInput(['source' => 'lgu', 'intervention_id' => program('lgu', 'Emergency Seedlings')->id]))
        ->assertSessionHasErrors('source');

    $lgu = InterventionRecord::whereHas('intervention', fn ($q) => $q->where('source', 'lgu'))->firstOrFail();
    $this->actingAs($this->da)->get(route('intervention-records.edit', $lgu))->assertForbidden();
});

it('shows DA the claim status without the claim dropdown', function () {
    $this->actingAs($this->da)->get('/intervention-records')->assertSee('Claimed')->assertDontSee('name="claim_status"', false);
});

it('no longer lets OMAG open or add intervention records', function (string $username) {
    $user = User::where('username', $username)->sole();

    $this->actingAs($user)->get('/intervention-records')->assertForbidden();
    $this->actingAs($user)->get('/intervention-records/create')->assertForbidden();
    $this->actingAs($user)->post('/intervention-records', daRecordInput())->assertForbidden();
})->with(['Admin_01', 'Encoder_03']);

it('filters intervention records by barangay', function () {
    $juan = Beneficiary::where(['first_name' => 'Juan', 'last_name' => 'Dela Cruz'])->firstOrFail();
    $other = InterventionRecord::with('beneficiary.barangay')->whereHas('intervention', fn ($q) => $q->where('source', 'da'))
        ->whereHas('beneficiary', fn ($q) => $q->where('barangay_id', '!=', $juan->barangay_id))->firstOrFail();

    $this->actingAs($this->da)->get('/intervention-records?barangay='.$juan->barangay_id)->assertOk()
        ->assertSee('name="barangay"', false)
        ->assertSee($juan->fullName())->assertDontSee($other->beneficiary->fullName());
});

it('schedules claiming from the calendar, on a cycle opened without a date', function () {
    $open = DistributionCycle::create(['code' => '2026-Q4', 'label' => '2026-Q4 Claiming', 'status' => DistributionCycle::STATUS_SCHEDULED]);

    $this->actingAs($this->admin)->get('/claiming?month=2026-12')->assertOk()
        ->assertSee('+ Schedule Claiming')->assertSee('2026-Q4 · 2026-Q4 Claiming · not scheduled yet');

    $this->actingAs($this->admin)->post(route('claiming.schedule'), [
        'cycle_id' => $open->id, 'schedule_date' => '2026-12-10', 'claim_end_date' => '2026-12-12', 'venue' => '  Bontoc   Gym ',
    ])->assertRedirect(route('claiming.index', ['month' => '2026-12']))->assertSessionHasNoErrors();

    $open->refresh();
    expect($open->schedule_date->toDateString())->toBe('2026-12-10')
        ->and($open->claim_end_date->toDateString())->toBe('2026-12-12')
        ->and($open->venue)->toBe('Bontoc Gym');
    $this->actingAs($this->admin)->get('/claiming?month=2026-12')->assertSee('2026-Q4 claiming');
});

it('opens a new cycle for the quarter when none is chosen', function () {
    $this->actingAs($this->admin)->post(route('claiming.schedule'), ['schedule_date' => '2027-02-15'])->assertSessionHasNoErrors();

    $cycle = DistributionCycle::where('code', '2027-Q1')->sole();
    expect($cycle->label)->toBe('2027-Q1 Claiming')->and($cycle->status)->toBe(DistributionCycle::STATUS_SCHEDULED)
        ->and($cycle->schedule_date->toDateString())->toBe('2027-02-15');
});

it('refuses a claiming period that ends before it starts', function () {
    $this->actingAs($this->admin)->post(route('claiming.schedule'), ['schedule_date' => '2027-02-15', 'claim_end_date' => '2027-02-10'])
        ->assertSessionHasErrors(['claim_end_date' => 'The claiming period cannot end before it starts.']);
});

it('lets only the offices that manage cycles schedule claiming', function (string $username) {
    $user = User::where('username', $username)->sole();

    $this->actingAs($user)->get('/claiming')->assertOk()->assertDontSee('+ Schedule Claiming');
    $this->actingAs($user)->post(route('claiming.schedule'), ['schedule_date' => '2027-02-15'])->assertForbidden();
})->with(['DA_01', 'Encoder_03', 'LGU_01']);

it('gives the profile a Back button to the same page of the list', function () {
    $juan = Beneficiary::where(['first_name' => 'Juan', 'last_name' => 'Dela Cruz'])->firstOrFail();

    $this->actingAs($this->encoder)->get('/beneficiaries?barangay='.$juan->barangay_id.'&name=juan')->assertOk();
    $this->actingAs($this->encoder)->get(route('beneficiaries.show', ['beneficiary' => $juan, 'edit' => 1]))
        ->assertSee('Back to list')
        ->assertSee(e(url('/beneficiaries').'?barangay='.$juan->barangay_id.'&name=juan'), false);
});

it('sends the Back button to the list when the profile was opened another way', function () {
    $juan = Beneficiary::where(['first_name' => 'Juan', 'last_name' => 'Dela Cruz'])->firstOrFail();

    $this->actingAs($this->encoder)->get(route('beneficiaries.show', $juan))->assertSee('Back to list')
        ->assertSee('href="'.route('beneficiaries.index').'"', false);
    // An office without the list (DA) gets no Back button.
    $this->actingAs($this->da)->get(route('beneficiaries.show', $juan))->assertOk()->assertDontSee('Back to list');
});
