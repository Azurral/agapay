<?php

use App\Models\AssistanceRequest;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\DamageReport;
use App\Models\Disaster;
use App\Models\DistributionCycle;
use App\Models\InterventionRecord;
use App\Models\Permission;
use App\Models\User;
use App\Services\AssistanceRequestStats;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('username', 'Admin_01')->sole();
    $this->agritech = User::where('username', 'Agritech_02')->sole();
    $this->encoder = User::where('username', 'Encoder_03')->sole();
    config(['agapay.geo.check_photos' => true]);   // the request photos are checked as on the real copies
});

function farmer(string $first, string $last): Beneficiary
{
    return Beneficiary::where(['first_name' => $first, 'last_name' => $last])->sole();
}

/** A photo showing why the farmers need it (group, Dec 3: every request carries proof). */
function proofPhoto(string $name = 'field.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 640, 480);
}

/** A request for Ana Dela Cruz, typed as the farmers say it, with a proof photo. */
function requestInput(array $overrides = [], array $farmer = []): array
{
    return [
        'requested_item' => 'Emergency Seedlings',
        'reason' => 'Seedbed washed out',
        'farmers' => [['beneficiary_id' => farmer('Ana', 'Dela Cruz')->id, 'quantity' => '5', ...$farmer]],
        'photos' => [proofPhoto()],
        ...$overrides,
    ];
}

it('lets encoders and agri techs file a request that OMAG checks first', function (string $username) {
    $user = User::where('username', $username)->sole();
    $this->actingAs($user)->get('/assistance-requests/create')->assertOk()
        ->assertSeeInOrder(['New Intervention Request', 'Intervention asked for:', 'Organization', 'Reason', 'Farmers', 'Proof Photos:', 'File Request'])
        ->assertSee('<option value="Emergency Seedlings">', false)
        ->assertDontSee('Crisis:')->assertDontSee('DA / LGU');

    $this->post('/assistance-requests', requestInput())
        ->assertRedirect('/assistance-requests/create')
        ->assertSessionHas('status', 'Request filed for Ana Dela Cruz. OMAG checks it next.');

    $request = AssistanceRequest::latest('id')->firstOrFail();
    expect($request)->status->toBe('pending')->created_by->toBe($user->id)->reason->toBe('Seedbed washed out')
        ->and(AuditLog::where('action', 'Added Assistance Request')->where('record_label', 'Ana Dela Cruz - Emergency Seedlings')->exists())->toBeTrue();
    $this->get('/assistance-requests/create')->assertSeeInOrder(['Your recent requests', 'Ana Dela Cruz', 'Emergency Seedlings', 'At OMAG']);
})->with(['Encoder_03', 'Agritech_02']);

it('checks the request form', function () {
    $this->actingAs($this->encoder)->post('/assistance-requests', requestInput(['requested_item' => ' ', 'photos' => []], ['quantity' => 'lots']))
        ->assertSessionHasErrors([
            'requested_item' => 'Type what the farmers are asking for, e.g. Rice seeds.',
            'farmers.0.quantity' => 'Enter the quantity as a number, e.g. 2.',
            'photos' => 'Attach at least one photo showing why the farmers need it.',
        ]);
    $this->post('/assistance-requests', requestInput(['farmers' => [['beneficiary_id' => '', 'quantity' => '']]]))
        ->assertSessionHasErrors(['farmers' => 'Add at least one farmer.']);
    // A name typed in the search but not chosen from the results is not dropped.
    $this->post('/assistance-requests', requestInput([], ['beneficiary_id' => '', 'query' => 'Ana Dela']))
        ->assertSessionHasErrors(['farmers.0.beneficiary_id' => 'Choose the farmer from the search results, or type them in as a new farmer.']);

    expect(AssistanceRequest::where('reason', 'Seedbed washed out')->exists())->toBeFalse();
});

it('keeps filing behind its permission', function () {
    $this->encoder->role->permissions()->detach(Permission::where('slug', 'requests.create')->value('id'));

    $this->actingAs($this->encoder->fresh())->get('/assistance-requests/create')->assertForbidden();
    $this->post('/assistance-requests', requestInput())->assertForbidden();
});

it('approves a request into a program record for the current cycle once it passes OMAG and LGU', function () {
    $this->actingAs($this->encoder)->post('/assistance-requests', requestInput());
    $request = AssistanceRequest::latest('id')->firstOrFail();
    $lgu = User::where('username', 'LGU_01')->sole();

    expect($request->intervention_id)->toBe(program('lgu', 'Emergency Seedlings')->id);   // typed exactly as the program is named
    $this->actingAs($this->agritech)->post(route('assistance-requests.forward', $request))->assertSessionHasNoErrors();
    $this->actingAs($lgu)->post(route('assistance-requests.lgu', $request), ['available' => 1])
        ->assertSessionHas('status', 'Ana Dela Cruz - Emergency Seedlings: Approved.');

    $record = $request->fresh()->record;
    expect($request->fresh())->status->toBe('approved')->decided_by->toBe($lgu->id)->decided_at->not->toBeNull()
        ->and($record)->beneficiary_id->toBe(farmer('Ana', 'Dela Cruz')->id)
        ->distribution_cycle_id->toBe(DistributionCycle::current()->id)
        ->and((float) $record->quantity)->toBe(5.0)
        ->and(AuditLog::where('action', 'Approved Assistance Request')->exists())->toBeTrue();

    $record->update(['claim_status' => InterventionRecord::CLAIM_CLAIMED, 'date_distributed' => today()]);
    expect($request->fresh()->statusLabel())->toBe('Released');
});

it('keeps a request with DA when the program rules refuse it', function () {
    $pedro = farmer('Pedro', 'Reyes');   // no RSBSA number
    $this->actingAs($this->encoder)->post('/assistance-requests', requestInput(['requested_item' => 'Certified Rice Seeds'], ['beneficiary_id' => $pedro->id]));
    $request = AssistanceRequest::latest('id')->firstOrFail();
    $this->actingAs($this->agritech)->post(route('assistance-requests.forward', $request));

    $this->actingAs(User::where('username', 'DA_01')->sole())->post(route('assistance-requests.decide', $request), ['approve' => 1])
        ->assertSessionHasErrorsIn('workflow', ['request' => "Pedro Reyes has no RSBSA No. DA programs need one; LGU programs don't."]);

    expect($request->fresh()->status)->toBe('with_da');
});

it('lets OMAG decline a request only with a reason, once', function () {
    $request = AssistanceRequest::where('status', 'pending')->firstOrFail();

    $this->actingAs($this->admin)->post(route('assistance-requests.decline', $request), ['note' => ' '])
        ->assertSessionHasErrorsIn('workflow', ['note' => 'Say why OMAG declines the request.']);
    $this->post(route('assistance-requests.decline', $request), ['note' => 'Not a farmer in this barangay'])->assertSessionHasNoErrors();

    expect($request->fresh())->status->toBe('denied')->decision_note->toBe('Not a farmer in this barangay');
    $this->post(route('assistance-requests.forward', $request))->assertSessionHasErrorsIn('workflow', ['workflow' => 'This request was already decided.']);
});

it('keeps each step behind its permission', function () {
    $request = AssistanceRequest::where('status', 'pending')->firstOrFail();

    $this->actingAs($this->agritech)->post(route('assistance-requests.decide', $request), ['approve' => 1])->assertForbidden();
    $this->actingAs($this->encoder)->post(route('assistance-requests.decline', $request), ['note' => 'x'])->assertForbidden();
});

it('seeds requests across barangays and crises', function () {
    expect(AssistanceRequest::count())->toBe(15)
        ->and(AssistanceRequest::where('status', 'pending')->count())->toBe(9)
        ->and(AssistanceRequest::where('status', 'approved')->count())->toBe(3)
        ->and(AssistanceRequest::where('status', 'denied')->count())->toBe(3);
});

it('counts requests per barangay, sitio, crisis and crop', function () {
    $stats = app(AssistanceRequestStats::class)->build([]);
    $poblacion = collect($stats['barangays'])->firstWhere('name', 'Poblacion');
    $typhoon = collect($stats['crises'])->firstWhere('name', 'Typhoon Cristina');
    $typhoonId = Disaster::where('name', 'Typhoon Cristina')->value('id');
    $farmers = AssistanceRequest::where('disaster_id', $typhoonId)->distinct()->pluck('beneficiary_id');
    $damaged = DamageReport::where('disaster_id', $typhoonId)->whereIn('beneficiary_id', $farmers)
        ->get()->sum(fn ($r) => (float) $r->total_area_ha + (float) $r->partial_area_ha);

    expect($stats['totals'])->toBe(['requests' => 15, 'pending' => 9, 'approved' => 3, 'denied' => 3, 'released' => 1])
        ->and($poblacion)->toMatchArray(['requests' => 6, 'farmers' => 5, 'pending' => 5, 'approved' => 0, 'denied' => 1, 'top' => 'Emergency Seedlings (3)'])
        ->and($typhoon)->toMatchArray(['requests' => 8, 'farmers' => 8])
        ->and(round($typhoon['damaged_ha'], 2))->toBe(round($damaged, 2))
        ->and(collect($stats['sitios'])->firstWhere('name', 'Purok 3 · Poblacion')['requests'])->toBe(4)
        ->and(collect($stats['crops'])->pluck('name'))->toContain('Rice');

    $filtered = app(AssistanceRequestStats::class)->build(['status' => 'denied']);
    expect($filtered['totals']['requests'])->toBe(3)
        ->and(collect($filtered['barangays'])->sum('requests'))->toBe(3);
});

it('shows the requests tab with summaries, each request opening its own page', function () {
    $pending = AssistanceRequest::where('status', 'pending')->firstOrFail();
    $this->actingAs($this->admin)->get('/interventions/lgu?tab=requests')->assertOk()
        ->assertSee('href="'.route('interventions.lgu', ['tab' => 'requests']).'"', false)
        ->assertSeeInOrder(['Assistance Requests', 'Total Requests', '15', 'Pending', '9', 'Approved', '3', 'Denied', '3', 'Released', '1'])
        ->assertSeeInOrder(['By Barangay', 'Poblacion', 'By Sitio/Purok', 'By Crisis', 'Typhoon Cristina', 'By Crop', 'Requests'])
        ->assertSee(route('assistance-requests.show', $pending), false)->assertDontSee('name="decision_note"', false)
        ->assertSee('+ New Request')->assertSee('Export as .xlsx');

    $this->actingAs($this->admin)->get('/interventions/lgu?tab=requests&status=denied')
        ->assertSee('Federico Wasing')->assertDontSee('Lorna Reyes');
});

it('downloads the requests as Excel', function () {
    Excel::fake();

    // Only OMAG's exporter downloads files (group, Nov 30).
    $this->actingAs($this->agritech)->get(route('assistance-requests.export', ['status' => 'pending']))->assertForbidden();
    $this->actingAs(User::where('username', 'Admin_01')->sole())->get(route('assistance-requests.export', ['status' => 'pending']))->assertOk();

    Excel::assertDownloaded('agapay-requests-'.today()->format('Y-m-d').'.xlsx', fn ($export) => $export->headings() === [
        'Filed', 'Farmer', 'RSBSA No.', 'Barangay', 'Sitio/Purok', 'Program', 'Source', 'Quantity', 'Crisis', 'Crop', 'Reason',
        'Status', 'Decided By', 'Decision Note',
    ] && $export->query()->count() === 9);
});

it('keeps the proof photos with the request for the offices to see', function () {
    Storage::fake('local');
    $this->actingAs($this->encoder)->post('/assistance-requests', requestInput(['photos' => [proofPhoto('field.jpg'), proofPhoto('seedbed.png')]]))
        ->assertSessionHasNoErrors();

    $request = AssistanceRequest::latest('id')->firstOrFail();
    expect($request->photos)->toHaveCount(2);
    $photo = $request->photos->first();
    Storage::disk('local')->assertExists($photo->path);

    $this->actingAs($this->admin)->get(route('assistance-requests.show', $request))->assertOk()
        ->assertSee('Proof photos')->assertSee(route('assistance-requests.photo', [$request, $photo]), false);
    $this->get(route('assistance-requests.photo', [$request, $photo]))->assertOk();
});
