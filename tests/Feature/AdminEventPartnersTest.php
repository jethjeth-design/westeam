<?php

use App\Models\SupplierProfile;
use App\Models\User;

test('non-admin users cannot access admin event partners endpoints', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $supplierUser = User::factory()->create(['role' => 'supplier']);
    $profile = SupplierProfile::create([
        'user_id' => $supplierUser->id,
        'business_name' => 'Golden Blooms',
        'status' => 'pending',
    ]);

    $this->get(route('admin.suppliers.index'))->assertRedirect(route('login'));

    $this->actingAs($customer)
        ->get(route('admin.suppliers.index'))
        ->assertForbidden();

    $this->actingAs($supplierUser)
        ->get(route('admin.suppliers.index'))
        ->assertForbidden();

    $this->actingAs($customer)
        ->post(route('admin.suppliers.approve', $profile->id))
        ->assertForbidden();

    $this->actingAs($supplierUser)
        ->post(route('admin.suppliers.reject', $profile->id), ['rejection_reason' => 'Test'])
        ->assertForbidden();
});

test('admin event partners index returns stats and supports status and search filters', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $pendingUser = User::factory()->create(['role' => 'supplier', 'name' => 'Pending Owner']);
    $approvedUser = User::factory()->create(['role' => 'supplier', 'name' => 'Approved Owner']);
    $rejectedUser = User::factory()->create(['role' => 'supplier', 'name' => 'Rejected Owner']);

    SupplierProfile::create([
        'user_id' => $pendingUser->id,
        'business_name' => 'Starlight Catering',
        'address' => 'Makati City',
        'contact_number' => '09171112222',
        'status' => 'pending',
    ]);

    SupplierProfile::create([
        'user_id' => $approvedUser->id,
        'business_name' => 'Velvet Photography',
        'address' => 'Quezon City',
        'status' => 'approved',
    ]);

    SupplierProfile::create([
        'user_id' => $rejectedUser->id,
        'business_name' => 'Incomplete Studio',
        'address' => 'Cebu City',
        'status' => 'rejected',
        'rejection_reason' => 'Missing portfolio details',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.suppliers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Suppliers/Index')
            ->has('suppliers.data', 3)
            ->where('stats.total', 3)
            ->where('stats.pending', 1)
            ->where('stats.approved', 1)
            ->where('stats.rejected', 1)
        );

    $this->actingAs($admin)
        ->get(route('admin.suppliers.index', ['status' => 'pending', 'search' => 'Makati']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Suppliers/Index')
            ->has('suppliers.data', 1)
            ->where('suppliers.data.0.business_name', 'Starlight Catering')
        );
});

test('admin suppliers show resolves by profile id or user id and loads initial modal supplier', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplierUser = User::factory()->create(['role' => 'supplier']);
    $profile = SupplierProfile::create([
        'user_id' => $supplierUser->id,
        'business_name' => 'Royal Events Co.',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.suppliers.show', $profile->id))
        ->assertRedirect(route('admin.suppliers.index', ['view' => $profile->id]));

    $this->actingAs($admin)
        ->get(route('admin.suppliers.show', $supplierUser->id))
        ->assertRedirect(route('admin.suppliers.index', ['view' => $profile->id]));

    $this->actingAs($admin)
        ->get(route('admin.suppliers.index', ['view' => $profile->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Suppliers/Index')
            ->where('initialSupplier.id', $profile->id)
            ->where('initialSupplier.business_name', 'Royal Events Co.')
        );
});

test('admin can reject and subsequently approve an event partner clearing rejection reason', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplierUser = User::factory()->create(['role' => 'supplier']);
    $profile = SupplierProfile::create([
        'user_id' => $supplierUser->id,
        'business_name' => 'Harmony Strings',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.suppliers.reject', $profile->id), [
            'rejection_reason' => 'Incomplete business profile details',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $profile->refresh();
    expect($profile->status)->toBe('rejected');
    expect($profile->rejection_reason)->toBe('Incomplete business profile details');

    $this->actingAs($admin)
        ->post(route('admin.suppliers.approve', $profile->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $profile->refresh();
    expect($profile->status)->toBe('approved');
    expect($profile->rejection_reason)->toBeNull();
});
