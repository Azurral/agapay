<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// DA's "Final List of Beneficiaries" (the manuscript's format, and AGAPAY's own DA-format export) has title rows and
// RSBSA numbers but no birthdate column (group, Dec 2: "the system cannot read the sheet").

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::where('username', 'DA_01')->sole());
});

function daFinalList(array $people): array
{
    return [
        ['Department of Agriculture - Cordillera Administrative Region'],
        ['Final List of Beneficiaries'],
        ['Certified Rice Seeds'],
        ['2026-Q4 Claiming'],
        ['Province of Mountain Province'],
        [],
        ['NO', 'SYSTEM GENERATED RSBSA NUMBER', 'LAST NAME', 'FIRST NAME', 'MIDDLE NAME', 'SUFFIX AND EXTENSION', 'BARANGAY', 'MUNICIPALITY', 'AREA TO BE PLANTED', 'QUANTITY (SACK)'],
        ...array_map(fn (array $p, int $i) => [$i + 1, ...$p], $people, array_keys($people)),
    ];
}

it('reads DA\'s Final List of Beneficiaries, which has no birthdate column', function () {
    $this->post('/import', ['file' => spreadsheet(daFinalList([
        ['RSBSA-0233', 'DELA CRUZ', 'ANA', '', '', 'POBLACION', 'BONTOC', '0.50', '1'],
        ['RSBSA-9999', 'Talawec', 'Ben', '', '', 'SAMOKI', 'BONTOC', '1.00', '2'],
    ]))])->assertSessionHasNoErrors();

    $rows = ImportBatch::latest('id')->firstOrFail()->rows()->orderBy('row_number')->get();
    expect($rows[0])->status->toBe(ImportRow::DUPLICATE)
        ->and($rows[0]->issues)->toBe(['Already in AGAPAY'])
        ->and($rows[1])->status->toBe(ImportRow::UNREADABLE)
        ->and($rows[1]->issues[0])->toContain('Not in AGAPAY yet')->toContain('Add Beneficiary');
});

it('reads AGAPAY\'s own DA-format export back', function () {
    $this->post('/import', ['file' => new UploadedFile(base_path('defense/forms/3-Final-List-of-Beneficiaries.xlsx'), 'final.xlsx', null, null, true)])
        ->assertSessionHasNoErrors();

    expect(ImportBatch::latest('id')->firstOrFail()->rows()->where('status', ImportRow::DUPLICATE)->count())->toBeGreaterThan(0);
})->skip(fn () => ! file_exists(base_path('defense/forms/3-Final-List-of-Beneficiaries.xlsx')), 'sample form not on this machine');

it('lets DA\'s Final List decide the requests waiting at DA by RSBSA No.', function () {
    $ana = Beneficiary::where(['first_name' => 'Ana', 'last_name' => 'Dela Cruz'])->sole();
    $this->actingAs(User::where('username', 'Encoder_03')->sole())->post('/assistance-requests', [
        'beneficiary_id' => $ana->id, 'intervention_id' => program('da', 'Certified Rice Seeds')->id, 'quantity' => '1', 'reason' => 'Planting',
    ]);
    $request = AssistanceRequest::latest('id')->firstOrFail();
    $this->actingAs(User::where('username', 'Agritech_02')->sole())->post(route('assistance-requests.forward', $request));

    $this->actingAs(User::where('username', 'DA_01')->sole())
        ->post('/import', ['file' => spreadsheet(daFinalList([['RSBSA-0233', 'Dela Cruz', 'Ana', '', '', 'POBLACION', 'BONTOC', '0.50', '1']]))]);
    $this->post(route('import.confirm', ImportBatch::latest('id')->firstOrFail()), ['consent' => '1']);

    expect($request->fresh()->status)->toBe(AssistanceRequest::APPROVED);
});

it('still needs a birthdate when the sheet has no RSBSA numbers, and names what is missing', function () {
    $this->from('/import')->post('/import', ['file' => spreadsheet([['Name', 'Barangay'], ['Pablo Ramos', 'Poblacion']])])
        ->assertSessionHasErrors(['file' => 'The sheet needs Name (or First Name and Last Name), Birthdate and Barangay columns (or RSBSA No. instead of Birthdate). Missing: Birthdate. Found: Name, Barangay.']);
});
