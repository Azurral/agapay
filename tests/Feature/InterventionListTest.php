<?php

use App\Models\AssistanceRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\Intervention;
use App\Models\InterventionRecord;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('username', 'Admin_01')->sole();
    $this->agritech = User::where('username', 'Agritech_02')->sole();
    $this->encoder = User::where('username', 'Encoder_03')->sole();
});

function seededRecord(string $first, string $last): InterventionRecord
{
    return InterventionRecord::whereHas('beneficiary', fn ($q) => $q->where(['first_name' => $first, 'last_name' => $last]))->sole();
}

it('shows the programs each department offers, not links the menu already has', function () {
    Intervention::where('name', 'Molasses')->update(['is_active' => false]);

    $this->actingAs($this->admin)->get('/interventions')->assertOk()
        ->assertSee('<p>INTERVENTIONS</p>', false)
        ->assertSeeInOrder(['Programs Offered per Department',
            'Department of Agriculture [DA]', 'National', 'Certified Rice Seeds', 'Complete Fertilizer', 'PAFF',
            'Local Government Unit [LGU]', 'Municipal', 'Complete Fertilizer', 'Emergency Seedlings', 'Municipal Cash Subsidy'])
        ->assertSee('Cash')->assertSee('per sack')
        ->assertDontSee('Molasses')   // no longer offered
        ->assertDontSee('View DA Beneficiary List')->assertDontSee('View LGU Beneficiary List');
});

it('lists DA records with Figma columns for the administrator', function () {
    $this->actingAs($this->admin)->get('/interventions/da')->assertOk()
        ->assertSee('<p>DA INTERVENTION</p>', false)
        ->assertSee('DA Intervention Beneficiaries')
        ->assertSeeInOrder(['Juan Dela Cruz', 'RSBSA-0231', 'Poblacion', 'Certified Rice Seeds', '2 sacks', 'Eligible', 'Claimed'])
        ->assertSee('Archived/Restore')
        ->assertSee('>Archive<', false)
        ->assertDontSee('name="validation_status"', false)
        ->assertDontSee('Maria Santos')        // LGU record
        ->assertDontSee('Federico Wasing');    // archived record
});

it('leaves OFW, bedridden and deceased farmers off the list by itself, and shows them under Not claimable', function () {
    $this->actingAs($this->admin);

    $this->get('/interventions/da')->assertOk()->assertSee('Juan Dela Cruz')->assertDontSee('Liza Domingo');   // Liza: Bedridden
    $this->get('/interventions/da?show=not')->assertOk()
        ->assertSeeInOrder(['Liza Domingo', 'PAFF', 'Bedridden', 'Not claimable'])->assertDontSee('Juan Dela Cruz');
    $this->get('/interventions/da?show=all')->assertOk()->assertSee('Juan Dela Cruz')->assertSee('Liza Domingo');
});

it('locks the claim status of a not-claimable farmer: no Unclaimed/Claimed dropdown, only a Not claimable label', function () {
    $liza = seededRecord('Liza', 'Domingo');   // Bedridden, unclaimed

    $page = $this->actingAs($this->agritech)->get('/interventions/da?show=not')->assertOk()
        ->assertSeeInOrder(['Liza Domingo', 'Bedridden', 'Not claimable']);
    expect($page->getContent())->not->toContain(route('intervention-records.claim', $liza))
        ->and($liza->claimLabel())->toBe('Not claimable')
        ->and($liza->claimTone())->toBe('neutral');
});

it('keeps the dropdown on a claimed record whose farmer later became not claimable, so it can still be unclaimed', function () {
    $liza = seededRecord('Liza', 'Domingo');
    $liza->forceFill(['claim_status' => InterventionRecord::CLAIM_CLAIMED, 'date_distributed' => now()->toDateString()])->saveQuietly();

    $page = $this->actingAs($this->agritech)->get('/interventions/da?show=all')->assertOk();
    expect($page->getContent())->toContain('action="'.route('intervention-records.claim', $liza).'"')
        ->and($liza->fresh()->claimLabel())->toBe('Claimed');
});

it('gives agri techs validation and status dropdowns without archive controls', function () {
    $this->actingAs($this->agritech)->get('/interventions/da')->assertOk()
        ->assertSee('name="validation_status"', false)
        ->assertSee('name="claim_status"', false)
        ->assertDontSee('>Archive<', false)
        ->assertDontSee('Archived/Restore');
});

it('lists the farmers whose LGU request was approved, with address, farm area and crisis reports', function () {
    $juan = Beneficiary::where('rsbsa_number', 'RSBSA-0231')->sole();
    $approved = fn (Beneficiary $farmer, string $source = 'lgu', string $status = AssistanceRequest::APPROVED) => AssistanceRequest::factory()->create([
        'beneficiary_id' => $farmer->id, 'status' => $status,
        'intervention_id' => program($source, $source === 'lgu' ? 'Emergency Seedlings' : 'Certified Rice Seeds')->id,
    ]);
    AssistanceRequest::query()->delete();
    foreach (['Juan', 'Ana', 'Maria', 'Lorna'] as $first) {
        Beneficiary::where('first_name', $first)->get()->each(fn ($farmer) => $approved($farmer));
    }
    $pedro = Beneficiary::where(['first_name' => 'Pedro', 'last_name' => 'Reyes'])->sole();
    $approved($pedro, 'lgu', AssistanceRequest::PENDING);   // still on its way: not a beneficiary yet
    $rosa = Beneficiary::where('first_name', 'Rosa')->first();
    $rosa && $approved($rosa, 'da');                        // a DA program: on the DA list, not here
    Beneficiary::where('first_name', 'Lorna')->sole()->delete();

    $this->actingAs($this->admin)->get('/interventions/lgu')->assertOk()
        ->assertSee('LGU Beneficiaries')
        ->assertSee('href="'.route('interventions.lgu', ['tab' => 'records']).'"', false)
        ->assertSeeInOrder(['Name', 'RSBSA', 'Address', 'Farm Area', 'Barangay', 'Crisis Reports'])
        ->assertSeeInOrder(['Juan Dela Cruz', 'RSBSA-0231', 'Purok 3', $juan->farmAreaDisplay(), 'Poblacion', (string) $juan->damageReports()->count()])
        ->assertSeeInOrder(['Ana Gomez', 'N/A', 'Purok 2'])
        ->assertDontSee('Lorna Reyes')   // archived
        ->assertDontSee('Pedro Reyes')->assertSee('Farmers whose request for an LGU program was approved.');
    if ($rosa) {
        $this->get('/interventions/lgu')->assertDontSee($rosa->fullName());
    }

    $this->get('/interventions/lgu?name=juan+dela')->assertSee('Juan Dela Cruz')->assertDontSee('Ana Gomez');
    $this->get('/interventions/lgu?barangay='.brgy('Samoki'))->assertSee('Maria Santos')->assertDontSee('Juan Dela Cruz');
    $this->actingAs($this->agritech)->get('/interventions/lgu')->assertOk()->assertSee('LGU Beneficiaries');
});

it('counts only active crisis reports per farmer', function () {
    $juan = Beneficiary::where('rsbsa_number', 'RSBSA-0231')->sole();
    $before = $juan->damageReports()->count();
    $juan->damageReports()->firstOrFail()->delete();

    expect($juan->damageReports()->count())->toBe($before - 1)
        ->and(Beneficiary::withCount('damageReports')->find($juan->id)->damage_reports_count)->toBe($before - 1);
});

it('lists LGU program records like DA ones, with N/A for a missing RSBSA number', function () {
    $this->actingAs($this->admin)->get('/interventions/lgu?tab=records&show=all')->assertOk()   // Maria Santos is Bedridden
        ->assertSee('<p>LGU INTERVENTION</p>', false)
        ->assertSeeInOrder(['Maria Santos', 'RSBSA-0198', 'Samoki', 'Complete Fertilizer'])
        ->assertSeeInOrder(['Pedro Reyes', 'N/A', 'Bontoc Ili', 'Emergency Seedlings'])
        ->assertSee('Qty / Unit')
        ->assertDontSee('Registered (New)');
});

it('filters by name, RSBSA, barangay and intervention', function () {
    $this->actingAs($this->admin);
    $paff = program('da', 'PAFF')->id;
    $samoki = Barangay::where('name', 'Samoki')->value('id');

    $this->get('/interventions/da?name=juan')->assertSee('Juan Dela Cruz')->assertDontSee('Rosa Mendez');
    $this->get('/interventions/da?rsbsa=0187')->assertSee('Rosa Mendez')->assertDontSee('Juan Dela Cruz');
    $this->get("/interventions/da?barangay={$samoki}")->assertSee('Rosa Mendez')->assertDontSee('Carlos Ibanez');
    $this->get("/interventions/da?intervention={$paff}&show=all")->assertSee('Liza Domingo')->assertDontSee('Juan Dela Cruz');
    $this->get('/interventions/da?name=nobody')->assertSee('No intervention records match these filters.');
});

it('treats hostile filters as plain text', function (string $query) {
    $this->actingAs($this->admin)->get('/interventions/lgu?'.$query)->assertOk();
})->with(['intervention[]=1', 'barangay=abc', 'registration=bogus', 'registration[]=new', 'name=%25', 'rsbsa=_', 'page=-3']);

it('404s an unknown source', function () {
    $this->actingAs($this->admin)->get('/interventions/xyz')->assertNotFound();
});

it('validates and claims through the dropdown routes', function () {
    $carlos = seededRecord('Carlos', 'Ibanez');
    $this->actingAs($this->agritech)->from('/interventions/da');

    $this->post(route('intervention-records.validate', $carlos), ['validation_status' => 'eligible'])
        ->assertRedirect('/interventions/da')->assertSessionHas('status', 'Carlos Ibanez - Complete Fertilizer (2026-Q3): Eligible.');
    $this->post(route('intervention-records.claim', $carlos))->assertSessionHasNoErrors();
    expect($carlos->fresh())->validation_status->toBe('eligible')->claim_status->toBe('claimed');

    $this->post(route('intervention-records.unclaim', $carlos))->assertSessionHasNoErrors();
    expect($carlos->fresh()->claim_status)->toBe('unclaimed');

    // Records start eligible: no validation step before a release.
    $this->post(route('intervention-records.claim', seededRecord('Pedro', 'Reyes')), ['quantity' => 5])->assertSessionHasNoErrors();
    $this->post(route('intervention-records.validate', $carlos), ['validation_status' => ['eligible']])
        ->assertSessionHasErrorsIn('intervention', 'validation_status');
});

it('has no eligibility verification step: records start eligible, special cases are tagged on the lists', function () {
    expect(Route::has('validation.index'))->toBeFalse()
        ->and(Route::has('verification.index'))->toBeFalse()
        ->and(InterventionRecord::where('validation_status', 'pending')->exists())->toBeFalse();
    $this->actingAs($this->agritech)->get('/validation')->assertNotFound();
    $this->get('/verification')->assertNotFound();
    $this->get('/dashboard')->assertDontSee('Eligibility Verification');
});

it('keeps lists and actions behind their permissions', function () {
    $carlos = seededRecord('Carlos', 'Ibanez');

    $this->actingAs($this->encoder)->get('/interventions/da')->assertForbidden();
    $this->actingAs($this->encoder)->post(route('intervention-records.validate', $carlos), ['validation_status' => 'eligible'])->assertForbidden();
});

it('turns a lock conflict during a claim into a try-again message', function () {
    $juan = seededRecord('Juan', 'Dela Cruz');
    $this->actingAs($this->admin)->post(route('intervention-records.unclaim', $juan));

    // Simulate InnoDB choosing this claim as a deadlock victim on every attempt.
    DB::connection()->beforeExecuting(function (string $sql) {
        if (str_contains($sql, 'update "intervention_records"')) {
            throw new QueryException('sqlite', $sql, [], new PDOException('Deadlock found when trying to get lock; try restarting transaction'));
        }
    });

    $this->actingAs($this->admin)->post(route('intervention-records.claim', $juan->fresh()))
        ->assertSessionHasErrorsIn('intervention', ['intervention' => 'Another claim for this household was being saved at the same moment. Please try again.']);
});
