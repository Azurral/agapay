<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Group, Dec 3: the intervention is typed, not chosen; an organization files for many farmers at once (one request
// each); any farmer may ask, even one not in AGAPAY; photos prove the need; OMAG names the program and sends it to
// LGU or DA.

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
    $this->photo = fn () => UploadedFile::fake()->image('field.jpg', 640, 480);
    $this->farmer = fn (string $first, string $last) => Beneficiary::where(['first_name' => $first, 'last_name' => $last])->sole();
});

it('files one request per farmer for an organization, sharing the photos', function () {
    ($this->as)('Encoder_03')->post('/assistance-requests', [
        'requested_item' => 'Vegetable seeds', 'organization' => 'Samoki Farmers Association', 'reason' => 'Rains washed the seedbeds',
        'farmers' => [
            ['beneficiary_id' => ($this->farmer)('Maria', 'Santos')->id, 'quantity' => '2'],
            ['beneficiary_id' => ($this->farmer)('Rosa', 'Mendez')->id, 'quantity' => '3'],
        ],
        'photos' => [($this->photo)()],
    ])->assertSessionHasNoErrors()->assertSessionHas('status', '2 requests filed for Vegetable seeds. OMAG checks them next.');

    $filed = AssistanceRequest::where('requested_item', 'Vegetable seeds')->orderBy('id')->get();
    expect($filed)->toHaveCount(2)
        ->and($filed->pluck('batch')->unique())->toHaveCount(1)
        ->and($filed->pluck('organization')->unique()->all())->toBe(['Samoki Farmers Association'])
        ->and($filed->map(fn ($r) => (float) $r->quantity)->all())->toBe([2.0, 3.0])
        ->and($filed->every(fn ($r) => $r->intervention_id === null && $r->status === AssistanceRequest::PENDING))->toBeTrue()
        ->and($filed->every(fn ($r) => $r->photos()->count() === 1))->toBeTrue()
        ->and($filed[0]->photos()->value('path'))->toBe($filed[1]->photos()->value('path'));
});

it('adds a farmer who is not in AGAPAY yet, with their consent', function () {
    $new = ['first_name' => 'Lito', 'last_name' => 'Fanged', 'birthdate' => '1980-02-03', 'barangay_id' => brgy('Samoki'), 'contact_number' => '09171234567', 'quantity' => '1'];

    ($this->as)('Agritech_02')->post('/assistance-requests', ['requested_item' => 'Hand tractor', 'farmers' => [$new], 'photos' => [($this->photo)()]])
        ->assertSessionHasErrors(['consent' => 'Confirm that the new farmers agreed to have their details kept in AGAPAY.']);

    ($this->as)('Agritech_02')->post('/assistance-requests', ['requested_item' => 'Hand tractor', 'farmers' => [$new], 'photos' => [($this->photo)()], 'consent' => '1'])
        ->assertSessionHasNoErrors()->assertSessionHas('status', 'Request filed for Lito Fanged. OMAG checks it next.');

    $lito = Beneficiary::where(['first_name' => 'Lito', 'last_name' => 'Fanged'])->sole();
    expect($lito)->source->toBe(Beneficiary::SOURCE_REQUEST)->rsbsa_number->toBeNull()->unverifiedReason()->toBeNull()
        ->and(AssistanceRequest::where('beneficiary_id', $lito->id)->sole()->requested_item)->toBe('Hand tractor');

    // Asking again finds the same person instead of a second profile.
    ($this->as)('Agritech_02')->post('/assistance-requests', ['requested_item' => 'Fertilizer', 'farmers' => [$new], 'photos' => [($this->photo)()], 'consent' => '1']);
    expect(Beneficiary::where(['first_name' => 'Lito', 'last_name' => 'Fanged'])->count())->toBe(1);
});

it('checks each new farmer and the farmers on the list', function () {
    $maria = ($this->farmer)('Maria', 'Santos')->id;

    ($this->as)('Encoder_03')->post('/assistance-requests', [
        'requested_item' => 'Seeds', 'consent' => '1', 'photos' => [($this->photo)()],
        'farmers' => [['beneficiary_id' => $maria], ['beneficiary_id' => $maria], ['first_name' => 'Lito']],
    ])->assertSessionHasErrors([
        'farmers.1.beneficiary_id' => 'Maria Santos is on the list twice.',
        'farmers.2.last_name' => "Type the new farmer's last name.",
        'farmers.2.birthdate' => "Enter the new farmer's birthdate.",
        'farmers.2.barangay_id' => "Choose the new farmer's barangay.",
    ]);
    expect(AssistanceRequest::where('requested_item', 'Seeds')->exists())->toBeFalse();
});

it('lets a barangay secretary add new farmers of their own barangay only', function () {
    ($this->as)('Brgy_Samoki_01')->get('/assistance-requests/create')->assertOk()
        ->assertSee('<option value="'.brgy('Samoki').'">Samoki</option>', false)
        ->assertDontSee('<option value="'.brgy('Poblacion').'">Poblacion</option>', false);

    ($this->as)('Brgy_Samoki_01')->post('/assistance-requests', [
        'requested_item' => 'Seeds', 'consent' => '1', 'photos' => [($this->photo)()],
        'farmers' => [['first_name' => 'Lito', 'last_name' => 'Fanged', 'birthdate' => '1980-02-03', 'barangay_id' => brgy('Poblacion')]],
    ])->assertSessionHasErrors(['farmers.0.barangay_id' => 'Add farmers of your own barangay only.']);
    ($this->as)('Brgy_Samoki_01')->post('/assistance-requests', [
        'requested_item' => 'Seeds', 'photos' => [($this->photo)()], 'farmers' => [['beneficiary_id' => Beneficiary::withoutGlobalScopes()->where('barangay_id', '!=', brgy('Samoki'))->value('id')]],
    ])->assertSessionHasErrors(['farmers.0.beneficiary_id' => 'Choose the farmer from the search results.']);   // another barangay's farmer
});

it('lets OMAG name the program for a typed request and send it to LGU or DA', function () {
    ($this->as)('Encoder_03')->post('/assistance-requests', [
        'requested_item' => 'binhi ng palay', 'photos' => [($this->photo)()],
        'farmers' => [['beneficiary_id' => ($this->farmer)('Maria', 'Santos')->id]],
    ])->assertSessionHasNoErrors();
    $request = AssistanceRequest::where('requested_item', 'binhi ng palay')->sole();
    expect($request->intervention_id)->toBeNull()->and($request->itemName())->toBe('binhi ng palay');

    ($this->as)('Agritech_02')->get(route('assistance-requests.show', $request))->assertOk()
        ->assertSee('choose the program for "binhi ng palay"', false)->assertSee('LGU programs')->assertSee('DA programs');
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request))
        ->assertSessionHasErrorsIn('workflow', ['intervention_id' => 'Choose the program for "binhi ng palay" before sending it on.']);

    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request), ['intervention_id' => program('da', 'Certified Rice Seeds')->id])
        ->assertSessionHasNoErrors();
    expect($request->fresh())->status->toBe(AssistanceRequest::WITH_DA)->intervention_id->toBe(program('da', 'Certified Rice Seeds')->id)
        ->requested_item->toBe('binhi ng palay');
});

it('sends a request to LGU when OMAG names an LGU program', function () {
    $request = AssistanceRequest::where('status', AssistanceRequest::PENDING)->firstOrFail();

    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request), ['intervention_id' => program('lgu', 'Municipal Cash Subsidy')->id])
        ->assertSessionHasNoErrors();
    expect($request->fresh())->status->toBe(AssistanceRequest::WITH_LGU);
});

it('shows OMAG the total of requests and of each intervention asked for, before sending', function () {
    $file = fn (string $item, string $first, string $last, string $qty) => ($this->as)('Encoder_03')->post('/assistance-requests',
        requestPayload(($this->farmer)($first, $last)->id, $item, $qty))->assertSessionHasNoErrors();
    AssistanceRequest::where('status', AssistanceRequest::PENDING)->delete();
    $file('Vegetable seeds', 'Maria', 'Santos', '2');
    $file('vegetable  SEEDS', 'Rosa', 'Mendez', '3');
    $file('Hand tractor', 'Maria', 'Santos', '1');

    $page = ($this->as)('Agritech_02')->get('/requests')->assertOk()->assertSee('Overview before sending');
    $html = preg_replace('/\s+/', ' ', $page->getContent());
    expect($html)->toContain('<span class="font-bold">3</span> requests waiting to be sent (2 interventions asked for)')->toMatch('/Vegetable seeds<\/span> <span class="text-center">2<\/span> <span class="text-center">5<\/span>/')
        ->toMatch('/Hand tractor<\/span> <span class="text-center">1<\/span> <span class="text-center">1<\/span>/');

    // Not for offices that do not send requests on.
    ($this->as)('DA_01')->get('/requests')->assertOk()->assertDontSee('Overview before sending');
    ($this->as)('Encoder_03')->get('/requests')->assertDontSee('Overview before sending');
});

it('lets OMAG send every request for the same intervention to one program at once', function () {
    AssistanceRequest::where('status', AssistanceRequest::PENDING)->delete();
    foreach ([['Maria', 'Santos'], ['Rosa', 'Mendez']] as [$first, $last]) {
        ($this->as)('Encoder_03')->post('/assistance-requests', requestPayload(($this->farmer)($first, $last)->id, 'Vegetable seeds'));
    }
    ($this->as)('Encoder_03')->post('/assistance-requests', requestPayload(($this->farmer)('Maria', 'Santos')->id, 'Hand tractor'));

    ($this->as)('Agritech_02')->post(route('assistance-requests.send-group'), ['item' => 'VEGETABLE seeds'])
        ->assertSessionHasErrorsIn('workflow', ['send' => 'Choose the program to send these requests to.']);
    ($this->as)('Encoder_03')->post(route('assistance-requests.send-group'), ['item' => 'Vegetable seeds', 'intervention_id' => program('lgu', 'Emergency Seedlings')->id])
        ->assertForbidden();

    ($this->as)('Agritech_02')->from('/requests')->post(route('assistance-requests.send-group'), ['item' => 'VEGETABLE seeds', 'intervention_id' => program('lgu', 'Emergency Seedlings')->id])
        ->assertRedirect('/requests')->assertSessionHas('status', '2 requests sent to LGU as Emergency Seedlings.');

    $seeds = AssistanceRequest::where('requested_item', 'Vegetable seeds')->get();
    expect($seeds->pluck('status')->unique()->all())->toBe([AssistanceRequest::WITH_LGU])
        ->and($seeds->pluck('intervention_id')->unique()->all())->toBe([program('lgu', 'Emergency Seedlings')->id])
        ->and(AssistanceRequest::where('requested_item', 'Hand tractor')->value('status'))->toBe(AssistanceRequest::PENDING);
});
