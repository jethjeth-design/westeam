<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\HomepageContentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GalleryController extends Controller
{
    public function __construct(
        protected HomepageContentService $homepageService
    ) {}

    /**
     * Display the authenticated customer inspiration gallery page.
     */
    public function index(Request $request): Response
    {
        $data = $this->homepageService->getGalleryBrowseData(
            (string) $request->input('search', ''),
            (string) $request->input('category', 'all')
        );

        return Inertia::render('Customer/Gallery/Index', $data);
    }
}
