<?php

namespace App\Services;

use App\Models\EventCategory;
use App\Models\HomepageBanner;
use App\Models\HomepageSection;
use App\Models\HomepageSetting;
use App\Models\Package;
use App\Models\Service;
use App\Models\SupplierCategory;
use App\Models\SupplierPortfolio;
use App\Models\SupplierProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class HomepageContentService
{
    /**
     * Fallback covers used across supplier and package cards.
     *
     * @var array<int, string>
     */
    protected array $fallbackCovers = [
        'https://images.unsplash.com/photo-1537633552985-df8429e8048b?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1555244162-803834f70033?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1465495976277-4387d4b0b4c6?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1606800052052-a08af7148866?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1516450360452-9312f5e86fc7?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1520854221256-17451cc331bf?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=800&q=80',
    ];

    /**
     * Fetch active banners ordered by sort_order.
     */
    public function getActiveBanners(): Collection
    {
        return HomepageBanner::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Fetch active sections keyed by section_key.
     */
    public function getHomepageSections(): Collection
    {
        return HomepageSection::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->keyBy('section_key');
    }

    /**
     * Fetch homepage settings.
     */
    public function getHomepageSettings(): Collection
    {
        return HomepageSetting::query()
            ->pluck('value', 'key');
    }

    /**
     * Fetch Event Categories with packages count.
     */
    public function getEventCategories(): Collection
    {
        return EventCategory::query()
            ->where('is_active', true)
            ->withCount(['packages' => function ($q) {
                $q->where('is_active', true);
            }])
            ->orderBy('name')
            ->get()
            ->map(function ($cat) {
                return [
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'description' => $cat->description ?: "Explore our curated {$cat->name} services and packages.",
                    'image_url' => $cat->image_url,
                    'packages_count' => (int) $cat->packages_count,
                ];
            });
    }

    /**
     * Fetch Featured Suppliers strictly from Featured Supplier Management (status = approved AND is_featured = true).
     */
    public function getFeaturedSuppliers(): Collection
    {
        return SupplierProfile::query()
            ->where('status', 'approved')
            ->where('is_featured', true)
            ->with([
                'user.reviewsReceived' => function ($q) {
                    $q->where('status', 'approved');
                },
                'categories',
                'user.packages.eventCategory',
                'user.portfolios.eventCategory',
            ])
            ->orderByDesc('featured_score')
            ->orderBy('business_name')
            ->get()
            ->values()
            ->map(function ($profile, $index) {
                $reviews = $profile->user?->reviewsReceived ?? collect();
                $reviewsCount = $reviews->count();
                $avgRating = $reviewsCount > 0 ? round((float) $reviews->avg('rating'), 1) : 5.0;

                $cover = $profile->cover_photo_url ?: $this->fallbackCovers[$index % count($this->fallbackCovers)];

                $pkgEventCats = $profile->user?->packages?->pluck('event_category_id')->filter() ?? collect();
                $portfolioEventCats = $profile->user?->portfolios?->pluck('event_category_id')->filter() ?? collect();
                $eventCategoryIds = $pkgEventCats->merge($portfolioEventCats)->unique()->values()->all();

                return [
                    'id' => $profile->id,
                    'user_id' => $profile->user_id,
                    'business_name' => $profile->business_name ?: ($profile->user?->name ?? 'Event Partner'),
                    'category' => $profile->categories->pluck('name')->first() ?? 'Event Specialist',
                    'categories' => $profile->categories->pluck('name')->values()->all(),
                    'profile_picture_url' => $profile->profile_picture_url ?: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=400&q=80',
                    'cover_photo_url' => $cover,
                    'rating' => (float) $avgRating,
                    'reviews_count' => (int) $reviewsCount,
                    'description' => $profile->description ?: 'Dedicated professional providing top-quality event services tailored to your needs.',
                    'short_info' => $profile->description ? Str::limit($profile->description, 110) : ($profile->years_of_experience ? "{$profile->years_of_experience} years of industry experience" : 'Trusted event specialist'),
                    'address' => $profile->address ?: 'Metro Manila, Philippines',
                    'years_of_experience' => $profile->years_of_experience,
                    'is_featured' => (bool) $profile->is_featured,
                    'event_category_ids' => $eventCategoryIds,
                ];
            });
    }

    /**
     * Fetch Top Packages: ordered by avg approved-review rating DESC, take top 3.
     */
    public function getTopPackages(): Collection
    {
        $rawTopPackages = Package::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_top_package', true)
                    ->orWhere('is_featured', true);
            })
            ->with([
                'supplier.supplierProfile',
                'team.coordinator.supplierProfile',
                'eventCategory',
                'reviews' => function ($q) {
                    $q->where('status', 'approved');
                },
            ])
            ->get()
            ->map(function ($pkg, $index) {
                $reviews = $pkg->reviews ?? collect();
                $reviewsCount = $reviews->count();
                $avgRating = $reviewsCount > 0 ? round((float) $reviews->avg('rating'), 1) : 5.0;

                $isTeam = ! empty($pkg->team_id) && $pkg->team !== null;
                $supplier = $pkg->supplier ?: $pkg->team?->coordinator;
                $supplierProfile = $supplier?->supplierProfile;
                $coordinatorName = $supplierProfile?->business_name ?: ($supplier?->name ?? 'Verified Event Partner');
                $supplierName = $isTeam
                    ? "{$pkg->team->name} ({$coordinatorName})"
                    : $coordinatorName;

                $pkgImage = $pkg->image_path ?: $this->fallbackCovers[$index % count($this->fallbackCovers)];
                if ($pkgImage && ! Str::startsWith($pkgImage, ['http://', 'https://', '/'])) {
                    $pkgImage = Str::startsWith($pkgImage, 'storage/')
                        ? '/'.$pkgImage
                        : '/storage/'.ltrim($pkgImage, '/');
                }

                return [
                    'id' => $pkg->id,
                    'name' => $pkg->name,
                    'price' => (float) $pkg->price,
                    'image_path' => $pkgImage,
                    'supplier_name' => $supplierName,
                    'supplier_id' => $pkg->supplier_id ?: $pkg->team?->coordinator_id,
                    'supplier_avatar' => $supplierProfile?->profile_picture_url,
                    'event_category_id' => $pkg->event_category_id,
                    'event_category' => $pkg->eventCategory?->name ?? 'Featured Package',
                    'rating' => (float) $avgRating,
                    'reviews_count' => (int) $reviewsCount,
                    'description' => $pkg->description,
                    'inclusions' => is_array($pkg->inclusions) ? $pkg->inclusions : (is_string($pkg->inclusions) ? json_decode($pkg->inclusions, true) ?? [$pkg->inclusions] : []),
                    'is_top_package' => (bool) $pkg->is_top_package,
                    'is_team' => $isTeam,
                ];
            })
            ->sortByDesc(fn ($p) => [$p['rating'], $p['reviews_count']])
            ->values()
            ->take(3);

        return $rawTopPackages->count() === 3
            ? collect([$rawTopPackages[1], $rawTopPackages[0], $rawTopPackages[2]])->values()
            : $rawTopPackages->values();
    }

    /**
     * Fetch Showcase Gallery items with Event Category connections.
     */
    public function getGalleryItems(): Collection
    {
        return SupplierPortfolio::query()
            ->where('is_published', true)
            ->whereHas('supplier.supplierProfile', function ($sq) {
                $sq->where('status', 'approved');
            })
            ->with([
                'eventCategory',
                'supplier.supplierProfile',
                'coverImage',
                'images',
            ])
            ->latest()
            ->limit(12)
            ->get()
            ->values()
            ->map(function ($item, $index) {
                $supplierProfile = $item->supplier?->supplierProfile;
                $coverUrl = $item->cover_image_url ?: $this->fallbackCovers[$index % count($this->fallbackCovers)];

                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'description' => $item->description,
                    'event_date' => $item->event_date?->format('M d, Y'),
                    'location' => $item->location ?: 'Metro Manila',
                    'cover_image_url' => $coverUrl,
                    'images_count' => $item->images->count() ?: 1,
                    'supplier_name' => $supplierProfile?->business_name ?? 'Featured Event Partner',
                    'supplier_avatar' => $supplierProfile?->profile_picture_url,
                    'event_category_id' => $item->event_category_id,
                    'event_category' => $item->eventCategory?->name ?? 'Celebration',
                ];
            });
    }

    /**
     * Fetch active services from approved suppliers for the homepage.
     */
    public function getServices(int $limit = 6): Collection
    {
        return Service::query()
            ->where('is_active', true)
            ->whereHas('supplier.supplierProfile', function ($sq) {
                $sq->where('status', 'approved');
            })
            ->with([
                'supplier.supplierProfile',
            ])
            ->latest()
            ->take($limit)
            ->get()
            ->values()
            ->map(function ($service, $index) {
                $supplier = $service->supplier;
                $profile = $supplier?->supplierProfile;
                $supplierName = $profile?->business_name ?: ($supplier?->name ?? 'Verified Event Partner');

                $imageUrl = $service->image_path;
                if ($imageUrl && ! Str::startsWith($imageUrl, ['http://', 'https://', '/storage', 'storage/'])) {
                    $imageUrl = asset('storage/'.ltrim($imageUrl, '/'));
                } elseif ($imageUrl && Str::startsWith($imageUrl, 'storage/')) {
                    $imageUrl = asset($imageUrl);
                }

                $cover = $imageUrl ?: $this->fallbackCovers[$index % count($this->fallbackCovers)];

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'category' => $service->category ?: 'Event Service',
                    'event_type' => $service->event_type,
                    'description' => $service->description,
                    'price' => $service->price !== null ? (float) $service->price : null,
                    'image_path' => $cover,
                    'supplier_id' => $service->supplier_id,
                    'supplier_name' => $supplierName,
                    'supplier_avatar' => $profile?->profile_picture_url,
                    'supplier_address' => $profile?->address,
                ];
            });
    }

    /**
     * Default feature highlights if not customized.
     */
    public function getHighlights(?Collection $sections = null): array
    {
        if ($sections && $sections->has('feature_highlights') && ! empty($sections['feature_highlights']->content)) {
            return $sections['feature_highlights']->content;
        }

        return [
            [
                'icon' => 'shield-check',
                'title' => 'Trusted Event Partners',
                'subtitle' => 'Verified & Professional',
            ],
            [
                'icon' => 'sparkles',
                'title' => 'Quality Services',
                'subtitle' => 'Premium Experience',
            ],
            [
                'icon' => 'calendar-check',
                'title' => 'Easy Booking',
                'subtitle' => 'Simple & Secure',
            ],
            [
                'icon' => 'gift',
                'title' => 'Best Packages',
                'subtitle' => 'For Every Occasion',
            ],
        ];
    }

    /**
     * Build paginated gallery data and filter pills shared across public and customer gallery pages.
     *
     * @return array{portfolios: LengthAwarePaginator, pills: Collection<int, string>, filters: array{search: string, category: string}}
     */
    public function getGalleryBrowseData(string $search = '', string $category = 'all'): array
    {
        $search = trim($search);

        $query = SupplierPortfolio::query()
            ->where('is_published', true)
            ->whereHas('supplier.supplierProfile', function ($sq) {
                $sq->where('status', 'approved');
            })
            ->with([
                'supplier.supplierProfile',
                'eventCategory',
                'images',
                'coverImage',
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('location', 'like', '%'.$search.'%')
                    ->orWhereHas('supplier.supplierProfile', function ($sq) use ($search) {
                        $sq->where('business_name', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($category !== 'all' && ! empty($category)) {
            $query->where(function ($q) use ($category) {
                $q->whereHas('eventCategory', function ($eq) use ($category) {
                    $eq->where('name', 'like', '%'.$category.'%');
                })
                    ->orWhereHas('supplier.supplierProfile.categories', function ($cq) use ($category) {
                        $cq->where('name', 'like', '%'.$category.'%');
                    });
            });
        }

        $portfolios = $query->latest()
            ->paginate(9)
            ->withQueryString();

        $stockPhotos = [
            'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1511285560929-80b456fea0bc?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1513151233558-d860c5398176?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1465495976277-4387d4b0b4c6?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1555244162-803834f70033?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1566737236500-c8ac43014a67?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1490750967868-88aa4486c946?auto=format&fit=crop&w=1000&q=80',
            'https://images.unsplash.com/photo-1606800052052-a08af7148866?auto=format&fit=crop&w=1000&q=80',
        ];

        $portfolios->getCollection()->transform(function ($item, $idx) use ($stockPhotos) {
            $supplierProfile = $item->supplier?->supplierProfile;
            $coverUrl = $item->cover_image_url;

            if (! $coverUrl) {
                $coverUrl = $stockPhotos[$idx % count($stockPhotos)];
            }

            $allImages = $item->images->map(function ($img) {
                return [
                    'id' => $img->id,
                    'image_url' => $img->image_url,
                    'caption' => $img->caption,
                ];
            })->all();

            if (empty($allImages)) {
                $allImages = [
                    ['id' => 1, 'image_url' => $coverUrl, 'caption' => $item->title],
                ];
            }

            return [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'event_date' => $item->event_date?->format('M d, Y'),
                'location' => $item->location ?: 'Metro Manila',
                'video_url' => $item->video_url,
                'cover_image_url' => $coverUrl,
                'images_count' => count($allImages),
                'images' => $allImages,
                'supplier' => [
                    'id' => $item->supplier_id,
                    'business_name' => $supplierProfile?->business_name ?? 'Featured Studio',
                    'profile_picture_url' => $supplierProfile?->profile_picture_url ?: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
                    'address' => $supplierProfile?->address,
                ],
                'event_category' => $item->eventCategory ? [
                    'id' => $item->eventCategory->id,
                    'name' => $item->eventCategory->name,
                ] : [
                    'id' => 1,
                    'name' => 'Wedding',
                ],
            ];
        });

        $eventCategories = EventCategory::where('is_active', true)->pluck('name')->all();
        $supplierCategories = SupplierCategory::where('is_active', true)->pluck('name')->all();
        $pills = collect(['All'])
            ->merge($eventCategories)
            ->merge($supplierCategories)
            ->unique()
            ->values();

        return [
            'portfolios' => $portfolios,
            'pills' => $pills,
            'filters' => [
                'search' => $search,
                'category' => $category,
            ],
        ];
    }

    /**
     * Build formatted event categories showcase shared across public and customer views.
     *
     * @return array{categories: Collection<int, array<string, mixed>>, allCategories: Collection<int, array<string, mixed>>}
     */
    public function getEventCategoriesShowcase(): array
    {
        $categories = EventCategory::query()
            ->withCount([
                'packages' => function ($q) {
                    $q->where('is_active', true);
                },
                'portfolios' => function ($q) {
                    $q->where('is_published', true);
                },
            ])
            ->orderBy('id')
            ->get();

        $categoryDetails = [
            'wedding' => [
                'tagline' => 'Celebrate your love',
                'image' => 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=800&q=80',
            ],
            'birthday' => [
                'tagline' => 'Make it memorable',
                'image' => 'https://images.unsplash.com/photo-1513151233558-d860c5398176?auto=format&fit=crop&w=800&q=80',
            ],
            'debut' => [
                'tagline' => 'A milestone to remember',
                'image' => 'https://images.unsplash.com/photo-1566737236500-c8ac43014a67?auto=format&fit=crop&w=800&q=80',
            ],
            'funeral' => [
                'tagline' => 'Honoring their legacy',
                'image' => 'https://images.unsplash.com/photo-1490750967868-88aa4486c946?auto=format&fit=crop&w=800&q=80',
            ],
            'corporate' => [
                'tagline' => 'Build stronger connections',
                'image' => 'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=800&q=80',
            ],
            'anniversary' => [
                'tagline' => 'Cherish the moments',
                'image' => 'https://images.unsplash.com/photo-1519225421980-715cb0215aed?auto=format&fit=crop&w=800&q=80',
            ],
            'other' => [
                'tagline' => 'Any special occasion',
                'image' => 'https://images.unsplash.com/photo-1530103862676-de8c9debad1d?auto=format&fit=crop&w=800&q=80',
            ],
        ];

        $formattedCategories = $categories->map(function ($cat) use ($categoryDetails) {
            $nameLower = strtolower($cat->name);
            $matchedKey = 'other';

            if (str_contains($nameLower, 'wed')) {
                $matchedKey = 'wedding';
            } elseif (str_contains($nameLower, 'birth')) {
                $matchedKey = 'birthday';
            } elseif (str_contains($nameLower, 'debut')) {
                $matchedKey = 'debut';
            } elseif (str_contains($nameLower, 'funeral') || str_contains($nameLower, 'memorial')) {
                $matchedKey = 'funeral';
            } elseif (str_contains($nameLower, 'corp') || str_contains($nameLower, 'conference')) {
                $matchedKey = 'corporate';
            } elseif (str_contains($nameLower, 'anniv')) {
                $matchedKey = 'anniversary';
            }

            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'description' => $cat->description ?: $categoryDetails[$matchedKey]['tagline'],
                'tagline' => $categoryDetails[$matchedKey]['tagline'],
                'image_url' => $cat->image_url ?: $categoryDetails[$matchedKey]['image'],
                'packages_count' => $cat->packages_count,
                'portfolios_count' => $cat->portfolios_count,
            ];
        });

        $uniqueCategories = $formattedCategories->unique(function ($item) {
            $n = strtolower($item['name']);
            if (str_contains($n, 'wed')) {
                return 'wedding';
            }
            if (str_contains($n, 'birth')) {
                return 'birthday';
            }
            if (str_contains($n, 'debut')) {
                return 'debut';
            }
            if (str_contains($n, 'funeral')) {
                return 'funeral';
            }
            if (str_contains($n, 'corp')) {
                return 'corporate';
            }
            if (str_contains($n, 'anniv')) {
                return 'anniversary';
            }

            return $n;
        })->values();

        return [
            'categories' => $uniqueCategories,
            'allCategories' => $formattedCategories,
        ];
    }

    /**
     * Build paginated packages list and filter options for the public homepage packages section.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getBrowsePackages(array $filters = [], int $perPage = 9): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $category = (string) ($filters['category'] ?? 'all');
        $categories = is_array($filters['categories'] ?? null) ? array_filter($filters['categories']) : [];
        $packageType = (string) ($filters['package_type'] ?? 'all');
        $supplierId = (string) ($filters['supplier_id'] ?? 'all');
        $priceRange = (string) ($filters['price_range'] ?? 'all');
        $sort = (string) ($filters['sort'] ?? 'featured');

        $query = Package::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('supplier.supplierProfile', function ($sq) {
                    $sq->where('status', 'approved');
                })->orWhereHas('team.coordinator.supplierProfile', function ($tq) {
                    $tq->where('status', 'approved');
                });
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
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('inclusions', 'like', '%'.$search.'%')
                    ->orWhereHas('supplier.supplierProfile', function ($sq) use ($search) {
                        $sq->where('business_name', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('team', function ($tq) use ($search) {
                        $tq->where('name', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('services', function ($svq) use ($search) {
                        $svq->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($category !== 'all' && $category !== '') {
            if (is_numeric($category)) {
                $query->where('event_category_id', $category);
            } else {
                $query->whereHas('eventCategory', function ($cq) use ($category) {
                    $cq->where('name', 'like', '%'.$category.'%');
                });
            }
        }

        if (! empty($categories)) {
            $query->whereIn('event_category_id', $categories);
        }

        if ($packageType === 'team') {
            $query->whereNotNull('team_id');
        } elseif ($packageType === 'individual') {
            $query->whereNull('team_id');
        } elseif ($packageType === 'curated') {
            $query->where(function ($q) {
                $q->where('is_top_package', true)
                    ->orWhere('is_featured', true);
            });
        }

        if ($supplierId !== 'all' && $supplierId !== '') {
            $query->where(function ($q) use ($supplierId) {
                $q->where('supplier_id', $supplierId)
                    ->orWhereHas('team', function ($tq) use ($supplierId) {
                        $tq->where('coordinator_id', $supplierId)
                            ->orWhereHas('acceptedMembers', function ($mq) use ($supplierId) {
                                $mq->where('supplier_id', $supplierId);
                            });
                    });
            });
        }

        if ($priceRange !== 'all' && $priceRange !== '') {
            match ($priceRange) {
                'under_20k' => $query->where('price', '<', 20000),
                '20k_50k' => $query->whereBetween('price', [20000, 50000]),
                '50k_100k' => $query->whereBetween('price', [50000, 100000]),
                'over_100k' => $query->where('price', '>', 100000),
                default => null,
            };
        }

        match ($sort) {
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'newest' => $query->latest(),
            default => $query->orderByDesc('is_top_package')
                ->orderByDesc('is_featured')
                ->latest(),
        };

        $packages = $query->paginate($perPage)->withQueryString();

        $packageCategories = EventCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $approvedSuppliers = SupplierProfile::query()
            ->where('status', 'approved')
            ->orderBy('business_name')
            ->get(['user_id', 'business_name']);

        return [
            'packages' => $packages,
            'packageCategories' => $packageCategories,
            'approvedSuppliers' => $approvedSuppliers,
            'packageFilters' => [
                'search' => $search,
                'category' => $category,
                'package_type' => $packageType,
                'supplier_id' => $supplierId,
                'price_range' => $priceRange,
                'sort' => $sort,
            ],
        ];
    }
}
