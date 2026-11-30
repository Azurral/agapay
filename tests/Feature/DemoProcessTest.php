<?php

use App\Models\AcknowledgmentReceipt;
use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\Disaster;
use App\Models\DistributionCycle;
use App\Models\Intervention;
use App\Models\Role;
use App\Models\User;
use App\Support\TodoList;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Storage;

// Demo copies (panel, Dec 4): each office's account opens to something waiting for it; and a story demo that starts
// with no farmers, from the DA masterlist.

it('puts sample requests and receipts at every step, so each office has something to do', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $this->artisan('agapay:demo-process')->assertFailed();
    $this->artisan('agapay:demo-process --force')->assertSuccessful();

    expect(AssistanceRequest::pluck('status')->unique()->values()->all())->toContain('with_lgu', 'not_available', 'with_da', 'pending')
        ->and(AcknowledgmentReceipt::whereNotNull('omag_signed_at')->count())->toBeGreaterThan(0);
    foreach (['Agritech_02', 'LGU_01', 'APCO_01', 'DA_01'] as $username) {
        expect(TodoList::for(User::where('username', $username)->sole())['total'])->toBeGreaterThan(0, "{$username} has nothing to do");
    }

    $this->artisan('agapay:demo-process --force')->expectsOutputToContain('already set up')->assertSuccessful();
});

it('sets up the story demo: every office account and the reference data, but no farmers', function () {
    $this->artisan('agapay:install --story')->assertSuccessful();

    expect(Beneficiary::count())->toBe(0)
        ->and(User::pluck('username')->all())->toContain('Admin_01', 'Encoder_03', 'DA_01', 'APCO_01', 'LGU_01', 'Brgy_Samoki_01')
        ->and(Role::count())->toBe(8)
        // No shortcuts: the claiming cycle and the crisis are made during the demo.
        ->and(DistributionCycle::count())->toBe(0)
        ->and(Disaster::count())->toBe(0)
        ->and(Intervention::where('kind', Intervention::KIND_CASH)->pluck('name')->sort()->values()->all())->toBe(['Municipal Cash Subsidy', 'PAFF', 'RFFA']);

    // Every page of the story opens on the empty copy.
    $this->actingAs(User::where('username', 'Admin_01')->first());
    foreach (['/', '/claiming', '/distribution-cycles', '/damage-reports', '/assistance-requests/create', '/receipts', '/how-it-works'] as $page) {
        $this->get($page)->assertOk();
    }
});
