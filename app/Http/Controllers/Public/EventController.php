<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\HomepageContentService;
use Inertia\Inertia;
use Inertia\Response;

class EventController extends Controller
{
    public function __construct(
        protected HomepageContentService $homepageService
    ) {}

    /**
     * Display public event categories page.
     */
    public function index(): Response
    {
        return Inertia::render(
            'Public/Events/Index',
            $this->homepageService->getEventCategoriesShowcase()
        );
    }
}
