<?php

use App\Models\SupplierCategory;
use App\Models\SupplierProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function createFakePngUpload(string $filename = 'photo.png'): UploadedFile
{
    $pngBinary = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
    );

    return UploadedFile::fake()->createWithContent($filename, $pngBinary);
}

test('newly registered supplier starts with pending status and cannot access approved features', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = $this->post(route('supplier.register.store'), [
        'name' => 'Aurora Events',
        'email' => 'aurora@example.com',
        'password' => 'StrongPass!1',
        'password_confirmation' => 'StrongPass!1',
    ]);

    $response->assertRedirect(route('supplier.dashboard'));
    $this->assertAuthenticated();

    $supplier = User::where('email', 'aurora@example.com')->firstOrFail();
    expect($supplier->role)->toBe('supplier');

    $profile = $supplier->supplierProfile;
    expect($profile)->not->toBeNull();
    expect($profile->status)->toBe('pending');
    expect($profile->rejection_reason)->toBeNull();

    // Admin received new supplier registration notification
    expect($admin->notifications()->count())->toBe(1);

    // Pending supplier cannot access approved-only supplier features
    $this->actingAs($supplier)
        ->get(route('supplier.packages.index'))
        ->assertRedirect(route('supplier.dashboard'));

    $this->actingAs($supplier)
        ->get(route('supplier.services.index'))
        ->assertRedirect(route('supplier.dashboard'));

    $this->actingAs($supplier)
        ->get(route('supplier.portfolio.index'))
        ->assertRedirect(route('supplier.dashboard'));

    $this->actingAs($supplier)
        ->get(route('supplier.bookings.index'))
        ->assertRedirect(route('supplier.dashboard'));
});

test('admin approves supplier profile enabling access to approved features', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);
    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Aurora Events',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.suppliers.approve', $profile->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $profile->refresh();
    expect($profile->status)->toBe('approved');
    expect($profile->rejection_reason)->toBeNull();
    expect($supplier->notifications()->count())->toBe(1);

    // Approved supplier can access packages, services, portfolio, and bookings
    $this->actingAs($supplier)->get(route('supplier.packages.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.services.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.portfolio.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.bookings.index'))->assertOk();
});

test('approved supplier editing business name and profile details remains approved and keeps access', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);
    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Original Studio',
        'description' => 'Original description',
        'contact_number' => '09171234567',
        'address' => 'Manila, Philippines',
        'years_of_experience' => 3,
        'facebook_page' => 'facebook.com/original',
        'status' => 'approved',
        'is_featured' => true,
        'featured_score' => 92.5,
    ]);

    $response = $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Renamed Luxury Studio',
            'description' => 'Updated full-service wedding planning.',
            'contact_number' => '09171234567',
            'address' => 'Makati City, Metro Manila',
            'years_of_experience' => 6,
            'facebook_page' => 'facebook.com/renamedluxury',
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'))
        ->assertSessionHas('success', 'Your business profile has been updated.');

    $profile->refresh();
    expect($profile->business_name)->toBe('Renamed Luxury Studio');
    expect($profile->description)->toBe('Updated full-service wedding planning.');
    expect($profile->address)->toBe('Makati City, Metro Manila');
    expect($profile->years_of_experience)->toBe(6);
    expect($profile->facebook_page)->toBe('facebook.com/renamedluxury');
    expect($profile->status)->toBe('approved');
    expect($profile->is_featured)->toBeTrue();
    expect($profile->featured_score)->toBe(92.5);

    // No re-review notification should be sent to admin for an approved supplier's normal edit
    expect($admin->notifications()->count())->toBe(0);

    // Approved features remain accessible
    $this->actingAs($supplier)->get(route('supplier.packages.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.services.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.portfolio.index'))->assertOk();
    $this->actingAs($supplier)->get(route('supplier.bookings.index'))->assertOk();
});

test('approved supplier changing profile picture and cover photo remains approved', function () {
    Storage::fake('public');

    $supplier = User::factory()->create(['role' => 'supplier']);
    $oldPicture = 'supplier-profiles/old-logo.png';
    Storage::disk('public')->put($oldPicture, 'old-image-content');

    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Visuals Co.',
        'profile_picture' => $oldPicture,
        'status' => 'approved',
    ]);

    $response = $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Visuals Co.',
            'profile_picture' => createFakePngUpload('new-logo.png'),
            'cover_photo' => createFakePngUpload('new-cover.png'),
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'));

    $profile->refresh();
    expect($profile->status)->toBe('approved');
    expect($profile->profile_picture)->not->toBe($oldPicture);
    expect($profile->profile_picture)->toStartWith('supplier-profiles/');
    expect($profile->cover_photo)->toStartWith('supplier-covers/');

    Storage::disk('public')->assertMissing($oldPicture);
    Storage::disk('public')->assertExists($profile->profile_picture);
    Storage::disk('public')->assertExists($profile->cover_photo);
});

test('approved supplier updating categories and contact details remains approved', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    $catA = SupplierCategory::create(['name' => 'Catering', 'is_active' => true]);
    $catB = SupplierCategory::create(['name' => 'Florist', 'is_active' => true]);
    $catC = SupplierCategory::create(['name' => 'Photography', 'is_active' => true]);

    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Bloom & Feast',
        'contact_number' => '09170000001',
        'address' => 'Quezon City',
        'status' => 'approved',
    ]);
    $profile->categories()->sync([$catA->id]);

    $response = $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Bloom & Feast',
            'contact_number' => '09189998877',
            'address' => 'BGC, Taguig City',
            'supplier_category_ids' => [$catB->id, $catC->id],
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'));

    $profile->refresh()->load('categories');
    expect($profile->status)->toBe('approved');
    expect($profile->contact_number)->toBe('09189998877');
    expect($profile->address)->toBe('BGC, Taguig City');
    expect($profile->categories->pluck('id')->all())->toEqualCanonicalizing([$catB->id, $catC->id]);
});

test('pending supplier editing profile remains pending and cannot self-approve', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);
    $category = SupplierCategory::create(['name' => 'Sound & Lights', 'is_active' => true]);

    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Initial Sound Co',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Updated Sound Co',
            'contact_number' => '09175551234',
            'address' => 'Pasig City',
            'supplier_category_ids' => [$category->id],
            'status' => 'approved',
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'))
        ->assertSessionHas('success', 'Your profile has been submitted for review.');

    $profile->refresh()->load('categories');
    expect($profile->business_name)->toBe('Updated Sound Co');
    expect($profile->status)->toBe('pending');
    expect($profile->categories->pluck('id')->all())->toBe([$category->id]);
    expect($admin->notifications()->count())->toBe(1);

    // Still blocked from approved supplier features
    $this->actingAs($supplier)
        ->get(route('supplier.packages.index'))
        ->assertRedirect(route('supplier.dashboard'));
});

test('rejected supplier editing and resubmitting enters pending review until admin approves', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);

    $profile = SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Incomplete Events',
        'status' => 'rejected',
        'rejection_reason' => 'Missing contact details and business description',
    ]);

    $response = $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Complete Events Co',
            'description' => 'Full wedding coordination and styling services.',
            'contact_number' => '09178889900',
            'address' => 'Cebu City',
            'status' => 'approved',
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('supplier.settings'))
        ->assertSessionHas('success', 'Your profile has been submitted for review.');

    $profile->refresh();
    expect($profile->business_name)->toBe('Complete Events Co');
    expect($profile->status)->toBe('pending');
    expect($profile->rejection_reason)->toBeNull();
    expect($admin->notifications()->count())->toBe(1);

    // Still cannot access approved features before admin re-approval
    $this->actingAs($supplier)
        ->get(route('supplier.packages.index'))
        ->assertRedirect(route('supplier.dashboard'));

    // Admin approves resubmitted profile
    $this->actingAs($admin)
        ->post(route('admin.suppliers.approve', $profile->id))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $profile->refresh();
    expect($profile->status)->toBe('approved');
    $this->actingAs($supplier->fresh())->get(route('supplier.packages.index'))->assertOk();
});

test('supplier settings page loads with profile status and business-profile route redirects cleanly', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Elegance Planners',
        'status' => 'approved',
    ]);

    $this->actingAs($supplier)
        ->get(route('supplier.business-profile.edit'))
        ->assertRedirect(route('supplier.settings'));

    $this->actingAs($supplier)
        ->get(route('supplier.settings'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Supplier/Settings/Index')
            ->where('profile.status', 'approved')
            ->where('profile.business_name', 'Elegance Planners')
        );
});
