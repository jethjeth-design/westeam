<?php

use App\Models\EventCategory;
use App\Models\Package;
use App\Models\Service;
use App\Models\SupplierProfile;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('public supplier profile loads active services, individual packages, and applicable team packages', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Lumiere Events Studio',
        'status' => 'approved',
        'is_featured' => true,
    ]);

    $coordinator = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $coordinator->id,
        'business_name' => 'Premier Team Coordinators',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Wedding', 'is_active' => true]);

    $service = Service::create([
        'supplier_id' => $supplier->id,
        'name' => 'Full Day Photography',
        'price' => 25000,
        'description' => '10-hour event coverage with two photographers.',
        'is_active' => true,
    ]);

    Service::create([
        'supplier_id' => $supplier->id,
        'name' => 'Hidden Inactive Service',
        'price' => 5000,
        'is_active' => false,
    ]);

    $individualPackage = Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $category->id,
        'name' => 'Silver Photo Package',
        'price' => 45000,
        'description' => 'Complete wedding photography package.',
        'is_active' => true,
    ]);

    $team = Team::create([
        'coordinator_id' => $coordinator->id,
        'name' => 'Dream Makers Collective',
        'description' => 'Multi-supplier wedding collective.',
    ]);

    TeamMember::create([
        'team_id' => $team->id,
        'supplier_id' => $supplier->id,
        'role' => 'Photographer',
        'status' => 'accepted',
    ]);

    $teamPackage = Package::create([
        'supplier_id' => $coordinator->id,
        'team_id' => $team->id,
        'event_category_id' => $category->id,
        'name' => 'All-In Dream Wedding',
        'price' => 150000,
        'description' => 'Coordinated photo, styling, and planning team bundle.',
        'is_active' => true,
    ]);

    $this->get(route('suppliers.show', $supplier->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Public/Suppliers/Show')
            ->where('supplier.id', $supplier->id)
            ->where('supplier.profile.business_name', 'Lumiere Events Studio')
            ->has('supplier.services', 1)
            ->where('supplier.services.0.id', $service->id)
            ->where('supplier.services.0.name', 'Full Day Photography')
            ->has('supplier.packages', 2)
            ->where('supplier.packages.0.id', $individualPackage->id)
            ->where('supplier.packages.1.id', $teamPackage->id)
            ->where('supplier.packages.1.team.name', 'Dream Makers Collective')
        );
});

test('guest clicking book now on a supplier service redirects to customer login, preserves service ID, and preselects service after login', function () {
    $customer = User::factory()->create(['role' => 'customer', 'password' => bcrypt('password123')]);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Artisan Catering Co.',
        'status' => 'approved',
    ]);

    $service = Service::create([
        'supplier_id' => $supplier->id,
        'name' => 'Gourmet Buffet Setup',
        'category' => 'Catering',
        'price' => 38500,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['service_id' => $service->id]);

    // 1. Guest clicks Book Now -> redirected to customer login
    $this->get($bookUrl)->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe($bookUrl);

    // Login screen receives service booking context and customer registration link preserves service_id
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Login')
            ->where('bookingItem.type', 'service')
            ->where('bookingItem.id', $service->id)
            ->where('bookingItem.name', 'Gourmet Buffet Setup')
        );

    // 2. Customer logs in -> redirected to booking page with service preselected
    $this->post(route('login'), [
        'email' => $customer->email,
        'password' => 'password123',
    ])->assertRedirect($bookUrl);

    // 3. Booking page renders correct supplier, service name, and price without auto-confirming booking
    $this->actingAs($customer)
        ->get($bookUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('defaultBookingType', 'service')
            ->where('initialItem.supplier_id', $supplier->id)
            ->where('initialItem.supplier_name', 'Artisan Catering Co.')
            ->where('initialItem.item_type', 'service')
            ->where('initialItem.item_id', $service->id)
            ->where('initialItem.item_name', 'Gourmet Buffet Setup')
            ->where('initialItem.unit_price', 38500)
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('guest clicking book now on a supplier package redirects to customer login, supports customer registration, and preselects package', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Velvet Bloom Styling',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Debut', 'is_active' => true]);

    $package = Package::create([
        'supplier_id' => $supplier->id,
        'event_category_id' => $category->id,
        'name' => 'Enchanted Debut Styling',
        'price' => 54000,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['package_id' => $package->id]);

    $this->get($bookUrl)->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe($bookUrl);

    $this->get(route('register', ['package_id' => $package->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            ->where('bookingItem.type', 'package')
            ->where('bookingItem.id', $package->id)
            ->where('bookingItem.name', 'Enchanted Debut Styling')
        );

    $this->post(route('register'), [
        'name' => 'Debut Client',
        'email' => 'debutclient@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'package_id' => $package->id,
    ])->assertRedirect($bookUrl);

    $customer = User::where('email', 'debutclient@example.com')->firstOrFail();

    $this->actingAs($customer)
        ->get($bookUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('defaultBookingType', 'supplier_package')
            ->where('initialItem.supplier_id', $supplier->id)
            ->where('initialItem.supplier_name', 'Velvet Bloom Styling')
            ->where('initialItem.item_type', 'package')
            ->where('initialItem.item_id', $package->id)
            ->where('initialItem.item_name', 'Enchanted Debut Styling')
            ->where('initialItem.unit_price', 54000)
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});

test('guest registering as customer from service booking preserves service ID and redirects to preselected booking page', function () {
    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Soundwave Pro Audio',
        'status' => 'approved',
    ]);

    $service = Service::create([
        'supplier_id' => $supplier->id,
        'name' => 'Full Lights & Sound Rig',
        'price' => 22000,
        'is_active' => true,
    ]);

    $bookUrl = route('customer.bookings.create', ['service_id' => $service->id]);

    $this->get($bookUrl)->assertRedirect(route('login'));

    $this->get(route('register', ['service_id' => $service->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            ->where('bookingItem.type', 'service')
            ->where('bookingItem.id', $service->id)
            ->where('bookingItem.name', 'Full Lights & Sound Rig')
        );

    $this->post(route('register'), [
        'name' => 'Service Client',
        'email' => 'serviceclient@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'service_id' => $service->id,
    ])->assertRedirect($bookUrl);

    $customer = User::where('email', 'serviceclient@example.com')->firstOrFail();

    $this->actingAs($customer)
        ->get($bookUrl)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('defaultBookingType', 'service')
            ->where('initialItem.supplier_id', $supplier->id)
            ->where('initialItem.supplier_name', 'Soundwave Pro Audio')
            ->where('initialItem.item_id', $service->id)
            ->where('initialItem.item_name', 'Full Lights & Sound Rig')
            ->where('initialItem.unit_price', 22000)
        );
});

test('authenticated customer clicking book now on supplier service or package goes directly to booking page with correct details', function () {
    $customer = User::factory()->create(['role' => 'customer']);

    $supplier = User::factory()->create(['role' => 'supplier']);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Grand Gala Planners',
        'status' => 'approved',
    ]);

    $category = EventCategory::create(['name' => 'Corporate', 'is_active' => true]);

    $service = Service::create([
        'supplier_id' => $supplier->id,
        'name' => 'On-The-Day Coordination',
        'price' => 18000,
        'is_active' => true,
    ]);

    $team = Team::create([
        'coordinator_id' => $supplier->id,
        'name' => 'Gala Dream Team',
        'description' => 'Full corporate production team',
    ]);

    $teamPackage = Package::create([
        'supplier_id' => $supplier->id,
        'team_id' => $team->id,
        'event_category_id' => $category->id,
        'name' => 'Executive Summit Package',
        'price' => 110000,
        'is_active' => true,
    ]);

    // Direct booking for service
    $this->actingAs($customer)
        ->get(route('customer.bookings.create', ['service_id' => $service->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('defaultBookingType', 'service')
            ->where('initialItem.supplier_id', $supplier->id)
            ->where('initialItem.supplier_name', 'Grand Gala Planners')
            ->where('initialItem.item_type', 'service')
            ->where('initialItem.item_id', $service->id)
            ->where('initialItem.item_name', 'On-The-Day Coordination')
            ->where('initialItem.unit_price', 18000)
        );

    // Direct booking for team package
    $this->actingAs($customer)
        ->get(route('customer.bookings.create', ['package_id' => $teamPackage->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Customer/Bookings/Create')
            ->where('defaultBookingType', 'team_package')
            ->where('defaultTeamId', $team->id)
            ->where('initialItem.supplier_id', $supplier->id)
            ->where('initialItem.supplier_name', 'Gala Dream Team (Coordinated by Grand Gala Planners)')
            ->where('initialItem.item_type', 'team_package')
            ->where('initialItem.item_id', $teamPackage->id)
            ->where('initialItem.item_name', 'Executive Summit Package')
            ->where('initialItem.unit_price', 110000)
        );

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseCount('payments', 0);
});
