<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Services\HomepageContentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function __construct(
        protected HomepageContentService $homepageService
    ) {}

    /**
     * Display public packages page with Curated Packages browsing & filters.
     */
    public function index(Request $request): Response
    {
        $browsePackages = $this->homepageService->getBrowsePackages(
            $request->only(['search', 'category', 'categories', 'package_type', 'supplier_id', 'price_range', 'sort']),
            9
        );

        $selectedPackage = null;
        if ($request->filled('package_id') && is_numeric($request->query('package_id'))) {
            $selectedPackage = Package::query()
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereHas('supplier.supplierProfile', fn ($sq) => $sq->where('status', 'approved'))
                        ->orWhereHas('team.coordinator.supplierProfile', fn ($tq) => $tq->where('status', 'approved'));
                })
                ->with([
                    'supplier.supplierProfile.categories',
                    'team.coordinator.supplierProfile',
                    'team.acceptedMembers.supplier.supplierProfile',
                    'eventCategory',
                    'services',
                    'reviews' => function ($q) {
                        $q->where('status', 'approved');
                    },
                ])
                ->find((int) $request->query('package_id'));
        }

        return Inertia::render('Public/Packages/Index', [
            'packages' => $browsePackages['packages'],
            'eventCategories' => $browsePackages['packageCategories'],
            'approvedSuppliers' => $browsePackages['approvedSuppliers'],
            'filters' => $browsePackages['packageFilters'],
            'curatedPackages' => $this->homepageService->getTopPackages(),
            'selectedPackage' => $selectedPackage,
        ]);
    }

    /**
     * Display a specific package modal/detail view.
     */
    public function show(Package $package): Response
    {
        abort_if(! $package->is_active, 404, 'Package is not active.');

        $package->load([
            'supplier.supplierProfile.categories',
            'eventCategory',
            'services',
            'reviews.customer',
        ]);

        $supplierProfile = $package->supplier?->supplierProfile;
        abort_if(! $supplierProfile || $supplierProfile->status !== 'approved', 404, 'Event partner is not approved.');

        return Inertia::render('Public/Packages/Show', [
            'package' => $package,
        ]);
    }
}
