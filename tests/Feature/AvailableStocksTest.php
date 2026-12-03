<?php

use App\Models\AssistanceRequest;
use App\Models\InventoryItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

// Group, Dec 3: Available Stocks for DA (its programs), LGU (its programs) and OMAG (both); the Home tile of pending
// requests opens the request itself.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
});

it('shows OMAG the stocks of both DA and LGU programs', function () {
    ($this->as)('Admin_01')->get('/stocks')->assertOk()
        ->assertSeeInOrder(['DA programs', 'Certified Rice Seeds', 'LGU programs', 'Emergency Seedlings'])
        ->assertSee('Municipal Cash Subsidy')->assertSee('Cash or service (no stock)');
});

it('shows DA its own programs only, and LGU its own', function () {
    ($this->as)('DA_01')->get('/stocks')->assertOk()->assertSee('DA programs')->assertDontSee('LGU programs')
        ->assertSee('Certified Rice Seeds')->assertDontSee('Municipal Cash Subsidy');
    ($this->as)('LGU_01')->get('/stocks')->assertOk()->assertSee('LGU programs')->assertDontSee('DA programs')
        ->assertSee('Municipal Cash Subsidy');
});

it('shows the balance the inventory has', function () {
    $item = program('da', 'Certified Rice Seeds')->inventoryItem()->withStock()->sole();

    ($this->as)('DA_01')->get('/stocks')->assertSee(InventoryItem::quantity($item->balance()).' '.$item->pluralUnit($item->balance()));
});

it('keeps the stocks away from APCO and the barangay', function (string $username) {
    ($this->as)($username)->get('/stocks')->assertForbidden();
})->with(['APCO_01', 'Brgy_Samoki_01']);

it('opens the one request waiting for LGU straight from the Home tile', function () {
    AssistanceRequest::where('status', AssistanceRequest::WITH_LGU)->update(['status' => AssistanceRequest::DENIED]);
    $one = AssistanceRequest::whereHas('intervention', fn ($q) => $q->where('source', 'lgu'))->firstOrFail();
    $one->forceFill(['status' => AssistanceRequest::WITH_LGU])->saveQuietly();

    $html = ($this->as)('LGU_01')->get('/dashboard')->assertOk()->getContent();
    expect(preg_replace('/\s+/', ' ', $html))->toContain('<a href="'.route('assistance-requests.show', $one).'" data-dash-tile="dash-requests"');
});

it('opens the list of requests waiting for the office when there are several', function () {
    $html = ($this->as)('Admin_01')->get('/dashboard')->assertOk()->getContent();
    expect(preg_replace('/\s+/', ' ', $html))->toContain('<a href="'.route('assistance-requests.index').'" data-dash-tile="dash-requests"');
});
