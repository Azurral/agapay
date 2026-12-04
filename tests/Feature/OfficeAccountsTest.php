<?php

use App\Models\AssistanceRequest;
use App\Models\Barangay;
use App\Models\Beneficiary;
use App\Models\InterventionRecord;
use App\Models\Role;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;

// Panel (Dec 4): each office in the process has its own account. A barangay secretary sees and acts for their own
// barangay only.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('username', 'Admin_01')->sole();
    $this->brgy = User::where('username', 'Brgy_Samoki_01')->sole();
});

it('seeds one account per office, each saying its office', function (string $username, string $office, string $label) {
    $user = User::where('username', $username)->sole();

    expect($user->office())->toBe($office)->and($user->officeLabel())->toBe($label);
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee($label);
})->with([
    ['Admin_01', Role::OFFICE_OMAG, 'Office of the Municipal Agriculturist (OMAG) · Administrator'],
    ['DA_01', Role::OFFICE_DA, 'Department of Agriculture (DA) · DA Officer'],
    ['APCO_01', Role::OFFICE_APCO, 'Provincial Agricultural Program Coordinating Office (APCO) · APCO (Agricultural Program Coordinating Officer)'],
    ['LGU_01', Role::OFFICE_LGU, 'Municipal Government of Bontoc (LGU) · LGU Officer'],
    ['Brgy_Samoki_01', Role::OFFICE_BARANGAY, 'Barangay Samoki · Barangay Secretary'],
]);

it('gives each office its own menu from the one story-ordered list', function (string $username, array $labels) {
    expect(array_column(Navigation::items(User::where('username', $username)->sole()), 'label'))->toBe($labels);
})->with([
    // Group, Nov 30, Dec 2 and Dec 3: DA uploads its own masterlist and keeps the intervention records, only OMAG exports;
    // DA has no LGU list; APCO only the AR; LGU has no DA list; DA and LGU see their available stocks; DA and the barangays update the inventory (Dec 4).
    'DA' => ['DA_01', ['Home', 'Upload Excel', 'Intervention Requests', 'DA Intervention', 'Intervention Records', 'Farmer Needs Survey', 'Claiming Calendar',
        'Receipts (AR)', 'Crisis Reports', 'Available Stocks', 'Inventory', 'How it works']],
    'APCO' => ['APCO_01', ['Home', 'Receipts (AR)', 'How it works']],
    'LGU' => ['LGU_01', ['Home', 'Intervention Requests', 'LGU Intervention', 'Farmer Needs Survey', 'Claiming Calendar', 'Receipts (AR)', 'Available Stocks', 'How it works']],
    'Barangay' => ['Brgy_Samoki_01', ['Home', 'New Request', 'Intervention Requests', 'DA Intervention', 'LGU Intervention', 'Claiming Calendar', 'Receipts (AR)', 'Inventory', 'How it works']],
]);

it('keeps the pages an office no longer has closed, even by direct link', function (string $username, array $closed) {
    $this->actingAs(User::where('username', $username)->sole());
    foreach ($closed as $url) {
        $this->get($url)->assertForbidden();
    }
})->with([
    'DA: no exports or LGU list' => ['DA_01', ['/export', '/reports', '/interventions/lgu', '/assistance-requests/export', '/damage-reports/pdf', '/rsbsa-requests']],
    'APCO: only the AR' => ['APCO_01', ['/requests', '/interventions/da', '/interventions/lgu', '/claiming', '/damage-reports', '/rsbsa-requests', '/stocks']],
    'LGU: no report downloads or DA list' => ['LGU_01', ['/reports', '/export', '/import', '/assistance-requests/export', '/farmer-needs/export', '/interventions/da', '/intervention-records']],
    'OMAG: no intervention records or RSBSA No. requests' => ['Admin_01', ['/intervention-records', '/intervention-records/create', '/rsbsa-requests']],
]);

it('needs a barangay for a Barangay Secretary account, and clears it for other roles', function () {
    $barangayRole = Role::where('slug', Role::BARANGAY)->value('id');
    $input = ['last_name' => 'Fanged', 'first_name' => 'Ana', 'username' => 'Brgy_Poblacion_01', 'password' => 'Secret#2026',
        'password_confirmation' => 'Secret#2026', 'role_id' => $barangayRole, 'status' => 'active'];

    $this->actingAs($this->admin)->post('/users', $input)
        ->assertSessionHasErrorsIn('createUser', ['barangay_id' => "Choose the barangay of this Barangay Secretary's account."]);

    $poblacion = Barangay::where('name', 'Poblacion')->value('id');
    $this->post('/users', [...$input, 'barangay_id' => $poblacion])->assertSessionHasNoErrors();
    $user = User::where('username', 'Brgy_Poblacion_01')->sole();
    expect($user->barangay_id)->toBe($poblacion);

    $this->put(route('users.update', $user), [...$input, 'password' => '', 'password_confirmation' => '', 'barangay_id' => $poblacion,
        'role_id' => Role::where('slug', Role::LGU)->value('id')])->assertSessionHasNoErrors();
    expect($user->fresh()->barangay_id)->toBeNull();
});

it("limits a barangay secretary to their own barangay's farmers, records and requests", function () {
    $samoki = Barangay::where('name', 'Samoki')->value('id');
    $outside = Beneficiary::where('barangay_id', '!=', $samoki)->firstOrFail();

    $this->actingAs($this->brgy);
    expect(Beneficiary::pluck('barangay_id')->unique()->values()->all())->toBe([$samoki])
        ->and(InterventionRecord::with('beneficiary')->get()->pluck('beneficiary.barangay_id')->unique()->reject(fn ($id) => $id === $samoki)->all())->toBe([])
        ->and(AssistanceRequest::with('beneficiary')->get()->pluck('beneficiary.barangay_id')->unique()->reject(fn ($id) => $id === $samoki)->all())->toBe([]);

    $this->get(route('beneficiaries.show', $outside))->assertNotFound();
    $record = InterventionRecord::withoutGlobalScopes()->where('beneficiary_id', $outside->id)->first();
    if ($record) {
        $this->post(route('intervention-records.claim', $record))->assertNotFound();
    }
    $this->get('/interventions/lgu')->assertOk()->assertDontSee($outside->fullName());

    // Every other office sees all barangays.
    $this->actingAs($this->admin);
    expect(Beneficiary::pluck('barangay_id')->unique()->count())->toBeGreaterThan(1);
});
