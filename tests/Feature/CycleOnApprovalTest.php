<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\DistributionCycle;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Storage;

// Group, Dec 3: on the empty story copy LGU approved a request and got "Add a distribution cycle first", which LGU
// cannot do. The quarter's claiming cycle is opened by itself; OMAG sets its date and venue later.

beforeEach(function () {
    Storage::fake('local');
    $this->seed([ReferenceDataSeeder::class, UserSeeder::class]);   // the story copy: no farmers, no cycles
    expect(DistributionCycle::exists())->toBeFalse();
});

it('opens the quarter\'s claiming cycle itself when LGU approves before OMAG has set one', function () {
    $this->actingAs(User::where('username', 'Admin_01')->sole())
        ->post('/beneficiaries', validRegistration(['first_name' => 'Carmen', 'last_name' => 'Ayang-ang', 'barangay_id' => brgy('Samoki')]))
        ->assertSessionHasNoErrors();
    $farmer = Beneficiary::sole();
    $this->post('/assistance-requests', [
        'beneficiary_id' => $farmer->id, 'intervention_id' => program('lgu', 'Complete Fertilizer')->id, 'quantity' => '5', 'reason' => 'drought',
    ])->assertSessionHasNoErrors();
    $request = AssistanceRequest::sole();
    $this->actingAs(User::where('username', 'Agritech_02')->sole())->post(route('assistance-requests.forward', $request))->assertSessionHasNoErrors();

    $this->actingAs(User::where('username', 'LGU_01')->sole())->post(route('assistance-requests.lgu', $request), ['available' => 1])
        ->assertSessionHasNoErrors();

    $cycle = DistributionCycle::sole();
    expect($request->fresh()->status)->toBe(AssistanceRequest::APPROVED)
        ->and($request->fresh()->record->distribution_cycle_id)->toBe($cycle->id)
        ->and($cycle->code)->toBe(now()->year.'-Q'.now()->quarter)
        ->and($cycle->status)->toBe(DistributionCycle::STATUS_SCHEDULED)
        ->and($cycle->schedule_date)->toBeNull();
});
