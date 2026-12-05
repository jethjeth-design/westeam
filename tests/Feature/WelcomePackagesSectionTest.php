<?php

use App\Models\EventCategory;
use App\Models\Package;
use App\Models\Service;
use App\Models\SupplierProfile;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public homepage displays top packages and does not include curated packages browse props', function () {
    $approvedSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $approvedSupplier->id,
        'business_name' => 'Royal Events Co.',
        'status' => 'approved',
    ]);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $topPackage = Package::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Platinum Top Wedding',
        'price' => 88000,
        'is_active' => true,
        'is_top_package' => true,
        'is_featured' => true,
    ]);

    Package::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Standard Package',
        'price' => 22000,
        'is_active' => true,
        'is_top_package' => false,
        'is_featured' => false,
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->has('topPackages', 1)
            ->where('topPackages.0.id', $topPackage->id)
            ->where('topPackages.0.name', 'Platinum Top Wedding')
            ->where('topPackages.0.supplier_name', 'Royal Events Co.')
            ->where('topPackages.0.event_category', 'Wedding')
            ->missing('packages')
            ->missing('packageCategories')
            ->missing('packageFilters')
        );
});

test('public packages page loads active individual and team packages from approved suppliers only', function () {
    $approvedSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $approvedSupplier->id,
        'business_name' => 'Royal Events Co.',
        'status' => 'approved',
    ]);

    $pendingSupplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $pendingSupplier->id,
        'business_name' => 'Pending Events Co.',
        'status' => 'pending',
    ]);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $service = Service::create([
        'supplier_id' => $approvedSupplier->id,
        'name' => 'Bridal Bouquet',
        'price' => 5000,
        'is_active' => true,
    ]);

    $individualPackage = Package::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Silver Wedding Package',
        'price' => 35000,
        'inclusions' => 'Full ceremony coverage and bouquet',
        'is_active' => true,
        'is_top_package' => true,
    ]);
    $individualPackage->services()->attach($service->id);

    $team = Team::create([
        'coordinator_id' => $approvedSupplier->id,
        'name' => 'Dream Team Collective',
        'description' => 'All-in wedding specialists',
    ]);

    Package::create([
        'supplier_id' => $approvedSupplier->id,
        'team_id' => $team->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'All-In Grand Team Package',
        'price' => 120000,
        'is_active' => true,
    ]);

    Package::create([
        'supplier_id' => $approvedSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Inactive Package',
        'price' => 15000,
        'is_active' => false,
    ]);

    Package::create([
        'supplier_id' => $pendingSupplier->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Unapproved Supplier Package',
        'price' => 25000,
        'is_active' => true,
    ]);

    $this->get(route('packages.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Public/Packages/Index')
            ->has('packages.data', 2)
            ->where('packages.total', 2)
            ->has('eventCategories', 1)
            ->has('approvedSuppliers', 1)
            ->has('curatedPackages', 1)
            ->where('curatedPackages.0.id', $individualPackage->id)
        );
});

test('public packages page supports package type tabs, curated filter, search, filters, sorting, selected package, and empty state', function () {
    $supplierA = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplierA->id,
        'business_name' => 'Alpha Weddings',
        'status' => 'approved',
    ]);

    $supplierB = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplierB->id,
        'business_name' => 'Beta Birthdays',
        'status' => 'approved',
    ]);

    $weddingCategory = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);
    $birthdayCategory = EventCategory::create(['name' => 'Birthday', 'is_active' => true]);

    $individualPackage = Package::create([
        'supplier_id' => $supplierA->id,
        'event_category_id' => $weddingCategory->id,
        'name' => 'Intimate Garden Wedding',
        'price' => 18000,
        'inclusions' => 'Drone video and floral arch',
        'is_active' => true,
        'is_featured' => true,
    ]);

    $team = Team::create([
        'coordinator_id' => $supplierB->id,
        'name' => 'Party Squad Collective',
        'description' => 'Complete party team',
    ]);

    $teamPackage = Package::create([
        'supplier_id' => $supplierB->id,
        'team_id' => $team->id,
        'event_category_id' => $birthdayCategory->id,
        'name' => 'Grand Milestone Bash',
        'price' => 75000,
        'inclusions' => 'Catering, DJ, and photobooth',
        'is_active' => true,
    ]);

    // Tab: Individual Vendor Packages
    $this->get(route('packages.index', ['package_type' => 'individual']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Public/Packages/Index')
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $individualPackage->id)
        );

    // Tab: Team Packages
    $this->get(route('packages.index', ['package_type' => 'team']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $teamPackage->id)
        );

    // Tab: Curated Picks
    $this->get(route('packages.index', ['package_type' => 'curated']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $individualPackage->id)
        );

    // Search by team name, inclusions, or included service name
    $this->get(route('packages.index', ['search' => 'Party Squad']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $teamPackage->id)
        );

    $this->get(route('packages.index', ['search' => 'Drone video']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $individualPackage->id)
        );

    $service = Service::create([
        'supplier_id' => $supplierA->id,
        'name' => 'Drone Aerial Highlights',
        'price' => 4500,
        'is_active' => true,
    ]);
    $individualPackage->services()->attach($service->id);

    $this->get(route('packages.index', ['search' => 'Aerial Highlights']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $individualPackage->id)
        );

    // Filter by category, supplier, and price range
    $this->get(route('packages.index', [
        'category' => $birthdayCategory->id,
        'supplier_id' => $supplierB->id,
        'price_range' => '50k_100k',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 1)
            ->where('packages.data.0.id', $teamPackage->id)
        );

    // Sort by price descending
    $this->get(route('packages.index', ['sort' => 'price_desc']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 2)
            ->where('packages.data.0.id', $teamPackage->id)
            ->where('packages.data.1.id', $individualPackage->id)
        );

    // Pre-open selected package when linked from homepage Top Packages
    $this->get(route('packages.index', ['package_id' => $individualPackage->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedPackage.id', $individualPackage->id)
            ->where('selectedPackage.name', 'Intimate Garden Wedding')
        );

    // Empty state when no packages match
    $this->get(route('packages.index', ['search' => 'NonExistentPackageXYZ']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('packages.data', 0)
            ->where('packages.total', 0)
        );
});

test('guest clicking book now is redirected to customer login and returns to booking page with package preselected after login', function () {
    $customer = User::factory()->create(['role' => 'customer', 'password' => bcrypt('password123')]);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Prestige Weddings',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $package = Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $category->id,
        'name' => 'Diamond Wedding Package',
        'price' => 95000,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['package_id' => $package->id]);

    $this->get($bookUrl)->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe($bookUrl);

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Login')
            ->where('bookingPackage.id', $package->id)
            ->where('bookingPackage.name', 'Diamond Wedding Package')
        );

    $this->post(route('login'), [
        'email' => $customer->email,
        'password' => 'password123',
    ])->assertRedirect($bookUrl);

    $this->actingAs($customer)
        ->get($bookUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('initialItem.item_id', $package->id)
            ->where('initialItem.item_name', 'Diamond Wedding Package')
            ->where('defaultBookingType', 'supplier_package')
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('guest clicking book now and registering as customer preserves package and redirects to booking page', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Signature Celebrations',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Debut', 'is_active' => true]);

    $package = Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $category->id,
        'name' => 'Royal Debut Package',
        'price' => 65000,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['package_id' => $package->id]);

    $this->get($bookUrl)->assertRedirect(route('login'));

    $this->get(route('register', ['package_id' => $package->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            ->where('bookingPackage.id', $package->id)
            ->where('bookingPackage.name', 'Royal Debut Package')
        );

    $this->post(route('register'), [
        'name' => 'New Customer',
        'email' => 'newcustomer@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect($bookUrl);

    $newCustomer = User::where('email', 'newcustomer@example.com')->first();
    expect($newCustomer)->not->toBeNull();
    expect($newCustomer->role)->toBe('customer');

    $this->actingAs($newCustomer)
        ->get($bookUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('initialItem.item_id', $package->id)
            ->where('initialItem.item_name', 'Royal Debut Package')
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('authenticated customer clicking book now goes directly to booking page with individual or team package preselected', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Elite Events',
        'status' => 'approved',
    ]);

    $team = Team::create([
        'coordinator_id' => $supplier->id,
        'name' => 'Elite Collective',
        'description' => 'Team packages',
    ]);

    $category = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $teamPackage = Package::create([
        'supplier_id' => $supplier->id,
        'team_id' => $team->id,
        'event_category_id' => $category->id,
        'name' => 'All-Star Team Package',
        'price' => 140000,
        'is_active' => true,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.bookings.create', ['package_id' => $teamPackage->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('initialItem.item_id', $teamPackage->id)
            ->where('initialItem.item_name', 'All-Star Team Package')
            ->where('defaultBookingType', 'team_package')
            ->where('defaultTeamId', $team->id)
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('non-customer authenticating while package booking is intended does not redirect to customer booking page', function () {
    $supplier = User::factory()->create(['role' => 'supplier', 'password' => bcrypt('password123')]);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Vendor Co.',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $package = Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $category->id,
        'name' => 'Gold Package',
        'price' => 45000,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['package_id' => $package->id]);
    $this->get($bookUrl)->assertRedirect(route('login'));

    $this->post(route('login'), [
        'email' => $supplier->email,
        'password' => 'password123',
    ])->assertRedirect(route('dashboard', absolute: false));
});
