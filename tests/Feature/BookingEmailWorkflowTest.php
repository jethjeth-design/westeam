<?php

use App\Mail\BookingAcceptedMail;
use App\Mail\BookingRejectedMail;
use App\Mail\BookingRequestCustomerMail;
use App\Mail\NewBookingSupplierMail;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\SupplierPaymentSetting;
use App\Models\SupplierProfile;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

test('customer booking sends separate supplier and customer emails without acceptance email while pending', function () {
    Mail::fake();

    $customer = User::factory()->create([
        'name' => 'Rodolfo Lopez',
        'email' => 'customer.rodolfo@example.com',
        'role' => 'customer',
    ]);

    $supplier = User::factory()->create([
        'name' => 'Rojeth Studio',
        'email' => 'supplier.rojeth@example.com',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Rojeth Prime Photography',
        'status' => 'approved',
    ]);

    $response = $this->actingAs($customer)->post(route('customer.bookings.store'), [
        'booking_type' => 'service',
        'event_name' => 'Lopez-Santos Wedding',
        'event_date' => now()->addDays(20)->toDateString(),
        'event_time' => '2:00 PM',
        'event_location' => 'Manila Cathedral',
        'guest_count' => 120,
        'special_requests' => 'Please arrive 1 hour early.',
        'items' => [
            [
                'supplier_id' => $supplier->id,
                'item_type' => 'service',
                'item_name' => 'Full Wedding Photo & Video',
                'unit_price' => 45000,
            ],
        ],
    ]);

    $response->assertRedirect(route('customer.bookings.index'));

    $booking = Booking::latest('id')->first();
    expect($booking)->not->toBeNull();
    expect($booking->overall_status)->toBe('pending');

    Mail::assertSent(NewBookingSupplierMail::class, 1);
    Mail::assertSent(NewBookingSupplierMail::class, function (NewBookingSupplierMail $mail) use ($supplier, $booking) {
        $html = $mail->render();

        return $mail->hasTo($supplier->email)
            && str_contains($html, $booking->booking_reference)
            && str_contains($html, 'Rodolfo Lopez')
            && str_contains($html, 'customer.rodolfo@example.com')
            && str_contains($html, 'Lopez-Santos Wedding')
            && str_contains($html, 'Manila Cathedral')
            && str_contains($html, 'Full Wedding Photo &amp; Video')
            && str_contains($html, '45,000.00')
            && str_contains($html, 'Pending')
            && str_contains($html, route('supplier.bookings.index'));
    });

    Mail::assertSent(BookingRequestCustomerMail::class, 1);
    Mail::assertSent(BookingRequestCustomerMail::class, function (BookingRequestCustomerMail $mail) use ($customer, $booking) {
        $html = $mail->render();

        return $mail->hasTo($customer->email)
            && str_contains($html, $booking->booking_reference)
            && str_contains($html, 'Rojeth Prime Photography')
            && str_contains($html, 'Full Wedding Photo &amp; Video')
            && str_contains($html, 'Pending')
            && str_contains($html, 'waiting for supplier approval')
            && str_contains($html, route('customer.bookings.show', $booking->id));
    });

    Mail::assertNotSent(BookingAcceptedMail::class);

    // Database notifications were also created independently.
    expect($supplier->notifications()->count())->toBe(1);
    expect($customer->notifications()->count())->toBe(1);
});

test('supplier accepting booking sends acceptance email with downpayment and next steps', function () {
    Mail::fake();

    $customer = User::factory()->create([
        'name' => 'Clara Mendoza',
        'email' => 'clara@example.com',
        'role' => 'customer',
    ]);

    $supplier = User::factory()->create([
        'name' => 'Golden Catering',
        'email' => 'catering@example.com',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'Golden Feast Catering',
        'status' => 'approved',
    ]);

    SupplierPaymentSetting::create([
        'supplier_id' => $supplier->id,
        'gcash_name' => 'Golden Feast Inc.',
        'gcash_number' => '09175551234',
        'downpayment_percentage' => 25,
        'is_active' => true,
        'instructions' => 'Include your booking reference in the GCash note.',
    ]);

    $booking = Booking::create([
        'booking_reference' => 'BK-ACPT-20261205',
        'customer_id' => $customer->id,
        'booking_type' => 'service',
        'event_name' => 'Clara Debut Party',
        'event_date' => now()->addDays(30)->toDateString(),
        'event_location' => 'Shangri-La BGC',
        'guest_count' => 150,
        'total_amount' => 80000.00,
        'overall_status' => 'pending',
    ]);

    $item = BookingItem::create([
        'booking_id' => $booking->id,
        'supplier_id' => $supplier->id,
        'item_type' => 'service',
        'item_name' => 'Grand Buffet Package',
        'unit_price' => 80000.00,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($supplier)->post(route('supplier.bookings.items.accept', $item->id));
    $response->assertRedirect();

    $item->refresh();
    $booking->refresh();
    expect($item->status)->toBe('accepted');
    expect($booking->overall_status)->toBe('accepted');

    Mail::assertSent(BookingAcceptedMail::class, 1);
    Mail::assertSent(BookingAcceptedMail::class, function (BookingAcceptedMail $mail) use ($customer, $booking) {
        $html = $mail->render();

        return $mail->hasTo($customer->email)
            && str_contains($html, 'BK-ACPT-20261205')
            && str_contains($html, 'Golden Feast Catering')
            && str_contains($html, 'Grand Buffet Package')
            && str_contains($html, 'Shangri-La BGC')
            && str_contains($html, '80,000.00')
            && str_contains($html, '20,000.00')
            && str_contains($html, '25%')
            && str_contains($html, 'Next Payment Steps')
            && str_contains($html, '09175551234')
            && str_contains($html, route('customer.bookings.show', $booking->id));
    });

    // Re-triggering accept on an already accepted item must not send a duplicate email.
    $this->actingAs($supplier)->post(route('supplier.bookings.items.accept', $item->id));
    Mail::assertSent(BookingAcceptedMail::class, 1);
});

test('supplier rejecting booking sends rejection email with reason and booking link', function () {
    Mail::fake();

    $customer = User::factory()->create([
        'name' => 'Marco Reyes',
        'email' => 'marco@example.com',
        'role' => 'customer',
    ]);

    $supplier = User::factory()->create([
        'name' => 'SoundWave DJ',
        'email' => 'dj@example.com',
        'role' => 'supplier',
    ]);

    SupplierProfile::create([
        'user_id' => $supplier->id,
        'business_name' => 'SoundWave Audio & Lights',
        'status' => 'approved',
    ]);

    $booking = Booking::create([
        'booking_reference' => 'BK-RJCT-20261205',
        'customer_id' => $customer->id,
        'booking_type' => 'service',
        'event_name' => 'Reyes Corporate Night',
        'event_date' => now()->addDays(25)->toDateString(),
        'event_location' => 'SMX Convention Center',
        'total_amount' => 30000.00,
        'overall_status' => 'pending',
    ]);

    $item = BookingItem::create([
        'booking_id' => $booking->id,
        'supplier_id' => $supplier->id,
        'item_type' => 'service',
        'item_name' => 'Concert Lighting Rig',
        'unit_price' => 30000.00,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($supplier)->post(route('supplier.bookings.items.reject', $item->id), [
        'rejection_reason' => 'All lighting equipment is reserved for another event on that date.',
    ]);
    $response->assertRedirect();

    $item->refresh();
    $booking->refresh();
    expect($item->status)->toBe('rejected');
    expect($booking->overall_status)->toBe('rejected');

    Mail::assertSent(BookingRejectedMail::class, 1);
    Mail::assertSent(BookingRejectedMail::class, function (BookingRejectedMail $mail) use ($customer, $booking) {
        $html = $mail->render();

        return $mail->hasTo($customer->email)
            && str_contains($html, 'BK-RJCT-20261205')
            && str_contains($html, 'SoundWave Audio &amp; Lights')
            && str_contains($html, 'Rejected')
            && str_contains($html, 'All lighting equipment is reserved for another event on that date.')
            && str_contains($html, route('customer.bookings.show', $booking->id));
    });

    // Re-triggering reject on an already rejected item must not send a duplicate email.
    $this->actingAs($supplier)->post(route('supplier.bookings.items.reject', $item->id), [
        'rejection_reason' => 'Duplicate attempt',
    ]);
    Mail::assertSent(BookingRejectedMail::class, 1);
});

test('no duplicate emails are sent for multi-item same-supplier bookings or team package bookings', function () {
    Mail::fake();

    $customer = User::factory()->create(['role' => 'customer', 'email' => 'cust.multi@example.com']);
    $coordinator = User::factory()->create(['role' => 'supplier', 'email' => 'coord@example.com']);
    $member = User::factory()->create(['role' => 'supplier', 'email' => 'member@example.com']);

    SupplierProfile::create(['user_id' => $coordinator->id, 'business_name' => 'Luxe Coordinator', 'status' => 'approved']);
    SupplierProfile::create(['user_id' => $member->id, 'business_name' => 'Member Florist', 'status' => 'approved']);

    $team = Team::create([
        'name' => 'Dream Team Collective',
        'coordinator_id' => $coordinator->id,
    ]);

    // 1. Multi-item booking to the same supplier + team coordinator
    $this->actingAs($customer)->post(route('customer.bookings.store'), [
        'booking_type' => 'team_package',
        'team_id' => $team->id,
        'event_name' => 'Team Gala',
        'event_date' => now()->addDays(40)->toDateString(),
        'event_location' => 'Tagaytay Highlands',
        'items' => [
            [
                'supplier_id' => $coordinator->id,
                'item_type' => 'team_package',
                'item_name' => 'Coordination Package',
                'unit_price' => 50000,
            ],
            [
                'supplier_id' => $coordinator->id,
                'item_type' => 'team_package',
                'item_name' => 'Host & Program Direction',
                'unit_price' => 20000,
            ],
            [
                'supplier_id' => $member->id,
                'item_type' => 'team_package',
                'item_name' => 'Floral Styling',
                'unit_price' => 30000,
            ],
        ],
    ])->assertRedirect();

    // Coordinator receives 1 email (not 2 or 3), member receives 1 email, customer receives 1 email.
    Mail::assertSent(NewBookingSupplierMail::class, 2);
    Mail::assertSent(BookingRequestCustomerMail::class, 1);

    // 2. Team booking acceptance sends only 1 acceptance email even with 3 items.
    $booking = Booking::latest('id')->first();
    $this->actingAs($coordinator)->post(route('supplier.bookings.teams.accept', $booking->id))->assertRedirect();

    Mail::assertSent(BookingAcceptedMail::class, 1);
});

test('email delivery failures are logged without blocking booking save or database notifications', function () {
    $customer = User::factory()->create(['role' => 'customer', 'email' => 'err.customer@example.com']);
    $supplier = User::factory()->create(['role' => 'supplier', 'email' => 'err.supplier@example.com']);
    SupplierProfile::create(['user_id' => $supplier->id, 'business_name' => 'Reliable Partner', 'status' => 'approved']);

    Mail::shouldReceive('to')->andThrow(new RuntimeException('535-5.7.8 Username and Password not accepted'));
    Log::spy();

    $response = $this->actingAs($customer)->post(route('customer.bookings.store'), [
        'booking_type' => 'service',
        'event_name' => 'Resilient Booking Event',
        'event_date' => now()->addDays(22)->toDateString(),
        'event_location' => 'Cebu City',
        'items' => [
            [
                'supplier_id' => $supplier->id,
                'item_type' => 'service',
                'item_name' => 'Event Planning',
                'unit_price' => 15000,
            ],
        ],
    ]);

    $response->assertRedirect(route('customer.bookings.index'));
    $this->assertDatabaseHas('bookings', ['event_name' => 'Resilient Booking Event']);

    // Database notifications still succeed independently when mail throws!
    expect($supplier->notifications()->count())->toBe(1);
    expect($customer->notifications()->count())->toBe(1);

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message) => str_contains($message, 'Booking email delivery failed:'))
        ->twice();
});
