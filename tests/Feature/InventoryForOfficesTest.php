<?php

use App\Models\InventoryItem;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

// Group, Dec 4: DA records its stock in the inventory; the barangays and all of OMAG update it too.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
});

it('lets DA, the barangays and OMAG record stock in the inventory', function (string $username) {
    $rice = InventoryItem::where('name', 'Certified Rice Seeds')->sole();
    $before = $rice->balance();

    ($this->as)($username)->get('/inventory')->assertOk()->assertSee('+ Record Movement')
        ->assertSee('href="'.route('inventory.index').'"', false);   // in the menu
    ($this->as)($username)->from('/inventory')->post('/inventory/movements', [
        'inventory_item_id' => $rice->id, 'direction' => 'in', 'quantity' => '40', 'movement_date' => today()->toDateString(), 'notes' => 'Delivery',
    ])->assertSessionHasNoErrors()->assertSessionHas('status', '+40 sacks · Certified Rice Seeds recorded.');

    expect($rice->balance())->toBe($before + 40);
})->with(['DA_01', 'Brgy_Samoki_01', 'Agritech_02', 'Encoder_03', 'Admin_01']);

it('keeps the inventory closed to APCO and LGU', function (string $username) {
    ($this->as)($username)->get('/inventory')->assertForbidden();
    ($this->as)($username)->post('/inventory/movements', ['inventory_item_id' => InventoryItem::value('id'), 'direction' => 'in', 'quantity' => '1'])
        ->assertForbidden();
})->with(['APCO_01', 'LGU_01']);

it('grants the inventory to DA, the barangays and the Agri Tech on a database from before Dec 4', function () {
    $inventory = Permission::whereIn('slug', ['inventory.view', 'inventory.manage'])->pluck('id');
    $offices = Role::whereIn('slug', [Role::DA, Role::BARANGAY, Role::AGRITECH])->get();
    $offices->each(fn (Role $role) => $role->permissions()->detach($inventory));

    (include database_path('migrations/2026_12_04_000001_inventory_for_offices.php'))->up();

    $offices->each(fn (Role $role) => expect($role->permissions()->whereIn('permissions.id', $inventory)->count())->toBe(2));
    expect(Role::where('slug', Role::APCO)->sole()->permissions()->whereIn('permissions.id', $inventory)->count())->toBe(0);
});
