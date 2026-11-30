<?php

use App\Models\AssistanceRequest;
use App\Models\Beneficiary;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

// Each account sees what waits for it (panel, Dec 4): the To do list on Home, the bell, and How it works.

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $username) => $this->actingAs(User::where('username', $username)->sole());
});

it("lists the requests at the account's office first on Home, with what to do", function () {
    $pending = AssistanceRequest::where('status', 'pending')->count();

    ($this->as)('Agritech_02')->get('/dashboard')->assertOk()
        ->assertSeeInOrder(['To do', 'Request', 'Check and send on', 'Overview']);
    ($this->as)('LGU_01')->get('/dashboard')->assertOk()->assertSee('Nothing is waiting for you.');

    $request = AssistanceRequest::where('status', 'pending')->whereHas('intervention', fn ($q) => $q->where('source', 'lgu'))->firstOrFail();
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));
    ($this->as)('LGU_01')->get('/dashboard')->assertOk()
        ->assertSee($request->auditRecordLabel())->assertSee('Confirm if LGU has it')->assertSee(route('assistance-requests.show', $request), false);
    expect($pending)->toBeGreaterThan(0);
});

it("shows the Administrator's approvals in the To do list", function () {
    Beneficiary::query()->firstOrFail()->forceFill(['verification_status' => Beneficiary::VERIFICATION_PENDING])->saveQuietly();

    ($this->as)('Admin_01')->get('/dashboard')->assertSee('1 walk-in registration')->assertSee('Approve or reject');
});

it('rings the bell for the next office and opens the request from it', function () {
    $request = AssistanceRequest::where('status', 'pending')->whereHas('intervention', fn ($q) => $q->where('source', 'lgu'))->firstOrFail();
    ($this->as)('Agritech_02')->post(route('assistance-requests.forward', $request));

    $lgu = User::where('username', 'LGU_01')->sole();
    $note = $lgu->unreadNotifications()->firstOrFail();
    ($this->as)('LGU_01')->get('/dashboard')->assertSee('Notifications (1 unread)')->assertSee('It is your turn.');

    $this->get(route('notifications.open', $note->id))->assertRedirect(route('assistance-requests.show', $request));
    expect($lgu->unreadNotifications()->count())->toBe(0);

    // Someone else's notification is not found.
    ($this->as)('DA_01')->get(route('notifications.open', $note->id))->assertNotFound();
});

it('explains the process step by step, naming the office and the demo account of each step', function () {
    ($this->as)('DA_01')->get('/how-it-works')->assertOk()
        ->assertSeeInOrder(['LGU first', 'OMAG checks', 'LGU confirms', 'When LGU does not have it', 'OMAG asks DA', 'DA decides',
            'Acknowledgment receipt (AR)', 'OMAG signs', 'APCO signs', 'DA or LGU receives'])
        ->assertSee('No file goes back and forth between offices')->assertDontSee('APCO screens')
        ->assertSee('APCO_01');
});
