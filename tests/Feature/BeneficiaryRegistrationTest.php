<?php

use App\Http\Controllers\BeneficiaryRegistrationController;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\BarangaySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    $this->seed(BarangaySeeder::class);
});

it('shows the add beneficiary form to encoders and admins, without the RSBSA workflow', function (string $role) {
    $this->actingAs(userWithRole($role))->get('/beneficiaries/create')->assertOk()
        ->assertSee('ADD BENEFICIARY')
        ->assertSeeInOrder(['Surname', 'First Name', 'Middle Name', 'Date of Birth', 'RSBSA Number', 'Add Beneficiary'])
        ->assertDontSee('OMAG validation')
        ->assertDontSee('Pending RSBSA');
})->with([Role::ADMIN, Role::ENCODER]);

it('hides the form from users who cannot register beneficiaries', function () {
    $this->actingAs(userWithRole(Role::AGRITECH))->get('/beneficiaries/create')->assertForbidden();

    $encoder = userWithRole(Role::ENCODER);
    $encoder->role->permissions()->detach(Permission::where('slug', 'rsbsa.register')->value('id'));
    $this->actingAs($encoder->fresh())->get('/beneficiaries/create')->assertForbidden();
});

it('adds a beneficiary straight away, with N/A for a missing RSBSA number', function () {
    $encoder = userWithRole(Role::ENCODER);

    $response = $this->actingAs($encoder)->post('/beneficiaries', validRegistration());

    $beneficiary = Beneficiary::sole();
    $response->assertRedirect(route('beneficiaries.show', $beneficiary))
        ->assertSessionHas('status', "Juan Abenoja Dela Cruz was added and is waiting for the Administrator's approval.");
    expect($beneficiary->rsbsa_status)->toBe(Beneficiary::RSBSA_REGISTERED)
        ->and($beneficiary->rsbsaDisplay())->toBe('N/A')
        ->and($beneficiary->created_by)->toBe($encoder->id)
        ->and($beneficiary->source)->toBe(Beneficiary::SOURCE_MANUAL)
        ->and(AuditLog::where('action', 'Added Beneficiary Profile')->where('record_label', 'Juan Abenoja Dela Cruz (N/A)')->exists())->toBeTrue();
});

it('records an RSBSA number given on the form', function () {
    $this->actingAs(userWithRole(Role::ENCODER))->post('/beneficiaries', validRegistration(['rsbsa_number' => ' rsbsa-0777 ']));

    expect(Beneficiary::sole()->rsbsa_number)->toBe('RSBSA-0777');
});

it('refuses an RSBSA number another profile already has', function () {
    Beneficiary::factory()->create(['rsbsa_number' => 'RSBSA-0777']);

    $this->actingAs(userWithRole(Role::ENCODER))->post('/beneficiaries', validRegistration(['rsbsa_number' => 'rsbsa-0777']))
        ->assertSessionHasErrors(['rsbsa_number' => 'RSBSA number rsbsa-0777 is already assigned to another beneficiary.']);

    expect(Beneficiary::count())->toBe(1);
});

it('refuses applicants under 18 and future birthdates', function (string $birthdate) {
    $this->actingAs(userWithRole(Role::ENCODER))->post('/beneficiaries', validRegistration(['birthdate' => $birthdate]))
        ->assertSessionHasErrors(['birthdate' => 'Applicant must be at least 18 years old.']);

    expect(Beneficiary::count())->toBe(0);
})->with([
    'age 17' => fn () => now()->subYears(17)->toDateString(),
    'future' => fn () => now()->addDay()->toDateString(),
]);

it('refuses a duplicate applicant ignoring case and spaces', function () {
    $encoder = userWithRole(Role::ENCODER);
    $this->actingAs($encoder)->post('/beneficiaries', validRegistration());

    $this->actingAs($encoder)->post('/beneficiaries', validRegistration(['first_name' => ' JUAN ', 'last_name' => 'dela cruz']))
        ->assertSessionHasErrors(['first_name' => 'This person is already registered.']);

    expect(Beneficiary::count())->toBe(1);
});

it('validates the contact number format', function () {
    $encoder = userWithRole(Role::ENCODER);

    $this->actingAs($encoder)->post('/beneficiaries', validRegistration(['contact_number' => '12345']))
        ->assertSessionHasErrors(['contact_number' => 'Use the format 09XX-XXX-XXXX.']);

    $this->actingAs($encoder)->post('/beneficiaries', validRegistration(['contact_number' => '09171234567']))
        ->assertSessionHasNoErrors();
});

it('only lets rsbsa.register holders submit', function () {
    $this->actingAs(userWithRole(Role::AGRITECH))->post('/beneficiaries', validRegistration())->assertForbidden();
});

it('disables the submit button while the form is being sent', function () {
    $this->actingAs(userWithRole(Role::ENCODER))->get('/beneficiaries/create')
        ->assertSee('x-on:submit="busy = true"', false)
        ->assertSee(':disabled="busy"', false);
});

it('refuses a registration while the same person is already being saved', function () {
    $data = validRegistration();
    $key = BeneficiaryRegistrationController::lockKey($data['first_name'], $data['last_name'], $data['birthdate'], (int) $data['barangay_id']);
    $lock = Cache::lock($key, 10);
    $lock->get();

    $this->actingAs(userWithRole(Role::ENCODER))->post('/beneficiaries', $data)
        ->assertSessionHasErrors(['first_name' => 'This person is already registered.']);
    expect(Beneficiary::count())->toBe(0);

    $lock->release();
});

it('has no RSBSA workflow routes left', function () {
    expect(Route::has('rsbsa.register'))->toBeFalse()
        ->and(Route::has('rsbsa.transition'))->toBeFalse()
        ->and(Permission::where('slug', 'rsbsa.process')->exists())->toBeFalse();
});

it('needs the proof of land ownership itself once its kind is picked, and keeps it private', function () {
    Storage::fake('local');
    $this->actingAs(userWithRole(Role::ENCODER))->get('/beneficiaries/create')->assertOk()->assertSee('Upload the Proof of Land Ownership (photo or scan)');

    $this->post('/beneficiaries', validRegistration(['ownership_document' => 'title']))
        ->assertSessionHasErrors(['ownership_proof' => 'Upload a photo or scan of the proof of land ownership you chose (JPG, PNG or PDF).']);
    $this->post('/beneficiaries', validRegistration(['ownership_document' => 'title', 'ownership_proof' => UploadedFile::fake()->create('title.docx', 20)]))
        ->assertSessionHasErrors(['ownership_proof' => 'Upload the proof of land ownership as a JPG, PNG or PDF.']);
    expect(Beneficiary::count())->toBe(0);

    // No proof picked: nothing to upload.
    $this->post('/beneficiaries', validRegistration(['first_name' => 'Pedro']))->assertSessionHasNoErrors();
    expect(Beneficiary::latest('id')->first()->ownership_proof)->toBeNull();

    $this->post('/beneficiaries', validRegistration(['ownership_document' => 'title', 'ownership_proof' => UploadedFile::fake()->create('title.pdf', 200, 'application/pdf')]))
        ->assertSessionHasNoErrors();
    $juan = Beneficiary::latest('id')->first();
    expect($juan->ownership_proof)->toStartWith('land-proofs/');
    Storage::disk('local')->assertExists($juan->ownership_proof);

    $this->actingAs(userWithRole(Role::ADMIN))->get('/beneficiaries/approvals')->assertSee(route('beneficiaries.ownership-proof', $juan), false);
    $this->get(route('beneficiaries.show', $juan))->assertSee('View the proof of land ownership');
    $this->get(route('beneficiaries.ownership-proof', $juan))->assertOk();
    auth()->logout();
    $this->get(route('beneficiaries.ownership-proof', $juan))->assertRedirect('/login');
});

it('follows the RSBSA Enrollment Form: its parts in order, and keeps the form\'s extra answers', function () {
    $this->actingAs(userWithRole(Role::ENCODER))->get('/beneficiaries/create')->assertOk()
        ->assertSeeInOrder(['Part 1: Personal Information', 'Surname', 'First Name', 'Middle Name', 'Extension Name', 'Sex', 'Date of Birth', 'Place of Birth',
            'Permanent Address', 'Mother&#039;s Maiden Name', 'Civil Status', 'Religion', 'Highest Formal Education', 'RSBSA Number', '4Ps Beneficiary',
            'Part 2: Livelihood Profile', 'Farmer', 'Agri-Youth', 'Part 3: Farm Parcel Information', 'Total Parcel Area', 'Farm Type',
            'Agrarian Reform Beneficiary (ARB)', 'Proof of Land Ownership', 'Proof of Identity', 'Part 4: Consent Declaration'], false);

    $this->post('/beneficiaries', validRegistration([
        'name_extension' => 'Jr.', 'sex' => 'M', 'place_of_birth' => 'Bontoc', 'civil_status' => 'married', 'spouse_name' => 'Maria Dela Cruz',
        'religion' => 'christianity', 'education' => 'college', 'is_pwd' => '0', 'is_4ps' => '1', 'is_ip' => '1', 'ip_group' => 'Bontoc',
        'livelihood' => 'farmer', 'farm_type' => 'rainfed_upland', 'is_organic' => '0', 'is_arb' => '1', 'tenure' => 'registered_owner',
        'ownership_document' => 'tax_declaration', 'ownership_proof' => idPhoto('tax-declaration.jpg'),
    ]))->assertSessionHasNoErrors();

    $juan = Beneficiary::latest('id')->firstOrFail();
    expect($juan)->sex->toBe('M')->civil_status->toBe('married')->is_4ps->toBeTrue()->is_pwd->toBeFalse()->is_arb->toBeTrue()
        ->farm_type->toBe('rainfed_upland')->tenure->toBe('registered_owner')
        ->and($juan->fullName())->toBe('Juan Abenoja Dela Cruz Jr.');

    $this->post('/beneficiaries', validRegistration(['first_name' => 'Pedro', 'sex' => 'X', 'farm_type' => 'swamp']))
        ->assertSessionHasErrors(['sex' => 'Choose Male or Female.', 'farm_type' => 'Choose a farm type from the list.']);
});

it('prints the profile in the RSBSA Enrollment Form layout', function () {
    $this->actingAs(userWithRole(Role::ENCODER))->post('/beneficiaries', validRegistration(['sex' => 'F', 'livelihood' => 'farmer', 'is_arb' => '1']));
    $farmer = Beneficiary::latest('id')->firstOrFail();

    $this->get(route('beneficiaries.show', $farmer))->assertSee(route('beneficiaries.rsbsa-form', $farmer), false);
    $this->get(route('beneficiaries.rsbsa-form', $farmer))->assertOk()->assertHeader('content-type', 'application/pdf');
    $html = view('beneficiaries.rsbsa-form', ['beneficiary' => $farmer])->render();
    expect($html)->toContain('RSBSA Enrollment Form')->toContain('PART 1: PERSONAL INFORMATION')->toContain('PART 3: FARM PARCEL INFORMATION')
        ->toContain('☒ Female')->toContain('☐ Male')->toContain('Republic of the Philippines');
});
