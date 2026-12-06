<?php

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('customer profile page renders with null avatar_url by default', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $this->actingAs($customer)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Profile/Edit')
            ->where('auth.user.id', $customer->id)
            ->where('auth.user.avatar', null)
            ->where('auth.user.avatar_url', null)
        );
});

test('customer can upload a valid profile picture in supported formats and preserve profile info', function (string $filename, string $mime) {
    Storage::fake('public');

    $customer = User::factory()->create([
        'role' => 'customer',
        'name' => 'Old Name',
        'email' => 'old@example.com',
    ]);

    $file = UploadedFile::fake()->create($filename, 500, $mime);

    $response = $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => 'Updated Customer',
            'email' => 'updated@example.com',
            'avatar' => $file,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $customer->refresh();

    expect($customer->name)->toBe('Updated Customer');
    expect($customer->email)->toBe('updated@example.com');
    expect($customer->avatar)->toStartWith('avatars/');
    expect($customer->avatar_url)->toBe('/storage/'.$customer->avatar);

    Storage::disk('public')->assertExists($customer->avatar);
})->with([
    'jpg' => ['photo.jpg', 'image/jpeg'],
    'jpeg' => ['photo.jpeg', 'image/jpeg'],
    'png' => ['photo.png', 'image/png'],
    'webp' => ['photo.webp', 'image/webp'],
]);

test('customer profile picture validation rejects unsupported formats and files over 2MB', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);

    $invalidFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    $this->actingAs($customer)
        ->from(route('profile.edit'))
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $invalidFile,
        ])
        ->assertSessionHasErrors('avatar')
        ->assertRedirect(route('profile.edit'));

    $gifFile = UploadedFile::fake()->create('animated.gif', 100, 'image/gif');

    $this->actingAs($customer)
        ->from(route('profile.edit'))
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $gifFile,
        ])
        ->assertSessionHasErrors('avatar');

    $oversizedFile = UploadedFile::fake()->create('large.jpg', 2049, 'image/jpeg');

    $this->actingAs($customer)
        ->from(route('profile.edit'))
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $oversizedFile,
        ])
        ->assertSessionHasErrors('avatar');

    expect($customer->fresh()->avatar)->toBeNull();
});

test('replacing a customer profile picture deletes the old image from storage', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);

    $firstFile = UploadedFile::fake()->create('first.jpg', 200, 'image/jpeg');
    $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $firstFile,
        ])
        ->assertSessionHasNoErrors();

    $oldPath = $customer->fresh()->avatar;
    Storage::disk('public')->assertExists($oldPath);

    $secondFile = UploadedFile::fake()->create('second.png', 250, 'image/png');
    $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $secondFile,
        ])
        ->assertSessionHasNoErrors();

    $newPath = $customer->fresh()->avatar;

    expect($newPath)->not->toBe($oldPath);
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($newPath);
});

test('customer can remove their profile picture and delete it from storage', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);
    $file = UploadedFile::fake()->create('avatar.webp', 150, 'image/webp');
    $storedPath = $file->store('avatars', 'public');
    $customer->update(['avatar' => $storedPath]);

    Storage::disk('public')->assertExists($storedPath);

    $this->actingAs($customer)
        ->delete(route('profile.avatar.destroy'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $customer->refresh();

    expect($customer->avatar)->toBeNull();
    expect($customer->avatar_url)->toBeNull();
    Storage::disk('public')->assertMissing($storedPath);
});

test('customer can also remove profile picture via profile update remove_avatar flag', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);
    $file = UploadedFile::fake()->create('avatar.jpg', 150, 'image/jpeg');
    $storedPath = $file->store('avatars', 'public');
    $customer->update(['avatar' => $storedPath]);

    $this->actingAs($customer)
        ->patch(route('profile.update'), [
            'name' => $customer->name,
            'email' => $customer->email,
            'remove_avatar' => true,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($customer->fresh()->avatar)->toBeNull();
    Storage::disk('public')->assertMissing($storedPath);
});

test('updating name or email without uploading a file preserves existing customer avatar', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);
    $file = UploadedFile::fake()->create('keep.jpg', 120, 'image/jpeg');
    $storedPath = $file->store('avatars', 'public');
    $customer->update(['avatar' => $storedPath]);

    $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => 'Renamed Customer',
            'email' => $customer->email,
        ])
        ->assertSessionHasNoErrors();

    $customer->refresh();
    expect($customer->name)->toBe('Renamed Customer');
    expect($customer->avatar)->toBe($storedPath);
    Storage::disk('public')->assertExists($storedPath);
});

test('external google avatar url is exposed properly and safe to replace or remove', function () {
    Storage::fake('public');

    $customer = User::factory()->create([
        'role' => 'customer',
        'avatar' => 'https://lh3.googleusercontent.com/a/example-photo',
    ]);

    expect($customer->avatar_url)->toBe('https://lh3.googleusercontent.com/a/example-photo');

    $this->actingAs($customer)
        ->delete(route('profile.avatar.destroy'))
        ->assertSessionHasNoErrors();

    expect($customer->fresh()->avatar)->toBeNull();
});

test('guests cannot upload or delete profile pictures', function () {
    $this->delete(route('profile.avatar.destroy'))->assertRedirect(route('login'));

    $this->post(route('profile.update'), [
        '_method' => 'PATCH',
        'name' => 'Guest',
        'email' => 'guest@example.com',
        'avatar' => UploadedFile::fake()->create('guest.jpg', 100, 'image/jpeg'),
    ])->assertRedirect(route('login'));
});

test('customers can only update their own profile pictures and non-customers cannot use customer avatar upload', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);
    $otherCustomer = User::factory()->create(['role' => 'customer', 'avatar' => 'avatars/other.jpg']);
    $supplier = User::factory()->create(['role' => 'supplier']);
    $admin = User::factory()->create(['role' => 'admin']);

    // Tampered user_id does not affect another customer
    $file = UploadedFile::fake()->create('mine.jpg', 100, 'image/jpeg');
    $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'id' => $otherCustomer->id,
            'user_id' => $otherCustomer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $file,
        ])
        ->assertSessionHasNoErrors();

    expect($otherCustomer->fresh()->avatar)->toBe('avatars/other.jpg');
    expect($customer->fresh()->avatar)->not->toBeNull();

    // Supplier and admin cannot use customer avatar endpoints
    $this->actingAs($supplier)
        ->delete(route('profile.avatar.destroy'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $admin->name,
            'email' => $admin->email,
            'avatar' => UploadedFile::fake()->create('admin.jpg', 100, 'image/jpeg'),
        ])
        ->assertForbidden();

    // Normal supplier and admin profile updates remain unaffected
    $this->actingAs($supplier)
        ->patch(route('profile.update'), [
            'name' => 'Updated Supplier',
            'email' => $supplier->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'));

    $this->actingAs($admin)
        ->patch(route('profile.update'), [
            'name' => 'Updated Admin',
            'email' => $admin->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));
});

test('uploaded customer avatar is shared consistently across customer pages and messaging', function () {
    Storage::fake('public');

    $customer = User::factory()->create(['role' => 'customer']);
    $supplier = User::factory()->create(['role' => 'supplier']);

    $file = UploadedFile::fake()->create('customer.jpg', 120, 'image/jpeg');
    $this->actingAs($customer)
        ->post(route('profile.update'), [
            '_method' => 'PATCH',
            'name' => $customer->name,
            'email' => $customer->email,
            'avatar' => $file,
        ])
        ->assertSessionHasNoErrors();

    $expectedUrl = '/storage/'.$customer->fresh()->avatar;

    $this->actingAs($customer)
        ->get(route('customer.dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.avatar_url', $expectedUrl)
        );

    $this->actingAs($customer)
        ->get(route('customer.bookings.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.avatar_url', $expectedUrl)
        );

    // Also verify customer avatar is exposed in supplier-customer messaging
    $conversation = Conversation::create([
        'type' => 'direct',
        'created_by' => $customer->id,
    ]);
    ConversationParticipant::create([
        'conversation_id' => $conversation->id,
        'user_id' => $customer->id,
        'role' => 'customer',
    ]);
    ConversationParticipant::create([
        'conversation_id' => $conversation->id,
        'user_id' => $supplier->id,
        'role' => 'supplier',
    ]);

    $this->actingAs($supplier)
        ->get(route('messages.index', ['conversation' => $conversation->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('conversations.0.other_participants.0.avatar', $expectedUrl)
        );
});
