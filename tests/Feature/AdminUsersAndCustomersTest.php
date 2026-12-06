<?php

use App\Models\Booking;
use App\Models\SupplierProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('non-admin users cannot access admin users or customers pages', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $supplier = User::factory()->create(['role' => 'supplier']);

    $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    $this->get(route('admin.customers.index'))->assertRedirect(route('login'));

    $this->actingAs($customer)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($customer)->get(route('admin.customers.index'))->assertForbidden();
    $this->actingAs($supplier)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($supplier)->get(route('admin.customers.index'))->assertForbidden();

    $this->actingAs($customer)
        ->delete(route('admin.users.destroy', $supplier->id))
        ->assertForbidden();
});

test('admin users index returns stats and filters by role and search including business name', function () {
    $admin = User::factory()->create(['role' => 'admin', 'name' => 'Site Admin']);
    $customer = User::factory()->create(['role' => 'customer', 'name' => 'Alice Customer']);
    $supplier = User::factory()->create(['role' => 'supplier', 'name' => 'Bob Supplier']);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Crimson Florals',
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 3)
            ->where('stats.total', 3)
            ->where('stats.admin', 1)
            ->where('stats.customer', 1)
            ->where('stats.supplier', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.users.index', ['role' => 'supplier', 'search' => 'Crimson']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Users/Index')
            ->has('users.data', 1)
            ->where('users.data.0.id', $supplier->id)
        );
});

test('admin can delete non-admin user and cleans up customer local avatar while protecting admin accounts', function () {
    Storage::fake('public');

    $admin = User::factory()->create(['role' => 'admin']);
    $otherAdmin = User::factory()->create(['role' => 'admin']);
    $customer = User::factory()->create(['role' => 'customer']);

    $avatarPath = UploadedFile::fake()->create('avatar.jpg', 100, 'image/jpeg')->store('avatars', 'public');
    $customer->update(['avatar' => $avatarPath]);
    Storage::disk('public')->assertExists($avatarPath);

    $this->actingAs($admin)
        ->delete(route('admin.users.destroy', $otherAdmin->id))
        ->assertForbidden();

    $this->actingAs($admin)
        ->delete(route('admin.users.destroy', $customer->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(User::find($customer->id))->toBeNull();
    Storage::disk('public')->assertMissing($avatarPath);
});

test('admin customers index returns stats, bookings summary, total spent, and supports filters', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $activeCustomer = User::factory()->create([
        'role' => 'customer',
        'name' => 'Maya Bride',
        'email_verified_at' => now(),
    ]);

    $idleCustomer = User::factory()->unverified()->create([
        'role' => 'customer',
        'name' => 'No Bookings User',
    ]);

    Booking::create([
        'booking_reference' => 'BK-1001',
        'customer_id' => $activeCustomer->id,
        'booking_type' => 'service',
        'event_name' => 'Maya & Leo Wedding',
        'event_date' => now()->addMonths(2)->toDateString(),
        'event_location' => 'Manila Hotel',
        'total_amount' => 25000,
        'overall_status' => 'confirmed',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.customers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Customers/Index')
            ->has('customers.data', 2)
            ->where('stats.total', 2)
            ->where('stats.with_bookings', 1)
            ->where('stats.verified', 1)
            ->where('stats.total_bookings', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.customers.index', ['booking_filter' => 'with_bookings', 'search' => 'Maya']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Customers/Index')
            ->has('customers.data', 1)
            ->where('customers.data.0.id', $activeCustomer->id)
            ->where('customers.data.0.bookings_count', 1)
            ->has('customers.data.0.bookings', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.customers.index', ['booking_filter' => 'no_bookings']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Customers/Index')
            ->has('customers.data', 1)
            ->where('customers.data.0.id', $idleCustomer->id)
        );
});
