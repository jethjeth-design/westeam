<?php

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\EventCategory;
use App\Models\Package;
use App\Models\Payment;
use App\Models\SupplierProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

function createActivityTestPng(string $filename = 'receipt.png'): UploadedFile
{
    $pngBinary = base64_decode(
        'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
    );

    return UploadedFile::fake()->createWithContent($filename, $pngBinary);
}

test('records login and logout activities with user details, role, ip address, and timestamps across roles', function () {
    $customer = User::factory()->create([
        'name' => 'Clara Customer',
        'role' => 'customer',
        'password' => Hash::make('StrongPass!1'),
    ]);

    $supplier = User::factory()->create([
        'name' => 'Sam Partner',
        'role' => 'supplier',
        'password' => Hash::make('StrongPass!1'),
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Sam Studio',
        'status' => 'approved',
    ]);

    $admin = User::factory()->create([
        'name' => 'Ada Admin',
        'role' => 'admin',
        'password' => Hash::make('StrongPass!1'),
    ]);

    foreach ([$customer, $supplier, $admin] as $account) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.15'])
            ->post(route('login'), [
                'email' => $account->email,
                'password' => 'StrongPass!1',
            ])
            ->assertRedirect();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.15'])
            ->post(route('logout'))
            ->assertRedirect('/');
    }

    foreach ([$customer, $supplier, $admin] as $account) {
        $loginLog = ActivityLog::where('user_id', $account->id)
            ->where('activity_type', 'login')
            ->first();

        $logoutLog = ActivityLog::where('user_id', $account->id)
            ->where('activity_type', 'logout')
            ->first();

        expect($loginLog)->not->toBeNull();
        expect($loginLog->user_name)->toBe($account->name);
        expect($loginLog->user_role)->toBe($account->role);
        expect($loginLog->ip_address)->toBe('203.0.113.15');
        expect($loginLog->is_suspicious)->toBeFalse();
        expect($loginLog->created_at)->not->toBeNull();

        expect($logoutLog)->not->toBeNull();
        expect($logoutLog->user_name)->toBe($account->name);
        expect($logoutLog->user_role)->toBe($account->role);
        expect($logoutLog->ip_address)->toBe('203.0.113.15');
        expect($logoutLog->is_suspicious)->toBeFalse();
    }
});

test('records failed login attempts and flags repeated failures and lockout as suspicious without leaking passwords', function () {
    $user = User::factory()->create([
        'name' => 'Target Account',
        'email' => 'target@example.com',
        'role' => 'customer',
        'password' => Hash::make('StrongPass!1'),
    ]);

    // Attempts 1 and 2: logged as failed_login, not yet suspicious
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->post(route('login'), [
                'email' => 'target@example.com',
                'password' => 'WrongPass!99',
            ])
            ->assertSessionHasErrors('email');
    }

    $logs = ActivityLog::where('activity_type', 'failed_login')->orderBy('id')->get();
    expect($logs)->toHaveCount(2);
    expect($logs[0]->is_suspicious)->toBeFalse();
    expect($logs[1]->is_suspicious)->toBeFalse();
    expect($logs[0]->user_id)->toBe($user->id);
    expect($logs[0]->user_role)->toBe('customer');
    expect($logs[0]->ip_address)->toBe('198.51.100.42');

    // Attempt 3: reaches suspicious threshold (3 in 15 mins)
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
        ->post(route('login'), [
            'email' => 'target@example.com',
            'password' => 'WrongPass!99',
        ])
        ->assertSessionHasErrors('email');

    $thirdLog = ActivityLog::where('activity_type', 'failed_login')->latest('id')->first();
    expect($thirdLog)->not->toBeNull();
    expect($thirdLog->is_suspicious)->toBeTrue();
    expect($thirdLog->metadata['recent_attempts'])->toBe(3);

    // Attempts 4, 5, and 6 (6th triggers Breeze rate-limit Lockout)
    for ($attempt = 4; $attempt <= 6; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.42'])
            ->post(route('login'), [
                'email' => 'target@example.com',
                'password' => 'WrongPass!99',
            ])
            ->assertSessionHasErrors('email');
    }

    $lockoutLog = ActivityLog::where('activity_type', 'failed_login')
        ->where('is_suspicious', true)
        ->latest('id')
        ->first();

    expect($lockoutLog)->not->toBeNull();
    expect($lockoutLog->metadata['lockout'] ?? false)->toBeTrue();

    // Verify no plain-text password was ever stored in any activity log
    $allLogs = ActivityLog::all();
    foreach ($allLogs as $log) {
        expect($log->description)->not->toContain('WrongPass!99');
        expect(json_encode($log->metadata))->not->toContain('WrongPass!99');
    }
});

test('records booking creation, supplier booking update, and booking cancellation activities', function () {
    Mail::fake();

    $customer = User::factory()->create([
        'name' => 'Miguel Customer',
        'role' => 'customer',
    ]);

    $supplier = User::factory()->create([
        'name' => 'Luna Events',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Luna Events Co.',
        'status' => 'approved',
    ]);

    $this->actingAs($customer)
        ->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])
        ->post(route('customer.bookings.store'), [
            'booking_type' => 'service',
            'event_name' => 'Golden Gala',
            'event_date' => now()->addDays(15)->toDateString(),
            'event_location' => 'Manila Hotel',
            'items' => [
                [
                    'supplier_id' => $supplier->id,
                    'item_type' => 'service',
                    'item_name' => 'Full Styling',
                    'unit_price' => 25000,
                ],
            ],
        ])
        ->assertRedirect(route('customer.bookings.index'));

    $booking = Booking::latest('id')->firstOrFail();
    $item = $booking->items()->firstOrFail();

    $createdLog = ActivityLog::where('activity_type', 'booking_created')->first();
    expect($createdLog)->not->toBeNull();
    expect($createdLog->user_id)->toBe($customer->id);
    expect($createdLog->user_name)->toBe('Miguel Customer');
    expect($createdLog->user_role)->toBe('customer');
    expect($createdLog->ip_address)->toBe('192.0.2.50');
    expect($createdLog->description)->toContain($booking->booking_reference);

    // Supplier accepts booking item -> booking_updated
    $this->actingAs($supplier)
        ->post(route('supplier.bookings.items.accept', $item->id))
        ->assertRedirect();

    $updatedLog = ActivityLog::where('activity_type', 'booking_updated')->first();
    expect($updatedLog)->not->toBeNull();
    expect($updatedLog->user_id)->toBe($supplier->id);
    expect($updatedLog->user_role)->toBe('supplier');

    // Customer cancels booking -> booking_cancelled
    $this->actingAs($customer)
        ->post(route('customer.bookings.cancel', $booking->id))
        ->assertRedirect();

    $cancelledLog = ActivityLog::where('activity_type', 'booking_cancelled')->first();
    expect($cancelledLog)->not->toBeNull();
    expect($cancelledLog->user_id)->toBe($customer->id);
    expect($cancelledLog->user_role)->toBe('customer');
    expect($cancelledLog->description)->toContain($booking->booking_reference);
});

test('records package creation, update, and deletion activities by approved supplier', function () {
    $supplier = User::factory()->create([
        'name' => 'Solis Catering',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Solis Catering',
        'status' => 'approved',
    ]);

    $category = EventCategory::create([
        'name' => 'Wedding',
        'is_active' => true,
    ]);

    $this->actingAs($supplier)
        ->post(route('supplier.packages.store'), [
            'name' => 'Silver Wedding Package',
            'event_category_id' => $category->id,
            'price' => 50000,
            'description' => 'Catering for 100 guests',
            'is_active' => true,
        ])
        ->assertRedirect(route('supplier.packages.index'));

    $package = Package::latest('id')->firstOrFail();

    $createLog = ActivityLog::where('activity_type', 'package_created')->first();
    expect($createLog)->not->toBeNull();
    expect($createLog->user_id)->toBe($supplier->id);
    expect($createLog->user_role)->toBe('supplier');
    expect($createLog->description)->toContain('Silver Wedding Package');

    $this->actingAs($supplier)
        ->put(route('supplier.packages.update', $package->id), [
            'name' => 'Gold Wedding Package',
            'event_category_id' => $category->id,
            'price' => 75000,
            'description' => 'Updated full banquet',
            'is_active' => true,
        ])
        ->assertRedirect(route('supplier.packages.index'));

    $updateLog = ActivityLog::where('activity_type', 'package_updated')->first();
    expect($updateLog)->not->toBeNull();
    expect($updateLog->user_id)->toBe($supplier->id);
    expect($updateLog->description)->toContain('Gold Wedding Package');

    $this->actingAs($supplier)
        ->delete(route('supplier.packages.destroy', $package->id))
        ->assertRedirect(route('supplier.packages.index'));

    $deleteLog = ActivityLog::where('activity_type', 'package_deleted')->first();
    expect($deleteLog)->not->toBeNull();
    expect($deleteLog->user_id)->toBe($supplier->id);
    expect($deleteLog->description)->toContain('Gold Wedding Package');
});

test('records profile, password change, password reset, and supplier business profile changes', function () {
    $customer = User::factory()->create([
        'name' => 'Nina Customer',
        'email' => 'nina@example.com',
        'role' => 'customer',
        'password' => Hash::make('OldPass!1'),
    ]);

    // Account profile update
    $this->actingAs($customer)
        ->patch(route('profile.update'), [
            'name' => 'Nina Updated',
            'email' => 'nina@example.com',
        ])
        ->assertRedirect(route('profile.edit'));

    // Password change
    $this->actingAs($customer)
        ->put(route('password.update'), [
            'current_password' => 'OldPass!1',
            'password' => 'NewPass!2',
            'password_confirmation' => 'NewPass!2',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $profileLog = ActivityLog::where('user_id', $customer->id)
        ->where('activity_type', 'profile_updated')
        ->first();
    $passwordLog = ActivityLog::where('user_id', $customer->id)
        ->where('activity_type', 'password_updated')
        ->first();

    expect($profileLog)->not->toBeNull();
    expect($passwordLog)->not->toBeNull();
    expect($passwordLog->user_role)->toBe('customer');

    // Password reset flow (executed as guest)
    $this->post(route('logout'))->assertRedirect('/');
    $token = Password::broker()->createToken($customer->fresh());
    $this->post(route('password.store'), [
        'token' => $token,
        'email' => 'nina@example.com',
        'password' => 'ResetPass!3',
        'password_confirmation' => 'ResetPass!3',
    ])->assertRedirect(route('login'));

    $resetLog = ActivityLog::where('user_id', $customer->id)
        ->where('activity_type', 'password_reset')
        ->first();
    expect($resetLog)->not->toBeNull();

    // Approved supplier business profile update
    $supplier = User::factory()->create([
        'name' => 'Vista Lights',
        'role' => 'supplier',
    ]);
    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Vista Lights',
        'status' => 'approved',
    ]);

    $this->actingAs($supplier)
        ->post(route('supplier.business-profile.update'), [
            'business_name' => 'Vista Pro Lights',
            'contact_number' => '09171234567',
        ])
        ->assertRedirect(route('supplier.settings'));

    $supplierProfileLog = ActivityLog::where('user_id', $supplier->id)
        ->where('activity_type', 'profile_updated')
        ->first();

    expect($supplierProfileLog)->not->toBeNull();
    expect($supplierProfileLog->user_role)->toBe('supplier');
    expect($supplierProfileLog->description)->toContain('Vista Pro Lights');
});

test('records customer payment submission and supplier payment rejection and verification', function () {
    Mail::fake();
    Storage::fake('public');

    $customer = User::factory()->create([
        'name' => 'Paolo Payer',
        'role' => 'customer',
    ]);

    $supplier = User::factory()->create([
        'name' => 'Prime Band',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Prime Band',
        'status' => 'approved',
    ]);

    $booking = Booking::create([
        'booking_reference' => 'BK-PAY-2026',
        'customer_id' => $customer->id,
        'booking_type' => 'service',
        'event_name' => 'Anniversary',
        'event_date' => now()->addDays(10)->toDateString(),
        'event_location' => 'Makati',
        'total_amount' => 10000,
        'overall_status' => 'accepted',
    ]);

    $bookingItem = BookingItem::create([
        'booking_id' => $booking->id,
        'supplier_id' => $supplier->id,
        'item_type' => 'service',
        'item_name' => 'Live Acoustic Band',
        'unit_price' => 10000,
        'status' => 'accepted',
    ]);

    // 1. Customer submits first payment
    $this->actingAs($customer)
        ->post(route('customer.payments.store'), [
            'booking_id' => $booking->id,
            'booking_item_id' => $bookingItem->id,
            'supplier_id' => $supplier->id,
            'payment_type' => 'downpayment',
            'amount' => 2000,
            'reference_number' => 'GCASH-111111',
            'receipt' => createActivityTestPng('receipt-1.png'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $firstPayment = Payment::latest('id')->firstOrFail();

    $submittedLog = ActivityLog::where('activity_type', 'payment_submitted')->first();
    expect($submittedLog)->not->toBeNull();
    expect($submittedLog->user_id)->toBe($customer->id);
    expect($submittedLog->user_role)->toBe('customer');
    expect($submittedLog->description)->toContain('GCASH-111111');

    // 2. Supplier rejects first payment
    $this->actingAs($supplier)
        ->post(route('supplier.payments.reject', $firstPayment->id), [
            'rejection_reason' => 'Reference number unreadable.',
        ])
        ->assertRedirect();

    $rejectedLog = ActivityLog::where('activity_type', 'payment_rejected')->first();
    expect($rejectedLog)->not->toBeNull();
    expect($rejectedLog->user_id)->toBe($supplier->id);
    expect($rejectedLog->user_role)->toBe('supplier');

    // 3. Customer submits second payment and supplier verifies it
    $this->actingAs($customer)
        ->post(route('customer.payments.store'), [
            'booking_id' => $booking->id,
            'booking_item_id' => $bookingItem->id,
            'supplier_id' => $supplier->id,
            'payment_type' => 'downpayment',
            'amount' => 2000,
            'reference_number' => 'GCASH-222222',
            'receipt' => createActivityTestPng('receipt-2.png'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $secondPayment = Payment::latest('id')->firstOrFail();

    $this->actingAs($supplier)
        ->post(route('supplier.payments.verify', $secondPayment->id))
        ->assertRedirect();

    $verifiedLog = ActivityLog::where('activity_type', 'payment_verified')->first();
    expect($verifiedLog)->not->toBeNull();
    expect($verifiedLog->user_id)->toBe($supplier->id);
    expect($verifiedLog->user_role)->toBe('supplier');
    expect($verifiedLog->description)->toContain('GCASH-222222');
});

test('records event partner approval and rejection activities performed by admin', function () {
    $admin = User::factory()->create([
        'name' => 'Super Admin',
        'role' => 'admin',
    ]);

    $supplierA = User::factory()->create(['role' => 'supplier']);
    $profileA = SupplierProfile::create([
        'user_id' => $supplierA->id,
        'business_name' => 'Approved Florist',
        'status' => 'pending',
    ]);

    $supplierB = User::factory()->create(['role' => 'supplier']);
    $profileB = SupplierProfile::create([
        'user_id' => $supplierB->id,
        'business_name' => 'Rejected Sounds',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.suppliers.approve', $profileA->id))
        ->assertRedirect();

    $approvedLog = ActivityLog::where('activity_type', 'supplier_approved')->first();
    expect($approvedLog)->not->toBeNull();
    expect($approvedLog->user_id)->toBe($admin->id);
    expect($approvedLog->user_role)->toBe('admin');
    expect($approvedLog->description)->toContain('Approved Florist');

    $this->actingAs($admin)
        ->post(route('admin.suppliers.reject', $profileB->id), [
            'rejection_reason' => 'Missing portfolio samples.',
        ])
        ->assertRedirect();

    $rejectedLog = ActivityLog::where('activity_type', 'supplier_rejected')->first();
    expect($rejectedLog)->not->toBeNull();
    expect($rejectedLog->user_id)->toBe($admin->id);
    expect($rejectedLog->user_role)->toBe('admin');
    expect($rejectedLog->description)->toContain('Rejected Sounds');
});

test('restricts activity logs page to admin and supports search, role, activity type, suspicious, and date filtering', function () {
    $admin = User::factory()->create(['name' => 'Root Admin', 'role' => 'admin']);
    $supplier = User::factory()->create(['name' => 'Partner User', 'role' => 'supplier']);
    $customer = User::factory()->create(['name' => 'Buyer User', 'role' => 'customer']);

    // Guest redirected to login
    $this->get(route('admin.activity-logs.index'))
        ->assertRedirect(route('login'));

    // Non-admins blocked with 403
    $this->actingAs($customer)
        ->get(route('admin.activity-logs.index'))
        ->assertForbidden();

    $this->actingAs($supplier)
        ->get(route('admin.activity-logs.index'))
        ->assertForbidden();

    // Seed diverse logs for filtering assertions
    ActivityLog::create([
        'user_id' => $customer->id,
        'user_name' => $customer->name,
        'user_role' => 'customer',
        'activity_type' => 'booking_created',
        'description' => 'Created booking BK-ALPHA-001.',
        'ip_address' => '10.0.0.10',
        'is_suspicious' => false,
    ]);

    $oldSupplierLog = ActivityLog::create([
        'user_id' => $supplier->id,
        'user_name' => $supplier->name,
        'user_role' => 'supplier',
        'activity_type' => 'package_updated',
        'description' => 'Updated Gold Banquet package.',
        'ip_address' => '10.0.0.20',
        'is_suspicious' => false,
    ]);
    // Backdate created_at directly at query level (since updating Eloquent model attributes via save() is blocked)
    ActivityLog::where('id', $oldSupplierLog->id)->update([
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);

    ActivityLog::create([
        'user_id' => $customer->id,
        'user_name' => $customer->name,
        'user_role' => 'customer',
        'activity_type' => 'failed_login',
        'description' => 'Suspicious activity: Repeated failed login attempt (#4 in 15 mins) for buyer@example.com.',
        'ip_address' => '203.0.113.99',
        'is_suspicious' => true,
    ]);

    // Admin views full page
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/ActivityLogs/Index')
            ->has('logs.data', 3)
            ->has('suspiciousAlerts', 1)
            ->where('stats.total', 3)
            ->where('stats.suspicious', 1)
        );

    // Search by keyword / IP
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['search' => '203.0.113.99']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.activity_type', 'failed_login')
        );

    // Filter by role
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['role' => 'supplier']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.user_role', 'supplier')
        );

    // Filter by activity_type
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['activity_type' => 'booking_created']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.description', 'Created booking BK-ALPHA-001.')
        );

    // Filter by suspicious only
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['suspicious' => 'only']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.is_suspicious', true)
        );

    // Filter by date range
    $today = now()->toDateString();
    $this->actingAs($admin)
        ->get(route('admin.activity-logs.index', ['from_date' => $today, 'to_date' => $today]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('logs.data', 2)
        );
});

test('prevents unauthorized users and application mutations from editing or deleting activity logs', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $supplier = User::factory()->create(['role' => 'supplier']);
    $customer = User::factory()->create(['role' => 'customer']);

    $log = ActivityLog::create([
        'user_id' => $customer->id,
        'user_name' => $customer->name,
        'user_role' => 'customer',
        'activity_type' => 'login',
        'description' => 'Immutable audit record.',
        'ip_address' => '127.0.0.1',
        'is_suspicious' => false,
    ]);

    // HTTP mutation routes do not exist / are rejected for all users including admin
    foreach ([$admin, $supplier, $customer] as $actor) {
        $this->actingAs($actor)->put("/admin/activity-logs/{$log->id}", ['description' => 'Tampered'])->assertStatus(404);
        $this->actingAs($actor)->patch("/admin/activity-logs/{$log->id}", ['description' => 'Tampered'])->assertStatus(404);
        $this->actingAs($actor)->delete("/admin/activity-logs/{$log->id}")->assertStatus(404);
    }

    // Eloquent model updating and deleting are blocked via ActivityLog::booted()
    $updated = $log->update(['description' => 'Tampered description']);
    expect($updated)->toBeFalse();

    $deleted = $log->delete();
    expect($deleted)->toBeFalse();

    $fresh = ActivityLog::find($log->id);
    expect($fresh)->not->toBeNull();
    expect($fresh->description)->toBe('Immutable audit record.');
});
