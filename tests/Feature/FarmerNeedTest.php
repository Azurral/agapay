<?php

use App\Models\FarmerNeed;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Maatwebsite\Excel\Facades\Excel;

// Farmer Needs Survey (Canva "OMAG > DA workflow"): OMAG records the farmers' needs; the totals feed the planning workshop.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
});

it('lets OMAG record needs and sums them per need and per barangay', function () {
    $entry = fn (array $o) => ['year' => 2027, 'surveyed_on' => today()->toDateString(), 'barangay_id' => brgy('Samoki'), 'source' => 'survey', ...$o];
    ($this->as)('Encoder_03')->post('/farmer-needs', $entry(['need' => 'Certified Rice Seeds', 'quantity' => 20]))
        ->assertSessionHas('status', 'Need recorded: Certified Rice Seeds.');
    // Typed differently, still the same need.
    ($this->as)('Encoder_03')->post('/farmer-needs', $entry(['need' => 'certified  rice seeds', 'quantity' => 10, 'barangay_id' => brgy('Poblacion')]));
    ($this->as)('Encoder_03')->post('/farmer-needs', $entry(['need' => 'Hand tractor', 'source' => 'barangay_meeting']));
    ($this->as)('Encoder_03')->post('/farmer-needs', $entry(['need' => '']))
        ->assertSessionHasErrors(['need' => 'Write what the farmers need.']);

    expect(FarmerNeed::count())->toBe(3)->and(FarmerNeed::whereNotNull('intervention_id')->count())->toBe(0);
    ($this->as)('Encoder_03')->get('/farmer-needs?year=2027')->assertOk()
        ->assertSeeInOrder(['Farmer Needs Survey 2027', 'Most needed', 'Certified Rice Seeds', '2', '2', '30', 'Hand tractor'])
        ->assertSeeInOrder(['By barangay', 'Samoki', '2', 'Certified Rice Seeds']);
});

it('asks only what the farmers need, with no program to choose (group, Dec 3)', function () {
    ($this->as)('Encoder_03')->get('/farmer-needs')->assertOk()->assertSee('What they need')
        ->assertDontSee('Program needed')->assertDontSee('name="intervention_id"', false);
    ($this->as)('Encoder_03')->post('/farmer-needs', ['year' => 2027, 'surveyed_on' => today()->toDateString(), 'barangay_id' => brgy('Samoki'),
        'source' => 'survey', 'need' => 'Seedlings', 'intervention_id' => program('da', 'Certified Rice Seeds')->id])->assertSessionHasNoErrors();
    expect(FarmerNeed::sole()->intervention_id)->toBeNull();
});

it('shows LGU and DA the survey without letting them record or export, and keeps it away from APCO', function () {
    ($this->as)('LGU_01')->get('/farmer-needs')->assertOk()->assertDontSee('Record a need')->assertDontSee('Export as .xlsx');
    ($this->as)('LGU_01')->post('/farmer-needs', ['year' => 2027])->assertForbidden();
    ($this->as)('LGU_01')->get('/farmer-needs/export?year=2027')->assertForbidden();   // only OMAG exports
    // Group, Dec 3: DA sees the survey too.
    ($this->as)('DA_01')->get('/farmer-needs')->assertOk()->assertDontSee('Record a need');
    ($this->as)('DA_01')->post('/farmer-needs', ['year' => 2027])->assertForbidden();
    ($this->as)('APCO_01')->get('/farmer-needs')->assertForbidden();
});

it('exports the year with the government header', function () {
    Excel::fake();
    ($this->as)('Admin_01')->get('/farmer-needs/export?year=2027')->assertOk();
    Excel::assertDownloaded('Farmer-Needs-Survey-2027.xlsx');
});
