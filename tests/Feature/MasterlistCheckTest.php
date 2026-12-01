<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\ImportBatch;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

// DA's masterlist decides the requests waiting at DA (group, Dec 2): a farmer on the list is approved, one who is not is
// denied with the reason. Matched by RSBSA No., else by full name and birthdate.

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
    $this->atDa = function (string $first, string $last): AssistanceRequest {
        ($this->as)('Encoder_03')->post('/assistance-requests', [
            'beneficiary_id' => Beneficiary::where(['first_name' => $first, 'last_name' => $last])->value('id'),
            'intervention_id' => program('da', 'Certified Rice Seeds')->id, 'quantity' => '1', 'reason' => 'Planting season',
        ])->assertSessionHasNoErrors();
        $request = AssistanceRequest::latest('id')->firstOrFail();
        ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request))->assertSessionHasNoErrors();
        expect($request->fresh()->status)->toBe(AssistanceRequest::WITH_DA);

        return $request;
    };
    $this->upload = function (array $rows): ImportBatch {
        ($this->as)('DA_01')->post('/import', ['file' => spreadsheet($rows)])->assertSessionHasNoErrors();

        return ImportBatch::latest('id')->firstOrFail();
    };
});

it('lets DA upload its masterlist', function () {
    ($this->as)('DA_01')->get('/import')->assertOk();
});

it('approves the requests at DA whose farmer is on the masterlist and denies the rest', function () {
    $ana = Beneficiary::where(['first_name' => 'Ana', 'last_name' => 'Dela Cruz'])->sole();
    $listed = ($this->atDa)('Ana', 'Dela Cruz');
    $missing = ($this->atDa)('Juan', 'Dela Cruz');
    $atOmag = AssistanceRequest::where('status', AssistanceRequest::PENDING)->firstOrFail();

    $batch = ($this->upload)([
        ['Name', 'Birthdate', 'Barangay', 'RSBSA No.'],
        ['Ana Dela Cruz', $ana->birthdate->toDateString(), 'Poblacion', null],   // no RSBSA No. on the list: name + birthdate
        ['Pablo Ramos', '1980-05-10', 'Poblacion', 'RSBSA-0901'],
    ]);

    ($this->as)('DA_01')->get(route('import.index', ['batch' => $batch]))
        ->assertSee('Confirming also decides the requests waiting at DA')
        ->assertSee('Ana Dela Cruz')->assertSee('Juan Dela Cruz');

    ($this->as)('DA_01')->post(route('import.confirm', $batch), ['consent' => '1'])
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'on the masterlist: approved')
            && str_contains($status, 'not on it: denied'));

    expect($listed->fresh())->status->toBe(AssistanceRequest::APPROVED)->decision_note->toContain('On DA\'s masterlist')
        ->and($listed->fresh()->record)->not->toBeNull()
        ->and($missing->fresh())->status->toBe(AssistanceRequest::DENIED)->decision_note->toContain('Not on DA\'s masterlist')
        ->and($atOmag->fresh()->status)->toBe(AssistanceRequest::PENDING)   // not DA's turn yet: left alone
        ->and($listed->steps()->pluck('action')->last())->toBe('approved');
});

it('matches by RSBSA No. even when the name is written differently', function () {
    $ana = ($this->atDa)('Ana', 'Dela Cruz');

    $batch = ($this->upload)([
        ['Name', 'Birthdate', 'Barangay', 'RSBSA No.'],
        ['A. D. Cruz', '1990-01-01', 'Poblacion', ' rsbsa-0233 '],
    ]);
    ($this->as)('DA_01')->post(route('import.confirm', $batch), ['consent' => '1']);

    expect($ana->fresh()->status)->toBe(AssistanceRequest::APPROVED);
});

it('matches a name written in capitals with extra spaces', function () {
    $ana = Beneficiary::where(['first_name' => 'Ana', 'last_name' => 'Dela Cruz'])->sole();
    $request = ($this->atDa)('Ana', 'Dela Cruz');

    $batch = ($this->upload)([['Name', 'Birthdate', 'Barangay'], ['ANA  DELA   CRUZ', $ana->birthdate->toDateString(), 'Poblacion']]);
    ($this->as)('DA_01')->post(route('import.confirm', $batch), ['consent' => '1']);

    expect($request->fresh()->status)->toBe(AssistanceRequest::APPROVED);
});

it('only decides requests when DA uploads, not when OMAG does', function () {
    $request = ($this->atDa)('Juan', 'Dela Cruz');
    ($this->as)('Admin_01')->post('/import', ['file' => spreadsheet([['Name', 'Birthdate', 'Barangay'], ['Pablo Ramos', '1980-05-10', 'Poblacion']])]);
    ($this->as)('Admin_01')->post(route('import.confirm', ImportBatch::latest('id')->firstOrFail()), ['consent' => '1']);

    expect($request->fresh()->status)->toBe(AssistanceRequest::WITH_DA);
});

it('leaves a listed request at DA when it cannot be given, and says why', function () {
    $request = ($this->atDa)('Juan', 'Dela Cruz');
    // The sample data already gives Juan this program this cycle (one record per program and cycle).
    $birthdate = Beneficiary::where('rsbsa_number', 'RSBSA-0231')->value('birthdate')->toDateString();

    $batch = ($this->upload)([['Name', 'Birthdate', 'Barangay', 'RSBSA No.'], ['Juan Dela Cruz', $birthdate, 'Poblacion', 'RSBSA-0231']]);
    ($this->as)('DA_01')->post(route('import.confirm', $batch), ['consent' => '1'])
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'left for DA'));

    expect($request->fresh()->status)->toBe(AssistanceRequest::WITH_DA);
});
