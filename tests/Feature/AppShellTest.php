<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\KnownAccounts;
use App\Support\Navigation;
use Illuminate\Support\Str;

beforeEach(fn () => seedRoles());

// Panel (Dec 4): one menu in the order of the process for every role, grouped; a role only hides what it may not open.
it('builds one story-ordered menu, each role seeing the items it may open', function (string $role, array $labels) {
    expect(array_column(Navigation::items(userWithRole($role)), 'label'))->toBe($labels);
})->with([
    // Group, Dec 3: no RSBSA No. Requests and no Intervention Records at OMAG (DA keeps them); Available Stocks added.
    'admin' => [Role::ADMIN, ['Home', 'Beneficiary Profiles', 'Add Beneficiary', 'Upload Excel', 'Walk-in Approvals', 'New Request', 'Intervention Requests',
        'DA Intervention', 'LGU Intervention', 'Programs', 'Farmer Needs Survey', 'Claiming Calendar', 'Receipts (AR)', 'Crisis Reports', 'File Crisis Report',
        'Available Stocks', 'Inventory', 'Download Reports', 'Export List', 'User Management', 'Audit Trail', 'How it works']],
    'agritech' => [Role::AGRITECH, ['Home', 'New Request', 'Intervention Requests', 'DA Intervention', 'LGU Intervention', 'Farmer Needs Survey', 'Claiming Calendar', 'Receipts (AR)',
        'Crisis Reports', 'File Crisis Report', 'Available Stocks', 'Inventory', 'Download Reports', 'How it works']],
    'encoder' => [Role::ENCODER, ['Home', 'Beneficiary Profiles', 'Add Beneficiary', 'New Request', 'Farmer Needs Survey',
        'Claiming Calendar', 'Receipts (AR)', 'Crisis Reports', 'File Crisis Report', 'Available Stocks', 'Inventory', 'Download Reports', 'How it works']],
]);

it('groups the menu under headings in the order of the process', function () {
    $groups = array_column(Navigation::groups(userWithRole(Role::ADMIN)), 'label');

    expect($groups)->toBe([null, 'Farmers', 'Requests & Programs', 'Claiming', 'Crisis', 'Supplies & Reports', 'Administration', 'Help']);
    $html = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();
    expect(Str::betweenFirst($html, 'aria-label="Main"', '</nav>'))->toContain('Requests &amp; Programs')->toContain('Administration');
});

it('has no quick-action buttons: the To-do list and the menu replace them', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->assertOk()
        ->assertDontSee('Select an action to get started:')
        ->assertDontSee('pill-button is-current', false);
});

it('hides nav items whose permission the role lost', function () {
    $admin = userWithRole(Role::ADMIN);
    $admin->role->permissions()->detach(Permission::where('slug', 'audit.view')->value('id'));

    expect(array_column(Navigation::items($admin->fresh()), 'label'))->not->toContain('Audit Trail');
});

it('renders the dashboard shell for every role', function (string $role, string $greeting) {
    $user = userWithRole($role);

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSee('Agapay')
        ->assertSee(now()->format('D, F j'))
        ->assertSee('<p>HOME</p>', false)
        ->assertSee("Hello, {$greeting}")
        ->assertSee('Search beneficiary by name, RSBSA No., or barangay...', false)
        ->assertSee($user->username)
        ->assertSee('RETURN TO LOGIN');
})->with([
    [Role::ADMIN, 'Admin'],
    [Role::AGRITECH, 'Agritech'],
    [Role::ENCODER, 'Encoder'],
]);

it('opens the side panel from the logo button, without counters', function () {
    $this->actingAs(userWithRole(Role::ADMIN, ['name' => 'Maria Santos']))->get('/dashboard')
        ->assertSeeInOrder(['aria-label="Open menu"', 'Agapay logo', 'Agapay'], false)
        ->assertDontSee('M4 6h16', false)                       // no separate hamburger icon
        ->assertSee('>MS</span>', false)                         // initials avatar
        ->assertDontSee('images/figma/avatars/', false)
        ->assertSee('id="side-panel"', false)
        ->assertDontSee('Total Beneficiaries')
        ->assertDontSee('Active Users');
});

it('highlights the menu item of the current page', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->get('/audit-trail')
        ->assertSee('aria-current="page"', false)
        ->assertSeeInOrder(['Download Reports', 'aria-current="page"', 'Audit Trail'], false);
});

it('can pin the header date for visual comparison without moving the real clock', function () {
    config(['agapay.frozen_now' => '2026-07-22 09:00:00']);

    $response = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->assertSee('Wed, July 22');

    // The session cookie must still be valid (a frozen global clock expired it, breaking login).
    $session = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('session.cookie'));
    expect($session->getExpiresTime())->toBeGreaterThan(time());
});

it('lists remembered accounts in the account menu', function () {
    $admin = userWithRole(Role::ADMIN, ['username' => 'Admin_01']);
    $agritech = userWithRole(Role::AGRITECH, ['username' => 'Agritech_02']);
    $inactive = userWithRole(Role::ENCODER, ['username' => 'Encoder_05', 'status' => User::STATUS_INACTIVE]);

    $this->actingAs($admin)
        ->withCookie(KnownAccounts::COOKIE, json_encode([$admin->id, $agritech->id, $inactive->id, 99999]))
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Agritech_02')
        ->assertDontSee('Encoder_05');
});

it('draws the account menu arrow as two bars that fold into an X while open', function () {
    $page = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();
    $html = Str::between($page, 'account-trigger', 'Log out');

    expect(substr_count($html, 'class="menu-fold'))->toBe(2)
        ->and($html)->toContain("fold ? 'menu-fold-x' : ''")
        ->and($html)->not->toContain('icons/arrow-down.svg')
        ->and($html)->not->toContain('icons/arrow-up.svg');
});

it('rings only the switchable accounts, spinning on hover', function () {
    $admin = userWithRole(Role::ADMIN, ['username' => 'Admin_01']);
    $encoder = userWithRole(Role::ENCODER, ['username' => 'Encoder_03']);
    $agritech = userWithRole(Role::AGRITECH, ['username' => 'Agritech_02']);

    $html = $this->actingAs($admin)
        ->withCookie(KnownAccounts::COOKIE, json_encode([$admin->id, $encoder->id, $agritech->id]))
        ->get('/dashboard')->getContent();

    expect(substr_count($html, 'class="switch-ring'))->toBe(2)
        ->and($html)->not->toContain('icons/ring.svg');
});

it('ignores a garbage remembered-accounts cookie', function () {
    $this->actingAs(userWithRole(Role::ADMIN))
        ->withCookie(KnownAccounts::COOKIE, 'not-json{')
        ->get('/dashboard')
        ->assertOk();
});

it('scales every page to the screen and asks phones and tablets to use a desktop', function (string $url, bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(userWithRole(Role::ADMIN));
    }

    $this->get($url)->assertOk()
        ->assertSee('const DESIGN_WIDTH = 1600', false)
        ->assertSee('class="desktop-only-notice"', false)
        ->assertSee('Please use a desktop or laptop')
        ->assertDontSee('100vh-', false);
})->with([
    'landing page' => ['/', false],
    'login' => ['/login', false],
    'dashboard' => ['/dashboard', true],
]);

it('puts a dark mode switch above Return to Login in the side panel', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')
        ->assertSeeInOrder(['id="side-panel"', 'Download Reports', 'DARK MODE', 'role="switch"', 'RETURN TO LOGIN'], false)
        ->assertSee(':aria-checked="night.toString()"', false);
});

it('pins the header only while the side panel is open', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')
        ->assertSee("'sticky top-0 bg-white': nav || hiding", false)
        ->assertSee("'-translate-y-full': hiding", false);
});

it('gives the header a solid white background', function () {
    $html = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();

    expect($html)->toContain('border border-white bg-white pr-[15px]')->not->toContain('bg-white/10 pr-[15px]');
});

it('switches to the dark theme by colours only, keeping the grid', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')
        ->assertSee("localStorage.getItem('agapay-theme') === 'dark'", false)              // applied before the page paints
        ->assertSee("root.classList.toggle('dark', change.dark)", false);   // the switch flips it

    expect($css)->toContain('html.dark .bg-grid')->toContain('grid-bg-dark.svg')
        ->and(file_exists(public_path('images/figma/grid-bg-dark.svg')))->toBeTrue()
        // Colour-only: no layout properties inside the dark block.
        ->and(preg_match('/html\.dark[^{]*\{[^}]*\b(width|height|margin|padding|display|position|top|left|font-size)\s*:/', $css))->toBe(0);
});

it('draws the content container like Figma: left gap and border, rounded top-left only, flush right', function () {
    $html = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();

    expect($html)->toContain('ml-[10px] mt-[11px]')
        ->toContain('rounded-tl-[20px] border-t-[1.5px] border-l-[1.5px]')
        ->not->toContain('rounded-t-[20px]')
        ->toContain('class="[zoom:0.85]"');   // the content inside is drawn 15% smaller
});

it('puts the side panel flush left under the header and draws its contents smaller', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')
        ->assertSee('fixed top-[81px] left-0 z-40 h-[calc(var(--app-vh,100vh)-81px)]', false)
        ->assertSee('class="[zoom:0.85] flex h-full flex-col pb-[16px]"', false);
});

it('shows the system version on the landing page, login and side panel', function () {
    $version = 'v'.config('agapay.version');
    expect(config('agapay.version'))->toMatch('/^\d+\.\d+\.\d+$/');

    $this->get('/')->assertSee("AGAPAY {$version}");
    $this->get('/login')->assertSee("AGAPAY {$version}");
    $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')
        ->assertSeeInOrder(['RETURN TO LOGIN', "AGAPAY {$version}"]);
});

it('makes room for the side panel by moving the grid container\'s left edge', function () {
    $html = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();

    // Its left margin grows by the panel's width (app.css .nav-shift), so the contents fit beside the panel and pop-ups
    // stay centred; nothing scrolls sideways.
    expect($html)->toContain(' nav-shift"')
        ->toContain('<div class="flex overflow-x-clip">')
        ->not->toContain('bg-black/20');   // no dimmed overlay: the content stays usable beside the panel
});

it('remembers each user\'s side panel, open or closed', function () {
    $admin = userWithRole(Role::ADMIN);
    $encoder = userWithRole(Role::ENCODER);

    expect($this->actingAs($admin)->get('/dashboard')->getContent())->toContain('data-nav="closed"')->toContain('nav: false');

    $this->postJson(route('account.sidebar'), ['open' => true])->assertNoContent();
    expect($admin->fresh()->sidebar_open)->toBeTrue();

    // Opened without replaying the slide-in or the menu stagger on every page.
    expect($this->get('/dashboard')->getContent())->toContain('data-nav="open"')->toContain('class="nav-restored"')->toContain('nav: true');
    // Someone else on the same PC keeps their own setting.
    expect($this->actingAs($encoder)->get('/dashboard')->getContent())->toContain('data-nav="closed"');

    $this->actingAs($admin)->postJson(route('account.sidebar'), ['open' => false])->assertNoContent();
    expect($admin->fresh()->sidebar_open)->toBeFalse();
});

it('keeps the side panel open while moving between pages', function () {
    $html = $this->actingAs(userWithRole(Role::ADMIN))->get('/dashboard')->getContent();

    expect(Str::betweenFirst($html, 'aria-label="Main"', '</nav>'))->not->toContain('nav = false');
});

it('rejects a malformed side panel setting and guests', function () {
    $this->actingAs(userWithRole(Role::ADMIN))->postJson(route('account.sidebar'), ['open' => 'sometimes'])->assertUnprocessable();
    auth()->logout();
    $this->post(route('account.sidebar'), ['open' => 1])->assertRedirect(route('login'));
});

it('highlights the menu item of the page that is open, and only that one', function (string $role, string $url, string $current) {
    $nav = Str::betweenFirst($this->actingAs(userWithRole($role))->get($url)->assertOk()->getContent(), 'aria-label="Main"', '</nav>');
    preg_match_all('/aria-current="page".*?<span class="[^"]*left-\[47px\][^"]*">([^<]+)</s', $nav, $m);

    expect($m[1])->toBe([$current]);
})->with([
    'admin on Upload Excel' => [Role::ADMIN, '/import', 'Upload Excel'],
    'encoder on Add Beneficiary' => [Role::ENCODER, '/beneficiaries/create', 'Add Beneficiary'],
    'admin on Export List' => [Role::ADMIN, '/export', 'Export List'],
    'agritech on File Crisis Report' => [Role::AGRITECH, '/damage-reports/create', 'File Crisis Report'],
    'admin on the LGU list' => [Role::ADMIN, '/interventions/lgu', 'LGU Intervention'],
    'admin on the requests list' => [Role::ADMIN, '/requests', 'Intervention Requests'],
]);

it('names each page like the button or menu item that opens it', function (string $role, string $url, string $title) {
    $this->actingAs(userWithRole($role))->get($url)->assertOk()
        ->assertSee('<p>'.$title.'</p>', false);
})->with([
    [Role::ADMIN, '/dashboard', 'HOME'],
    [Role::ADMIN, '/import', 'UPLOAD EXCEL'],
    [Role::ADMIN, '/export', 'EXPORT LIST'],
    [Role::ADMIN, '/interventions', 'INTERVENTIONS'],
    [Role::ADMIN, '/interventions/da', 'DA INTERVENTION'],
    [Role::ADMIN, '/interventions/lgu', 'LGU INTERVENTION'],
    [Role::ADMIN, '/interventions/lgu?tab=requests', 'LGU INTERVENTION'],
    [Role::ADMIN, '/damage-reports', 'CRISIS REPORTS'],
    [Role::AGRITECH, '/damage-reports/create', 'FILE CRISIS REPORT'],
    [Role::ENCODER, '/assistance-requests/create', 'NEW REQUEST'],
    [Role::ADMIN, '/inventory', 'INVENTORY'],
    [Role::ENCODER, '/inventory', 'INVENTORY'],
    [Role::ADMIN, '/users?add=1', 'ADD USER'],
]);
