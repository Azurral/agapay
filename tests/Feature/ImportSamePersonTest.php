<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\User;
use App\Services\MasterlistCheck;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

// Group, Dec 3: "I added Mateo Fagyan, DA uploads a list with Mateo Fagyan, and the system reads them as different
// persons." A farmer OMAG added by hand is the same person on DA's list.

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::where('username', 'Admin_01')->sole());
    $this->post('/beneficiaries', validRegistration([
        'first_name' => 'Mateo', 'middle_name' => 'Cayat', 'last_name' => 'Fagyan', 'birthdate' => '1979-03-12', 'barangay_id' => brgy('Samoki'),
    ]))->assertSessionHasNoErrors();
    $this->mateo = Beneficiary::where('last_name', 'Fagyan')->sole();
    $this->da = User::where('username', 'DA_01')->sole();
    $this->stage = function (array $rows): ImportRow {
        $this->actingAs($this->da)->post('/import', ['file' => spreadsheet($rows)])->assertSessionHasNoErrors();

        return ImportBatch::latest('id')->firstOrFail()->rows()->sole();
    };
});

it('gives the farmer added by hand the RSBSA No. on DA\'s Final List (no birthdate)', function () {
    $row = ($this->stage)([
        ['NO', 'SYSTEM GENERATED RSBSA NUMBER', 'LAST NAME', 'FIRST NAME', 'MIDDLE NAME', 'BARANGAY'],
        [1, '14-44-02-001-000777', 'FAGYAN', 'MATEO', '', 'SAMOKI'],
    ]);
    expect($row->status)->toBe(ImportRow::UPDATE);

    $this->post(route('import.confirm', $row->batch), ['consent' => '1']);
    expect($this->mateo->fresh()->rsbsa_number)->toBe('14-44-02-001-000777')
        ->and(Beneficiary::where('last_name', 'Fagyan')->count())->toBe(1);
});

it('knows the farmer added by hand on a list with birthdates, written another way', function (string $name, string $barangay) {
    $row = ($this->stage)([['Name', 'Birthdate', 'Barangay'], [$name, '1979-03-12', $barangay]]);

    expect($row->status)->toBe(ImportRow::DUPLICATE)->and($row->issues)->toBe(['Already in AGAPAY']);
})->with([
    'capitals and spaces' => ['MATEO   FAGYAN', 'SAMOKI'],
    'surname first' => ['Fagyan, Mateo C.', 'Samoki'],
    'with the middle name' => ['Mateo Cayat Fagyan', 'Samoki'],
    'another barangay on DA\'s list' => ['Mateo Fagyan', 'Poblacion'],
]);

it('shows the farmer added by hand as on DA\'s Final List before confirming', function () {
    $this->actingAs(User::where('username', 'Encoder_03')->sole())->post('/assistance-requests', [
        'beneficiary_id' => $this->mateo->id, 'intervention_id' => program('lgu', 'Emergency Seedlings')->id, 'quantity' => '1', 'reason' => 'Planting',
    ])->assertSessionHasNoErrors();
    $request = AssistanceRequest::latest('id')->firstOrFail();
    $request->forceFill(['status' => AssistanceRequest::WITH_DA])->saveQuietly();   // LGU had none; OMAG asked DA

    $row = ($this->stage)([['NO', 'SYSTEM GENERATED RSBSA NUMBER', 'LAST NAME', 'FIRST NAME', 'BARANGAY'], [1, '14-44-02-001-000777', 'Fagyan', 'Mateo', 'Samoki']]);
    $preview = app(MasterlistCheck::class)->preview($row->batch, $this->da);

    expect($preview['listed']->pluck('id')->all())->toContain($request->id)
        ->and($preview['missing']->pluck('id')->all())->not->toContain($request->id);
});
