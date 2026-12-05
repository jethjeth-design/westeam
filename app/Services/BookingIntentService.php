<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\Request;

class BookingIntentService
{
    /**
     * Sync a package_id, service_id, or supplier_id parameter into the intended
     * customer booking URL and return the selected item summary for auth views.
     *
     * @return array{type: string, id: int, name: string, price: float|null}|null
     */
    public function resolvePendingBookingItem(Request $request): ?array
    {
        $intent = $this->extractBookingIntent($request);

        if (! $intent) {
            return null;
        }

        if ($intent['type'] === 'package') {
            $package = Package::query()
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereHas('supplier.supplierProfile', fn ($sq) => $sq->where('status', 'approved'))
                        ->orWhereHas('team.coordinator.supplierProfile', fn ($tq) => $tq->where('status', 'approved'));
                })
                ->find($intent['id'], ['id', 'name', 'price']);

            if (! $package) {
                return null;
            }

            $this->syncIntendedUrl($request, ['package_id' => $package->id], $request->filled('package_id'));

            return [
                'type' => 'package',
                'id' => $package->id,
                'name' => $package->name,
                'price' => (float) $package->price,
            ];
        }

        if ($intent['type'] === 'service') {
            $service = Service::query()
                ->where('is_active', true)
                ->whereHas('supplier.supplierProfile', fn ($sq) => $sq->where('status', 'approved'))
                ->find($intent['id'], ['id', 'name', 'price']);

            if (! $service) {
                return null;
            }

            $this->syncIntendedUrl($request, ['service_id' => $service->id], $request->filled('service_id'));

            return [
                'type' => 'service',
                'id' => $service->id,
                'name' => $service->name,
                'price' => (float) $service->price,
            ];
        }

        $supplier = User::query()
            ->where('role', 'supplier')
            ->whereHas('supplierProfile', fn ($sq) => $sq->where('status', 'approved'))
            ->with('supplierProfile:id,user_id,business_name')
            ->find($intent['id'], ['id', 'name']);

        if (! $supplier) {
            return null;
        }

        $this->syncIntendedUrl($request, ['supplier_id' => $supplier->id], $request->filled('supplier_id'));

        return [
            'type' => 'supplier',
            'id' => $supplier->id,
            'name' => $supplier->supplierProfile?->business_name ?: $supplier->name,
            'price' => null,
        ];
    }

    /**
     * Resolve pending package summary if the pending booking intent is a package.
     *
     * @return array{id: int, name: string, price: float}|null
     */
    public function resolvePendingPackage(Request $request): ?array
    {
        $item = $this->resolvePendingBookingItem($request);

        if (! $item || $item['type'] !== 'package') {
            return null;
        }

        return [
            'id' => $item['id'],
            'name' => $item['name'],
            'price' => (float) ($item['price'] ?? 0),
        ];
    }

    /**
     * Discard customer-only intended URLs when a non-customer authenticates.
     */
    public function forgetCustomerIntendedForNonCustomer(Request $request, ?string $role): void
    {
        if ($role === 'customer') {
            return;
        }

        $intended = $request->session()->get('url.intended');
        if (is_string($intended) && str_contains($intended, '/customer/')) {
            $request->session()->forget('url.intended');
        }
    }

    /**
     * Store the intended customer booking URL when explicitly supplied or not yet set.
     *
     * @param  array<string, int>  $params
     */
    protected function syncIntendedUrl(Request $request, array $params, bool $explicit): void
    {
        if ($explicit || ! $request->session()->has('url.intended')) {
            $request->session()->put(
                'url.intended',
                route('customer.bookings.create', $params)
            );
        }
    }

    /**
     * Extract pending booking target (package, service, or supplier) from request or intended URL.
     *
     * @return array{type: string, id: int}|null
     */
    protected function extractBookingIntent(Request $request): ?array
    {
        foreach ([
            'package_id' => 'package',
            'service_id' => 'service',
            'supplier_id' => 'supplier',
        ] as $key => $type) {
            $val = $request->input($key);
            if (is_numeric($val) && (int) $val > 0) {
                return ['type' => $type, 'id' => (int) $val];
            }
        }

        $intended = $request->session()->get('url.intended');
        if (! is_string($intended) || ! str_contains($intended, '/customer/bookings/create')) {
            return null;
        }

        $queryString = parse_url($intended, PHP_URL_QUERY);
        if (! is_string($queryString)) {
            return null;
        }

        parse_str($queryString, $params);

        foreach ([
            'package_id' => 'package',
            'service_id' => 'service',
            'supplier_id' => 'supplier',
        ] as $key => $type) {
            $val = $params[$key] ?? null;
            if (is_numeric($val) && (int) $val > 0) {
                return ['type' => $type, 'id' => (int) $val];
            }
        }

        return null;
    }
}
