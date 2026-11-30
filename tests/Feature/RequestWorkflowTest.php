<?php

use App\Models\AssistanceRequest;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Notifications\WorkflowNotification;
use Database\Seeders\DatabaseSeeder;

// A request's way between offices (panel, Dec 4; Canva "OMAG > LGU" and "OMAG > DA" workflows).

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
    $this->user = fn (string $username) => User::where('username', $username)->sole();
    $this->file = function (string $source, string $program, string $first = 'Ana', string $last = 'Dela Cruz'): AssistanceRequest {
        ($this->as)('Encoder_03')->post('/assistance-requests', [
            'beneficiary_id' => Beneficiary::where(['first_name' => $first, 'last_name' => $last])->value('id'),
            'source' => $source, 'intervention_id' => program($source, $program)->id, 'quantity' => '2', 'reason' => 'Planting season',
        ])->assertSessionHasNoErrors();

        return AssistanceRequest::latest('id')->firstOrFail();
    };
});

it('takes an LGU request from OMAG to LGU, which approves it into the current cycle', function () {
    $request = ($this->file)('lgu', 'Emergency Seedlings');
    expect($request->status)->toBe('pending')->and($request->steps()->pluck('action')->all())->toBe(['filed'])
        ->and(($this->user)('Admin_01')->unreadNotifications()->count())->toBeGreaterThan(0);

    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request))->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('with_lgu')
        ->and(($this->user)('LGU_01')->unreadNotifications->first()->data['body'])->toBe('Checked by OMAG and sent to LGU. It is your turn.');

    ($this->as)('LGU_01')->post(route('assistance-requests.lgu', $request), ['available' => 1])->assertSessionHasNoErrors();
    $request = $request->fresh();
    expect($request->status)->toBe('approved')
        ->and($request->record->distribution_cycle_id)->toBe(DistributionCycle::current()->id)
        ->and($request->steps()->pluck('action')->all())->toBe(['filed', 'forwarded', 'available'])
        ->and(AuditLog::where('action', 'Request: LGU has it: approved')->exists())->toBeTrue();
});

it('sends a request LGU does not have back to OMAG, which asks DA for another program', function () {
    $request = ($this->file)('lgu', 'Emergency Seedlings');
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));

    ($this->as)('LGU_01')->post(route('assistance-requests.lgu', $request), ['available' => 0, 'note' => ' '])
        ->assertSessionHasErrorsIn('workflow', ['note' => 'Say why LGU cannot give it (e.g. no stock).']);
    ($this->as)('LGU_01')->post(route('assistance-requests.lgu', $request), ['available' => 0, 'note' => 'No stock this quarter']);
    expect($request->fresh()->status)->toBe('not_available');

    // DA has no Emergency Seedlings: OMAG names the DA program to ask for (or declines).
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request))
        ->assertSessionHasErrorsIn('workflow', ['intervention_id' => 'DA has no program by that name: choose the DA program to ask for, or decline.']);
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request), ['intervention_id' => program('da', 'Certified Rice Seeds')->id]);

    $request = $request->fresh();
    expect($request->status)->toBe('with_da')->and($request->intervention->name)->toBe('Certified Rice Seeds')
        ->and(collect($request->stepper())->pluck('label')->all())->toBe(['Filed', 'OMAG checks', 'LGU: not available', 'DA decides', 'Approved', 'Released'])
        ->and(($this->user)('DA_01')->unreadNotifications->first()->data['body'])->toBe('LGU does not have it: OMAG asked DA. It is your turn.');
});

it('asks LGU first for a program both offices have, then DA for the same program, with no APCO step', function () {
    $request = ($this->file)('lgu', 'Complete Fertilizer');
    expect($request->intervention->source)->toBe('lgu');   // LGU's is asked first

    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));
    ($this->as)('LGU_01')->post(route('assistance-requests.lgu', $request), ['available' => 0, 'note' => 'No stock this quarter']);
    ($this->as)('Agritech_02')->get(route('assistance-requests.show', $request))
        ->assertSee('LGU does not have it. Ask DA for it')->assertSee('Send to DA')->assertDontSee('APCO');
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request))->assertSessionHasNoErrors();   // same program, at DA
    expect($request->fresh())->status->toBe('with_da')->intervention->source->toBe('da');

    ($this->as)('DA_01')->post(route('assistance-requests.decide', $request), ['approve' => 1])->assertSessionHasNoErrors();
    $request = $request->fresh();
    expect($request->status)->toBe('approved')->and($request->record->intervention->sourcedName())->toBe('DA - Complete Fertilizer')
        ->and($request->steps()->pluck('action')->all())->toBe(['filed', 'forwarded', 'not_available', 'forwarded', 'approved']);
});

it('sends a program only DA has from OMAG straight to DA, who decides', function () {
    $request = ($this->file)('da', 'Certified Rice Seeds', 'Juan', 'Dela Cruz');
    ($this->as)('Agritech_02')->get(route('assistance-requests.show', $request))->assertSee('Only DA has this program')->assertSee('Send to DA');
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));
    expect($request->fresh()->status)->toBe('with_da')
        ->and(($this->user)('DA_01')->unreadNotifications->first()->data['body'])->toBe('Checked by OMAG and sent to DA (only DA has it). It is your turn.')
        ->and(($this->user)('APCO_01')->unreadNotifications()->count())->toBe(0);

    ($this->as)('DA_01')->post(route('assistance-requests.decide', $request), ['approve' => 0, 'note' => ''])
        ->assertSessionHasErrorsIn('workflow', ['note' => 'Say why DA denies the request.']);
    ($this->as)('DA_01')->post(route('assistance-requests.decide', $request), ['approve' => 0, 'note' => 'Already received this season']);

    $request = $request->fresh();
    expect($request)->status->toBe('denied')->decision_note->toBe('Already received this season')
        ->and($request->steps()->pluck('action')->all())->toBe(['filed', 'forwarded', 'denied'])
        ->and(collect($request->stepper())->pluck('state', 'label')->all())
        ->toBe(['Filed' => 'done', 'OMAG checks' => 'done', 'DA decides' => 'done', 'Denied' => 'stopped', 'Released' => 'todo']);
});

it("refuses a step out of the office's turn, and keeps each step behind its permission", function () {
    $request = ($this->file)('da', 'Certified Rice Seeds', 'Juan', 'Dela Cruz');

    ($this->as)('DA_01')->post(route('assistance-requests.decide', $request), ['approve' => 1])
        ->assertSessionHasErrorsIn('workflow', ['workflow' => 'This request is waiting for Office of the Municipal Agriculturist (OMAG), not your office.']);
    ($this->as)('APCO_01')->post(route('assistance-requests.forward', $request))->assertForbidden();
    ($this->as)('LGU_01')->post(route('assistance-requests.decide', $request), ['approve' => 1])->assertForbidden();
    ($this->as)('Encoder_03')->post(route('assistance-requests.forward', $request))->assertForbidden();

    expect($request->fresh()->status)->toBe('pending')->and(WorkflowStep::count())->toBe(1);
});

it('lists what waits for each office and shows the stepper and the step on the request page', function () {
    $request = ($this->file)('lgu', 'Emergency Seedlings');

    ($this->as)('Agritech_02')->get('/requests')->assertOk()->assertSee('Waiting for my office')->assertSee('Ana Dela Cruz');
    ($this->as)('LGU_01')->get('/requests')->assertOk()->assertSee('Nothing is waiting for your office.');

    ($this->as)('Agritech_02')->get(route('assistance-requests.show', $request))->assertOk()
        ->assertSeeInOrder(['Filed', 'OMAG checks', 'NOW', 'LGU confirms', 'Approved', 'Released'])
        ->assertSee('Send to LGU')->assertSee('Decline');
    ($this->as)('LGU_01')->get(route('assistance-requests.show', $request))->assertOk()
        ->assertSee('This request is waiting for Office of the Municipal Agriculturist (OMAG).')->assertDontSee('Available: approve');
});

it('keeps messages on the request and tells the other offices on its way', function () {
    $request = ($this->file)('da', 'Certified Rice Seeds', 'Juan', 'Dela Cruz');
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));

    ($this->as)('DA_01')->post(route('assistance-requests.message', $request), ['body' => 'Is the RSBSA No. correct?'])->assertSessionHas('status', 'Message sent.');

    expect($request->messages()->sole())->office->toBe('da')->body->toBe('Is the RSBSA No. correct?')
        ->and(collect(($this->user)('Agritech_02')->notifications)->pluck('data.body'))->toContain('Message from DA_01: Is the RSBSA No. correct?')
        ->and(($this->user)('LGU_01')->notifications()->count())->toBe(0);   // LGU was never asked for this one
    ($this->as)('Agritech_02')->get(route('assistance-requests.show', $request))->assertSee('Is the RSBSA No. correct?');
    expect(($this->user)('Agritech_02')->unreadNotifications()->where('data->url', route('assistance-requests.show', $request))->count())->toBe(0);
});

it('lets a barangay ask for any program by name only, with no DA or LGU to choose', function () {
    ($this->as)('Brgy_Samoki_01')->get('/assistance-requests/create')->assertOk()
        ->assertSee('Select what the farmer needs')->assertDontSee('DA / LGU')->assertDontSee('DA - Department of Agriculture');
    expect(substr_count(($this->as)('Brgy_Samoki_01')->get('/assistance-requests/create')->getContent(), '>Complete Fertilizer</option>'))->toBe(1);

    ($this->as)('Brgy_Samoki_01')->post('/assistance-requests', [
        'beneficiary_id' => Beneficiary::where('barangay_id', ($this->user)('Brgy_Samoki_01')->barangay_id)->value('id'),
        'intervention_id' => program('da', 'Certified Rice Seeds')->id,
    ])->assertSessionHasNoErrors();
    $request = AssistanceRequest::latest('id')->firstOrFail();
    expect($request->status)->toBe('pending');

    // A program LGU also has must be asked of LGU first: the DA copy cannot be picked directly.
    ($this->as)('Brgy_Samoki_01')->post('/assistance-requests', [
        'beneficiary_id' => $request->beneficiary_id, 'intervention_id' => program('da', 'Complete Fertilizer')->id,
    ])->assertSessionHasErrors(['intervention_id' => 'Choose what the farmer is asking for.']);

    ($this->as)('Agritech_02')->get('/requests')->assertSee('Certified Rice Seeds')->assertDontSee('DA - Certified Rice Seeds');
    expect(class_exists(WorkflowNotification::class))->toBeTrue();
});
