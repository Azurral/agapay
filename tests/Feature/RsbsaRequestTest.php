<?php

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RsbsaRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

// RSBSA number requests (Canva "Users": OMAG requests RSBSA No. from DA): OMAG asks → DA assigns (group, Nov 30: no APCO step).

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    // Set aside by the group on Dec 3 (no role has it); the Administrator can turn it back on under Roles.
    $permission = Permission::where('slug', 'rsbsa_requests.view')->value('id');
    foreach (Role::whereIn('slug', ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer'])->get() as $role) {
        $role->permissions()->syncWithoutDetaching([$permission]);
    }
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
    $this->pedro = Beneficiary::where(['first_name' => 'Pedro', 'last_name' => 'Reyes'])->sole();   // no RSBSA number
});

it('takes a request from OMAG straight to DA, who assigns the number to the profile', function () {
    ($this->as)('Encoder_03')->get(route('beneficiaries.show', $this->pedro))->assertSee('Request RSBSA No.');
    ($this->as)('Encoder_03')->post(route('rsbsa-requests.store', $this->pedro), ['note' => 'Walk-in, enrolled today'])
        ->assertSessionHas('status', 'RSBSA number requested for Pedro Reyes. DA assigns it next.');
    $request = RsbsaRequest::sole();
    expect($request->status)->toBe('with_da')
        ->and(User::where('username', 'DA_01')->sole()->unreadNotifications()->count())->toBe(1)
        ->and(User::where('username', 'APCO_01')->sole()->unreadNotifications()->count())->toBe(0);

    ($this->as)('DA_01')->get('/dashboard')->assertSee('RSBSA No. for Pedro Reyes')->assertSee('Assign the RSBSA No.');
    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 1, 'number' => 'RSBSA-0231'])
        ->assertSessionHasErrorsIn('workflow', ['number' => "RSBSA number RSBSA-0231 is already on another farmer's profile."]);
    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 1, 'number' => '14-44-04-001-000999'])->assertSessionHasNoErrors();

    expect($request->fresh())->status->toBe('assigned')->assigned_number->toBe('14-44-04-001-000999')
        ->and($this->pedro->fresh()->rsbsa_number)->toBe('14-44-04-001-000999')
        ->and($request->steps()->pluck('action')->all())->toBe(['asked', 'assigned'])
        ->and(AuditLog::where('action', 'like', 'RSBSA No. request: RSBSA No. 14-44-04-001-000999 assigned%')->exists())->toBeTrue();
    ($this->as)('DA_01')->get(route('rsbsa-requests.show', $request))->assertOk()
        ->assertSeeInOrder(['OMAG asks', 'DA assigns', 'RSBSA No. recorded'])->assertDontSee('APCO screens');
});

it('refuses a second request, a farmer who has a number, and steps out of turn', function () {
    ($this->as)('Encoder_03')->post(route('rsbsa-requests.store', $this->pedro));
    ($this->as)('Encoder_03')->post(route('rsbsa-requests.store', $this->pedro))
        ->assertSessionHasErrors(['rsbsa_request' => 'An RSBSA number request for Pedro Reyes is already on its way.']);
    $juan = Beneficiary::where('rsbsa_number', 'RSBSA-0231')->sole();
    ($this->as)('Encoder_03')->post(route('rsbsa-requests.store', $juan))
        ->assertSessionHasErrors(['rsbsa_request' => "{$juan->fullName()} already has RSBSA No. RSBSA-0231."]);

    $request = RsbsaRequest::sole();
    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 0, 'note' => 'Not a resident'])->assertSessionHasNoErrors();
    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 1, 'number' => 'X-1'])
        ->assertSessionHasErrorsIn('workflow', ['workflow' => 'This request was already decided.']);
    ($this->as)('LGU_01')->get('/rsbsa-requests')->assertForbidden();
    ($this->as)('APCO_01')->get('/rsbsa-requests')->assertForbidden();
    ($this->as)('APCO_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 0, 'note' => 'x'])->assertForbidden();
});

it('lets DA deny a request only with a reason', function () {
    ($this->as)('Encoder_03')->post(route('rsbsa-requests.store', $this->pedro));
    $request = RsbsaRequest::sole();

    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 0, 'note' => ''])
        ->assertSessionHasErrorsIn('workflow', ['note' => 'Say why DA denies the request.']);
    ($this->as)('DA_01')->post(route('rsbsa-requests.decide', $request), ['assign' => 0, 'note' => 'Not a resident of Bontoc'])->assertSessionHasNoErrors();
    expect($request->fresh()->status)->toBe('denied')->and($this->pedro->fresh()->rsbsa_number)->toBeNull();
});
