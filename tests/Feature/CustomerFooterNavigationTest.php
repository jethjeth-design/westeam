<?php

use App\Models\EventCategory;
use App\Models\Package;
use App\Models\SupplierCategory;
use App\Models\SupplierPortfolio;
use App\Models\SupplierProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login from customer gallery and event categories routes', function () {
    $this->get(route('customer.gallery.index'))->assertRedirect(route('login'));
    $this->get(route('customer.event-categories.index'))->assertRedirect(route('login'));
});

test('non-customer roles cannot access customer gallery or event categories routes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);

    $this->actingAs($admin)->get(route('customer.gallery.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('customer.event-categories.index'))->assertForbidden();

    $this->actingAs($supplier)->get(route('customer.gallery.index'))->assertForbidden();
    $this->actingAs($supplier)->get(route('customer.event-categories.index'))->assertForbidden();
});

test('authenticated customer can view customer gallery with approved supplier portfolios', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $approvedSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $approvedSupplier->id,
        'business_name' => 'Golden Lens Studio',
        'status' => 'approved',
    ]);

    $pendingSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $pendingSupplier->id,
        'business_name' => 'Pending Studio',
        'status' => 'pending',
    ]);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    SupplierPortfolio::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'title' => 'Garden Ceremony Highlights',
        'is_published' => true,
    ]);

    SupplierPortfolio::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'title' => 'Unpublished Draft',
        'is_published' => false,
    ]);

    SupplierPortfolio::create([
        'supplier_id' => $pendingSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'title' => 'Pending Vendor Work',
        'is_published' => true,
    ]);

    $response = $this->actingAs($customer)->get(route('customer.gallery.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Customer/Gallery/Index')
        ->has('portfolios.data', 1)
        ->where('portfolios.data.0.title', 'Garden Ceremony Highlights')
        ->where('portfolios.data.0.supplier.id', $approvedSupplier->id)
    );
});

test('authenticated customer can view customer event categories page', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    EventCategory::create(['name' => 'Wedding', 'is_active' => true]);
    EventCategory::create(['name' => 'Birthday', 'is_active' => true]);

    $response = $this->actingAs($customer)->get(route('customer.event-categories.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Customer/Events/Categories')
        ->has('categories', 2)
    );
});

test('customer supplier directory supports filtering by event category name from footer links', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $weddingSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $weddingSupplier->id,
        'business_name' => 'EverAfter Weddings',
        'status' => 'approved',
    ]);

    $corporateSupplier = User::factory()->create(['role' => 'supplier']);
    $corporateProfile = SupplierProfile::create([
        'user_id' => $corporateSupplier->id,
        'business_name' => 'Summit Audio Co.',
        'status' => 'approved',
    ]);

    $supplierCategory = SupplierCategory::create(['name' => 'Audio Visual', 'is_active' => true]);
    $corporateProfile->categories()->attach($supplierCategory->id);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);
    Package::create([
        'supplier_id' => $weddingSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Classic Wedding Package',
        'price' => 50000,
        'is_active' => true,
    ]);

    // Filter by event category name (as used in customer footer links)
    $weddingResponse = $this->actingAs($customer)->get(route('customer.suppliers.index', ['category' => 'Wedding']));
    $weddingResponse->assertOk();
    $weddingResponse->assertInertia(fn ($page) => $page
        ->component('Customer/Suppliers/Index')
        ->has('suppliers.data', 1)
        ->where('suppliers.data.0.business_name', 'EverAfter Weddings')
    );

    // Filter by numeric supplier category ID (from directory dropdown)
    $numericResponse = $this->actingAs($customer)->get(route('customer.suppliers.index', ['category' => $supplierCategory->id]));
    $numericResponse->assertOk();
    $numericResponse->assertInertia(fn ($page) => $page
        ->component('Customer/Suppliers/Index')
        ->has('suppliers.data', 1)
        ->where('suppliers.data.0.business_name', 'Summit Audio Co.')
    );
});

test('customer packages supports filtering by event category name', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Celebration Planners',
        'status' => 'approved',
    ]);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);
    $birthdayCategory = EventCategory::create(['name' => 'Birthday', 'is_active' => true]);

    Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Royal Wedding Package',
        'price' => 80000,
        'is_active' => true,
    ]);

    Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $birthdayCategory->id,
        'name' => 'Milestone Birthday Bash',
        'price' => 25000,
        'is_active' => true,
    ]);

    $response = $this->actingAs($customer)->get(route('customer.packages.index', ['category' => 'Wedding']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Customer/Packages/Index')
        ->has('packages.data', 1)
        ->where('packages.data.0.name', 'Royal Wedding Package')
    );
});

test('authenticated customer can view customer supplier profile page and public routes remain intact', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Premier Florals',
        'status' => 'approved',
    ]);

    $this->actingAs($customer)
        ->get(route('customer.suppliers.show', $supplier->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Suppliers/Show')
            ->where('supplier.id', $supplier->id)
        );

    // Public homepage, gallery, and events remain intact
    $this->get(route('home'))->assertOk()->assertInertia(fn ($page) => $page->component('Welcome'));
    $this->get(route('gallery.index'))->assertOk()->assertInertia(fn ($page) => $page->component('Public/Gallery/Index'));
    $this->get(route('events.index'))->assertOk()->assertInertia(fn ($page) => $page->component('Public/Events/Index'));
});
