<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

dataset('weak_passwords', [
    'too short' => ['Ab1!', 'Ab1!', 'at least 8 characters'],
    'missing uppercase' => ['westeam1!', 'westeam1!', 'uppercase and one lowercase'],
    'missing lowercase' => ['WESTEAM1!', 'WESTEAM1!', 'uppercase and one lowercase'],
    'missing number' => ['Westeam!!', 'Westeam!!', 'at least one number'],
    'missing special character' => ['Westeam123', 'Westeam123', 'at least one symbol'],
    'space instead of special character' => ['Westeam 12', 'Westeam 12', 'special character'],
    'confirmation mismatch' => ['Westeam@123', 'Different@123', 'confirmation does not match'],
]);

test('customer registration rejects weak passwords and mismatched confirmation with clear messages', function (string $password, string $confirmation, string $expectedMessageFragment) {
    $response = $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Customer User',
            'email' => 'customer.weak@example.com',
            'password' => $password,
            'password_confirmation' => $confirmation,
        ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors('password');

    $errors = session('errors')->get('password');
    expect(implode(' ', $errors))->toContain($expectedMessageFragment);

    $this->assertGuest();
    expect(User::where('email', 'customer.weak@example.com')->exists())->toBeFalse();
})->with('weak_passwords');

test('event partner registration rejects weak passwords and mismatched confirmation with clear messages', function (string $password, string $confirmation, string $expectedMessageFragment) {
    $response = $this->from(route('supplier.register'))
        ->post(route('supplier.register.store'), [
            'name' => 'Partner User',
            'email' => 'partner.weak@example.com',
            'password' => $password,
            'password_confirmation' => $confirmation,
        ]);

    $response->assertRedirect(route('supplier.register'))
        ->assertSessionHasErrors('password');

    $errors = session('errors')->get('password');
    expect(implode(' ', $errors))->toContain($expectedMessageFragment);

    $this->assertGuest();
    expect(User::where('email', 'partner.weak@example.com')->exists())->toBeFalse();
})->with('weak_passwords');

test('customer and event partner registration succeed with strong passwords and hash them securely', function (string $routeName, string $email, string $plainPassword) {
    $response = $this->post(route($routeName), [
        'name' => 'Strong Account',
        'email' => $email,
        'password' => $plainPassword,
        'password_confirmation' => $plainPassword,
    ]);

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticated();

    $user = User::where('email', $email)->firstOrFail();
    expect($user->getRawOriginal('password'))->not->toBe($plainPassword);
    expect(Hash::check($plainPassword, $user->password))->toBeTrue();
})->with([
    'customer' => ['register', 'strong.customer@example.com', 'Westeam@2026'],
    'supplier' => ['supplier.register.store', 'strong.partner@example.com', 'Partner#99A'],
]);

test('password update enforces strong password policy and hashes password for admin, event partner, and customer', function (string $role) {
    $user = User::factory()->create([
        'role' => $role,
        'password' => Hash::make('OldPass@123'),
    ]);

    // Weak password is rejected
    $weakResponse = $this->actingAs($user)
        ->from('/profile')
        ->put(route('password.update'), [
            'current_password' => 'OldPass@123',
            'password' => 'weakpass',
            'password_confirmation' => 'weakpass',
        ]);

    $weakResponse->assertRedirect('/profile')
        ->assertSessionHasErrors('password');
    expect(Hash::check('OldPass@123', $user->fresh()->password))->toBeTrue();

    // Mismatched confirmation is rejected
    $mismatchResponse = $this->actingAs($user)
        ->from('/profile')
        ->put(route('password.update'), [
            'current_password' => 'OldPass@123',
            'password' => 'NewStrong@123',
            'password_confirmation' => 'Mismatch@123',
        ]);

    $mismatchResponse->assertRedirect('/profile')
        ->assertSessionHasErrors('password');

    // Strong password succeeds and is securely hashed
    $strongPassword = 'Updated#2026!';
    $validResponse = $this->actingAs($user)
        ->from('/profile')
        ->put(route('password.update'), [
            'current_password' => 'OldPass@123',
            'password' => $strongPassword,
            'password_confirmation' => $strongPassword,
        ]);

    $validResponse->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();
    expect($user->getRawOriginal('password'))->not->toBe($strongPassword);
    expect(Hash::check($strongPassword, $user->password))->toBeTrue();
})->with(['admin', 'supplier', 'customer']);

test('password reset enforces strong password policy and hashes password for admin, event partner, and customer', function (string $role) {
    Notification::fake();

    $user = User::factory()->create([
        'role' => $role,
        'password' => Hash::make('OldPass@123'),
    ]);

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        // Weak reset password fails
        $weakResponse = $this->from(route('password.reset', ['token' => $notification->token]))
            ->post(route('password.store'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'simple123',
                'password_confirmation' => 'simple123',
            ]);

        $weakResponse->assertSessionHasErrors('password');
        expect(Hash::check('OldPass@123', $user->fresh()->password))->toBeTrue();

        // Strong reset password succeeds
        $newStrongPassword = 'Reset$Pass2026';
        $validResponse = $this->post(route('password.store'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => $newStrongPassword,
            'password_confirmation' => $newStrongPassword,
        ]);

        $validResponse->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $user->refresh();
        expect($user->getRawOriginal('password'))->not->toBe($newStrongPassword);
        expect(Hash::check($newStrongPassword, $user->password))->toBeTrue();

        return true;
    });
})->with(['admin', 'supplier', 'customer']);

test('login authentication continues to work without blocking existing accounts', function () {
    $user = User::factory()->create([
        'role' => 'admin',
        'password' => Hash::make('Admin@12345'),
    ]);

    $response = $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'Admin@12345',
    ]);

    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard', absolute: false));
});
