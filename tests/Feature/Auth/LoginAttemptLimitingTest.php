<?php

use App\Models\ActivityLog;
use App\Models\SupplierProfile;
use App\Models\User;
use App\Services\LoginAttemptService;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

function createUserForRole(string $role, string $email): User
{
    $user = User::factory()->create([
        'name' => ucfirst($role).' Account',
        'email' => $email,
        'role' => $role,
        'password' => Hash::make('CorrectPass!1'),
    ]);

    if ($role === 'supplier') {
        SupplierProfile::create([
            'user_id' => $user->id,
            'business_name' => 'Partner Studio',
            'status' => 'approved',
        ]);
    }

    return $user;
}

function mockGoogleCallbackUser(string $googleId, string $email, string $name = 'Google User', bool $verified = true): void
{
    $mockSocialiteUser = Mockery::mock(SocialiteUser::class);
    $mockSocialiteUser->shouldReceive('getId')->andReturn($googleId);
    $mockSocialiteUser->shouldReceive('getEmail')->andReturn($email);
    $mockSocialiteUser->shouldReceive('getName')->andReturn($name);
    $mockSocialiteUser->shouldReceive('getAvatar')->andReturn('https://google.com/avatar.jpg');
    $mockSocialiteUser->user = ['email_verified' => $verified];

    $mockProvider = Mockery::mock(GoogleProvider::class);
    $mockProvider->shouldReceive('user')->andReturn($mockSocialiteUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($mockProvider);
}

test('locks admin, event partner, and customer accounts for 15 minutes after 5 consecutive failed password attempts', function (string $role) {
    $email = "{$role}.locked@example.com";
    createUserForRole($role, $email);

    // Attempts 1 to 4: show remaining attempt warning
    for ($attempt = 1; $attempt <= 4; $attempt++) {
        $remaining = 5 - $attempt;

        $response = $this->from(route('login'))
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->post(route('login'), [
                'email' => $email,
                'password' => 'WrongPass!99',
            ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $errorMessage = session('errors')->first('email');
        expect($errorMessage)->toContain((string) $remaining);
        $this->assertGuest();
    }

    // Attempt 5: triggers 15-minute restriction immediately
    $fifthResponse = $this->from(route('login'))
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
        ->post(route('login'), [
            'email' => $email,
            'password' => 'WrongPass!99',
        ]);

    $fifthResponse->assertRedirect(route('login'))
        ->assertSessionHasErrors('email')
        ->assertSessionHas('login_lockout.locked', true)
        ->assertSessionHas('login_lockout.lockout_minutes', 15);

    expect(session('errors')->first('email'))
        ->toContain('temporarily restricted')
        ->toContain('15 minutes');
    $this->assertGuest();

    // Render login page to verify Inertia component renders cleanly
    $loginView = $this->get(route('login'));
    $loginView->assertOk();

    // Attempt 6 with the CORRECT password is still blocked during the 15-minute restriction
    $blockedResponse = $this->from(route('login'))
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
        ->post(route('login'), [
            'email' => $email,
            'password' => 'CorrectPass!1',
        ]);

    $blockedResponse->assertRedirect(route('login'))
        ->assertSessionHasErrors('email')
        ->assertSessionHas('login_lockout.locked', true);
    $this->assertGuest();
})->with([
    'admin' => 'admin',
    'event partner' => 'supplier',
    'customer' => 'customer',
]);

test('automatically resets failed attempt counter after the 15-minute restriction expires', function () {
    $user = createUserForRole('customer', 'expiry.customer@example.com');

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'WrongPass!99',
        ])->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::isLockedOut($user->email))->toBeTrue();

    // 14 minutes later: still restricted
    $this->travel(14)->minutes();
    expect(LoginAttemptService::isLockedOut($user->email))->toBeTrue();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'CorrectPass!1',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();

    // At 15 minutes: automatically resets and allows login
    $this->travel(1)->minutes();
    expect(LoginAttemptService::isLockedOut($user->email))->toBeFalse();
    expect(LoginAttemptService::attempts($user->email))->toBe(0);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'CorrectPass!1',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('automatically resets failed attempt counter after a successful login', function () {
    $user = createUserForRole('supplier', 'reset.partner@example.com');

    // 3 failed attempts
    for ($i = 0; $i < 3; $i++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'WrongPass!99',
        ])->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::attempts($user->email))->toBe(3);

    // Successful login on 4th attempt resets counter
    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'CorrectPass!1',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    expect(LoginAttemptService::attempts($user->email))->toBe(0);

    $this->post(route('logout'));

    // 3 new failed attempts should not lock because counter was reset
    for ($i = 0; $i < 3; $i++) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'WrongPass!99',
        ])->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::isLockedOut($user->email))->toBeFalse();
    expect(LoginAttemptService::attempts($user->email))->toBe(3);
});

test('normalizes email casing and whitespace when counting failed attempts', function () {
    createUserForRole('admin', 'case.admin@example.com');

    foreach ([
        'Case.Admin@Example.com',
        '  case.admin@example.com ',
        'CASE.ADMIN@EXAMPLE.COM',
        'case.admin@example.com',
        'Case.Admin@example.com',
    ] as $variant) {
        $this->post(route('login'), [
            'email' => $variant,
            'password' => 'WrongPass!99',
        ])->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::isLockedOut('case.admin@example.com'))->toBeTrue();
    expect(LoginAttemptService::attempts('case.admin@example.com'))->toBe(5);
});

test('records failed login attempts with email, ip address, date, and time in activity logs for admin monitoring', function () {
    $admin = createUserForRole('admin', 'monitor.admin@example.com');
    $customer = createUserForRole('customer', 'audited.customer@example.com');

    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])
            ->post(route('login'), [
                'email' => $customer->email,
                'password' => 'WrongPass!99',
            ]);
    }

    $logs = ActivityLog::where('activity_type', 'failed_login')
        ->orderBy('id')
        ->get();

    expect($logs)->toHaveCount(5);

    $fifthLog = $logs->last();
    expect($fifthLog->user_id)->toBe($customer->id)
        ->and($fifthLog->user_role)->toBe('customer')
        ->and($fifthLog->ip_address)->toBe('203.0.113.77')
        ->and($fifthLog->is_suspicious)->toBeTrue()
        ->and($fifthLog->created_at)->not->toBeNull()
        ->and($fifthLog->metadata['attempted_email'])->toBe('audited.customer@example.com')
        ->and($fifthLog->metadata['ip_address'])->toBe('203.0.113.77')
        ->and($fifthLog->metadata['attempted_date'])->not->toBeEmpty()
        ->and($fifthLog->metadata['attempted_time'])->not->toBeEmpty()
        ->and($fifthLog->metadata['lockout'])->toBeTrue()
        ->and($fifthLog->metadata['locked_until'])->not->toBeEmpty();

    // Admin can search and view these failed login logs by email
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['search' => 'audited.customer@example.com']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/ActivityLogs/Index')
            ->has('logs.data', 5)
            ->where('logs.data.0.metadata.attempted_email', 'audited.customer@example.com')
        );
});

test('blocks google login when account is temporarily restricted and resets after 15 minutes', function () {
    $customer = createUserForRole('customer', 'google.locked@example.com');

    // Lock the account via 5 failed password attempts
    for ($i = 0; $i < 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
            ->post(route('login'), [
                'email' => $customer->email,
                'password' => 'WrongPass!99',
            ]);
    }

    // Attempt Google sign-in while restricted
    mockGoogleCallbackUser('google-locked-123', $customer->email, 'Locked Customer');

    $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
        ->get(route('auth.google.callback'));

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors('email')
        ->assertSessionHas('login_lockout.locked', true);
    $this->assertGuest();

    $googleLockoutLog = ActivityLog::where('activity_type', 'failed_login')
        ->latest('id')
        ->first();

    expect($googleLockoutLog)->not->toBeNull()
        ->and($googleLockoutLog->metadata['auth_method'] ?? null)->toBe('google')
        ->and($googleLockoutLog->metadata['lockout'] ?? false)->toBeTrue()
        ->and($googleLockoutLog->metadata['attempted_email'] ?? null)->toBe($customer->email);

    // After 15 minutes, Google login succeeds and resets counters
    $this->travel(15)->minutes();
    mockGoogleCallbackUser('google-locked-123', $customer->email, 'Locked Customer');

    $successResponse = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.55'])
        ->get(route('auth.google.callback'));

    $successResponse->assertRedirect(route('customer.dashboard', absolute: false));
    $this->assertAuthenticatedAs($customer);
    expect(LoginAttemptService::attempts($customer->email))->toBe(0);
});

test('rate limits repeated failed google oauth callbacks for 15 minutes without interfering with normal google auth', function () {
    $mockFailingProvider = Mockery::mock(GoogleProvider::class);
    $mockFailingProvider->shouldReceive('user')
        ->times(5)
        ->andThrow(new Exception('OAuth denied'));

    $mockNormalProvider = Mockery::mock(GoogleProvider::class);
    $mockNormalProvider->shouldReceive('redirect')
        ->once()
        ->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

    Socialite::shouldReceive('driver')
        ->with('google')
        ->times(5)
        ->andReturn($mockFailingProvider);

    Socialite::shouldReceive('driver')
        ->with('google')
        ->once()
        ->andReturn($mockNormalProvider);

    // 5 failed Google OAuth callbacks from the same IP
    for ($i = 1; $i <= 5; $i++) {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
            ->get(route('auth.google.callback'));

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::isGoogleIpLocked('203.0.113.200'))->toBeTrue();

    // Subsequent Google redirect from locked IP is blocked before hitting Google
    $redirectResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
        ->get(route('auth.google'));

    $redirectResponse->assertRedirect(route('login'))
        ->assertSessionHasErrors('email')
        ->assertSessionHas('login_lockout.locked', true);

    // After 15 minutes, Google OAuth redirect works normally again
    $this->travel(15)->minutes();
    expect(LoginAttemptService::isGoogleIpLocked('203.0.113.200'))->toBeFalse();

    $normalRedirect = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.200'])
        ->get(route('auth.google', ['role' => 'customer']));

    $normalRedirect->assertRedirect('https://accounts.google.com/o/oauth2/auth');
});

test('successful google login clears prior non-locked password failed attempts', function () {
    $partner = createUserForRole('supplier', 'partner.google@example.com');

    // 3 failed password attempts (not yet locked)
    for ($i = 0; $i < 3; $i++) {
        $this->post(route('login'), [
            'email' => $partner->email,
            'password' => 'WrongPass!99',
        ])->assertSessionHasErrors('email');
    }

    expect(LoginAttemptService::attempts($partner->email))->toBe(3);

    mockGoogleCallbackUser('google-partner-555', $partner->email, 'Partner Google');

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('supplier.dashboard', absolute: false));

    $this->assertAuthenticatedAs($partner);
    expect(LoginAttemptService::attempts($partner->email))->toBe(0);
});
