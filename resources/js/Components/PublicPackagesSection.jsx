import { Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

export default function PublicPackagesSection({
    packages = {},
    eventCategories = [],
    approvedSuppliers = [],
    filters = {},
    routeName = 'packages.index',
    initialSelectedPackage = null,
    curatedPackages = [],
}) {
    const { auth } = usePage().props;
    const user = auth?.user;

    const [search, setSearch] = useState(filters.search || '');
    const [selectedCategory, setSelectedCategory] = useState(filters.category || 'all');
    const [selectedType, setSelectedType] = useState(filters.package_type || 'all');
    const [selectedSupplier, setSelectedSupplier] = useState(filters.supplier_id || 'all');
    const [selectedPriceRange, setSelectedPriceRange] = useState(filters.price_range || 'all');
    const [selectedSort, setSelectedSort] = useState(filters.sort || 'featured');
    const [activePackageModal, setActivePackageModal] = useState(initialSelectedPackage);
    const searchTimeoutRef = useRef(null);

    useEffect(() => {
        setActivePackageModal(initialSelectedPackage);
    }, [initialSelectedPackage]);

    useEffect(() => {
        setSearch(filters.search || '');
        setSelectedCategory(filters.category || 'all');
        setSelectedType(filters.package_type || 'all');
        setSelectedSupplier(filters.supplier_id || 'all');
        setSelectedPriceRange(filters.price_range || 'all');
        setSelectedSort(filters.sort || 'featured');
    }, [filters.search, filters.category, filters.package_type, filters.supplier_id, filters.price_range, filters.sort]);

    useEffect(() => {
        return () => {
            if (searchTimeoutRef.current) {
                clearTimeout(searchTimeoutRef.current);
            }
        };
    }, []);

    const applyFilters = useCallback(
        (updatedParams) => {
            const params = {
                search,
                category: selectedCategory,
                package_type: selectedType,
                supplier_id: selectedSupplier,
                price_range: selectedPriceRange,
                sort: selectedSort,
                ...updatedParams,
            };

            Object.keys(params).forEach((key) => {
                if (params[key] === 'all' || params[key] === '' || (key === 'sort' && params[key] === 'featured')) {
                    delete params[key];
                }
            });

            router.get(route(routeName), params, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        },
        [search, selectedCategory, selectedType, selectedSupplier, selectedPriceRange, selectedSort, routeName]
    );

    const handleSearchChange = (value) => {
        setSearch(value);
        if (searchTimeoutRef.current) {
            clearTimeout(searchTimeoutRef.current);
        }

        searchTimeoutRef.current = setTimeout(() => {
            applyFilters({ search: value });
        }, 400);
    };

    const handleCategoryChange = (value) => {
        setSelectedCategory(value);
        applyFilters({ category: value });
    };

    const handleTypeChange = (value) => {
        setSelectedType(value);
        applyFilters({ package_type: value });
    };

    const handleSupplierChange = (value) => {
        setSelectedSupplier(value);
        applyFilters({ supplier_id: value });
    };

    const handlePriceChange = (value) => {
        setSelectedPriceRange(value);
        applyFilters({ price_range: value });
    };

    const handleSortChange = (value) => {
        setSelectedSort(value);
        applyFilters({ sort: value });
    };

    const clearFilters = () => {
        setSearch('');
        setSelectedCategory('all');
        setSelectedType('all');
        setSelectedSupplier('all');
        setSelectedPriceRange('all');
        setSelectedSort('featured');
        router.get(route(routeName), {}, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const packageList = packages?.data || [];
    const paginationLinks = packages?.links || [];

    const fallbackImage = 'https://images.unsplash.com/photo-1519741497674-611481863552?auto=format&fit=crop&w=800&q=80';

    const getPackageImage = (pkg) => {
        if (!pkg.image_path) {
            return fallbackImage;
        }
        if (pkg.image_path.startsWith('http://') || pkg.image_path.startsWith('https://') || pkg.image_path.startsWith('/')) {
            return pkg.image_path;
        }
        if (pkg.image_path.startsWith('storage/')) {
            return `/${pkg.image_path}`;
        }
        return `/storage/${pkg.image_path}`;
    };

    const getProfilePicture = (profile) => {
        const picture = profile?.profile_picture_url || profile?.profile_picture;
        if (!picture) return null;
        if (picture.startsWith('http://') || picture.startsWith('https://') || picture.startsWith('/')) {
            return picture;
        }
        if (picture.startsWith('storage/')) {
            return `/${picture}`;
        }
        return `/storage/${picture}`;
    };

    const formatInclusions = (inclusions) => {
        if (!inclusions) return '';
        if (Array.isArray(inclusions)) {
            return inclusions.filter(Boolean).join(', ');
        }
        if (typeof inclusions === 'string') {
            const trimmed = inclusions.trim();
            if (trimmed.startsWith('[')) {
                try {
                    const parsed = JSON.parse(trimmed);
                    if (Array.isArray(parsed)) {
                        return parsed.filter(Boolean).join(', ');
                    }
                } catch {
                    // Treat as plain text if not valid JSON
                }
            }
            return trimmed;
        }
        return String(inclusions);
    };

    const getSupplierUrl = (supplierId) => {
        if (!supplierId) return route('suppliers.index');
        return user?.role === 'customer'
            ? route('customer.suppliers.portfolio', supplierId)
            : route('suppliers.show', supplierId);
    };

    const hasActiveFilters = Boolean(
        search ||
        selectedCategory !== 'all' ||
        selectedType !== 'all' ||
        selectedSupplier !== 'all' ||
        selectedPriceRange !== 'all'
    );

    return (
        <section id="packages" className="py-12 sm:py-16 bg-[#F8F5EF] text-[#24221E]">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                {/* Curated Package Recommendations Strip */}
                {curatedPackages && curatedPackages.length > 0 && (
                    <div className="mb-10 rounded-3xl border border-[#EFE7D8] bg-white p-5 sm:p-6 shadow-xs">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
                            <div>
                                <div className="inline-flex items-center gap-2 rounded-full bg-[#EFE7D8]/80 px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-[#A87520]">
                                    <span>✨</span>
                                    <span>Curated Recommendations</span>
                                </div>
                                <h2 className="mt-2 font-serif text-xl sm:text-2xl font-bold text-[#24221E]">
                                    Featured &amp; Curated Picks
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleTypeChange(selectedType === 'curated' ? 'all' : 'curated')}
                                className="self-start sm:self-auto px-4 py-2 rounded-xl border border-[#DCC9A8] bg-[#F8F5EF] hover:bg-[#EFE7D8] text-xs font-bold text-[#A87520] transition cursor-pointer"
                            >
                                {selectedType === 'curated' ? 'Show All Packages' : 'Filter Curated Picks'}
                            </button>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            {curatedPackages.map((rec) => (
                                <div
                                    key={rec.id}
                                    className="flex items-center gap-3.5 rounded-2xl border border-[#EFE7D8] bg-[#F8F5EF]/60 p-3 hover:border-[#C99632] transition"
                                >
                                    <img
                                        src={rec.image_path || fallbackImage}
                                        alt={rec.name}
                                        className="w-16 h-16 rounded-xl object-cover shrink-0 bg-[#EFE7D8]"
                                        onError={(e) => {
                                            e.target.onerror = null;
                                            e.target.src = fallbackImage;
                                        }}
                                    />
                                    <div className="min-w-0 flex-1">
                                        <span className="text-[10px] font-bold uppercase tracking-wider text-[#A87520]">
                                            {rec.event_category}
                                        </span>
                                        <p className="font-serif text-sm font-bold text-[#24221E] truncate">
                                            {rec.name}
                                        </p>
                                        <p className="text-[11px] text-[#77736C] truncate">
                                            by {rec.supplier_name}
                                        </p>
                                        <div className="mt-1 flex items-center justify-between gap-2">
                                            <span className="text-xs font-extrabold text-[#24221E]">
                                                ₱{Number(rec.price || 0).toLocaleString('en-US', { minimumFractionDigits: 0 })}
                                            </span>
                                            <Link
                                                href={route('customer.bookings.create', { package_id: rec.id })}
                                                className="text-[11px] font-bold text-[#C99632] hover:text-[#A87520]"
                                            >
                                                Book Now →
                                            </Link>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* Section Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center rounded-md bg-[#EFE7D8] px-2.5 py-1 text-xs font-bold text-[#A87520]">
                                📦 Curated Packages
                            </span>
                            <span className="text-xs text-[#77736C]">• Individual &amp; Collaborative Team Packages</span>
                        </div>
                        <h2 className="mt-2 font-serif text-2xl sm:text-3xl lg:text-4xl font-bold tracking-tight text-[#24221E]">
                            Browse Event &amp; Wedding Packages
                        </h2>
                        <p className="mt-1.5 text-xs sm:text-sm text-[#77736C] max-w-2xl leading-relaxed">
                            Complete turnkey event packages combining styling, photography, catering, and planning from top event partners and multi-partner teams.
                        </p>
                    </div>
                </div>

                {/* Filter and Search Bar Card */}
                <div className="mt-8 rounded-3xl border border-[#EFE7D8] bg-white p-4 sm:p-5 shadow-xs space-y-4">
                    {/* Top Segment: Package Type Switcher */}
                    <div className="flex items-center gap-2 overflow-x-auto pb-1">
                        <span className="text-xs font-bold uppercase tracking-wider text-[#77736C] mr-2 shrink-0">
                            Package Type:
                        </span>
                        <button
                            type="button"
                            onClick={() => handleTypeChange('all')}
                            className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0 ${
                                selectedType === 'all'
                                    ? 'bg-[#C99632] text-white shadow-2xs'
                                    : 'bg-[#F8F5EF] text-[#24221E] hover:bg-[#EFE7D8]'
                            }`}
                        >
                            All Packages
                        </button>
                        <button
                            type="button"
                            onClick={() => handleTypeChange('individual')}
                            className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0 ${
                                selectedType === 'individual'
                                    ? 'bg-[#C99632] text-white shadow-2xs'
                                    : 'bg-[#F8F5EF] text-[#24221E] hover:bg-[#EFE7D8]'
                            }`}
                        >
                            Individual Event Partner Packages
                        </button>
                        <button
                            type="button"
                            onClick={() => handleTypeChange('team')}
                            className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0 flex items-center gap-1.5 ${
                                selectedType === 'team'
                                    ? 'bg-[#C99632] text-white shadow-2xs'
                                    : 'bg-[#F8F5EF] text-[#24221E] hover:bg-[#EFE7D8]'
                            }`}
                        >
                            <span>👥</span>
                            <span>Team Packages</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => handleTypeChange('curated')}
                            className={`px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0 flex items-center gap-1.5 ${
                                selectedType === 'curated'
                                    ? 'bg-[#C99632] text-white shadow-2xs'
                                    : 'bg-[#F8F5EF] text-[#24221E] hover:bg-[#EFE7D8]'
                            }`}
                        >
                            <span>✨</span>
                            <span>Curated Picks</span>
                        </button>
                    </div>

                    {/* Filter Inputs Grid */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-2">
                        {/* Search Input */}
                        <div className="relative">
                            <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#77736C]">
                                🔍
                            </span>
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => handleSearchChange(e.target.value)}
                                placeholder="Search packages, team, inclusions..."
                                className="w-full rounded-xl border border-[#DCC9A8] bg-[#F8F5EF]/60 py-2.5 pl-10 pr-8 text-xs text-[#24221E] outline-none transition focus:border-[#C99632] focus:bg-white focus:ring-2 focus:ring-[#C99632]/20"
                            />
                            {search && (
                                <button
                                    type="button"
                                    onClick={() => handleSearchChange('')}
                                    aria-label="Clear search"
                                    className="absolute inset-y-0 right-0 flex items-center pr-3 text-xs text-[#77736C] hover:text-[#24221E] cursor-pointer"
                                >
                                    ✕
                                </button>
                            )}
                        </div>

                        {/* Event Category Filter */}
                        <select
                            value={selectedCategory}
                            onChange={(e) => handleCategoryChange(e.target.value)}
                            aria-label="Filter by Event Category"
                            className="rounded-xl border border-[#DCC9A8] bg-[#F8F5EF]/60 px-3.5 py-2.5 text-xs text-[#24221E] outline-none transition focus:border-[#C99632] focus:bg-white focus:ring-2 focus:ring-[#C99632]/20"
                        >
                            <option value="all">All Event Categories</option>
                            {selectedCategory !== 'all' &&
                                !eventCategories.some((cat) => String(cat.id) === String(selectedCategory)) && (
                                    <option value={selectedCategory}>{selectedCategory}</option>
                                )}
                            {eventCategories.map((cat) => (
                                <option key={cat.id} value={cat.id}>
                                    {cat.name}
                                </option>
                            ))}
                        </select>

                        {/* Supplier Filter */}
                        <select
                            value={selectedSupplier}
                            onChange={(e) => handleSupplierChange(e.target.value)}
                            aria-label="Filter by Event Partner or Coordinator"
                            className="rounded-xl border border-[#DCC9A8] bg-[#F8F5EF]/60 px-3.5 py-2.5 text-xs text-[#24221E] outline-none transition focus:border-[#C99632] focus:bg-white focus:ring-2 focus:ring-[#C99632]/20"
                        >
                            <option value="all">All Event Partners &amp; Coordinators</option>
                            {approvedSuppliers.map((sup) => (
                                <option key={sup.user_id} value={sup.user_id}>
                                    {sup.business_name}
                                </option>
                            ))}
                        </select>

                        {/* Price Range Filter */}
                        <select
                            value={selectedPriceRange}
                            onChange={(e) => handlePriceChange(e.target.value)}
                            aria-label="Filter by Price Range"
                            className="rounded-xl border border-[#DCC9A8] bg-[#F8F5EF]/60 px-3.5 py-2.5 text-xs text-[#24221E] outline-none transition focus:border-[#C99632] focus:bg-white focus:ring-2 focus:ring-[#C99632]/20"
                        >
                            <option value="all">Any Price Range</option>
                            <option value="under_20k">Under ₱20,000</option>
                            <option value="20k_50k">₱20,000 - ₱50,000</option>
                            <option value="50k_100k">₱50,000 - ₱100,000</option>
                            <option value="over_100k">Over ₱100,000</option>
                        </select>
                    </div>

                    {/* Secondary Row: Result counts and sort */}
                    <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[#EFE7D8]/70">
                        <div className="flex items-center gap-2">
                            <span className="text-xs font-bold text-[#A87520] bg-[#EFE7D8] px-3 py-1 rounded-xl">
                                {packages?.total || 0} {(packages?.total || 0) === 1 ? 'Package' : 'Packages'} Available
                            </span>

                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={clearFilters}
                                    className="text-xs font-bold text-red-600 hover:text-red-700 bg-red-50 px-3 py-1 rounded-xl cursor-pointer"
                                >
                                    Reset Filters ✕
                                </button>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            <span className="text-xs text-[#77736C]">Sort By:</span>
                            <select
                                value={selectedSort}
                                onChange={(e) => handleSortChange(e.target.value)}
                                aria-label="Sort Packages"
                                className="rounded-xl border border-[#DCC9A8] bg-white px-3 py-1.5 text-xs text-[#24221E] outline-none focus:border-[#C99632]"
                            >
                                <option value="featured">Featured / Top Packages</option>
                                <option value="price_asc">Price: Low to High</option>
                                <option value="price_desc">Price: High to Low</option>
                                <option value="newest">Newest First</option>
                            </select>
                        </div>
                    </div>
                </div>

                {/* Packages Grid */}
                {packageList.length > 0 ? (
                    <div className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        {packageList.map((pkg) => {
                            const isTeam = Boolean(pkg.team_id && pkg.team);
                            const supplier = pkg.supplier || pkg.team?.coordinator;
                            const profile = supplier?.supplier_profile || supplier?.supplierProfile;
                            const businessName = isTeam
                                ? `${pkg.team.name} (Team Package)`
                                : profile?.business_name || supplier?.name || 'Verified Event Partner';
                            const coordinatorName = profile?.business_name || supplier?.name;
                            const picture = getProfilePicture(profile);
                            const imageUrl = getPackageImage(pkg);
                            const acceptedMembers = pkg.team?.accepted_members || pkg.team?.acceptedMembers || [];
                            const servicesIncluded = pkg.services || [];
                            const inclusionsText = formatInclusions(pkg.inclusions);

                            return (
                                <div
                                    key={pkg.id}
                                    className="group flex flex-col justify-between overflow-hidden rounded-3xl border border-[#EFE7D8] bg-white shadow-xs transition duration-200 hover:-translate-y-1 hover:border-[#C99632] hover:shadow-lg"
                                >
                                    <div>
                                        {/* Package Cover Image Banner */}
                                        <div className="relative h-48 w-full overflow-hidden bg-slate-900">
                                            <img
                                                src={imageUrl}
                                                alt={pkg.name}
                                                className="h-full w-full object-cover transition duration-500 group-hover:scale-105"
                                                onError={(e) => {
                                                    e.target.onerror = null;
                                                    e.target.src = fallbackImage;
                                                }}
                                            />
                                            <div className="absolute inset-0 bg-gradient-to-t from-black/70 via-black/20 to-transparent" />

                                            {/* Top Floating Badges */}
                                            <div className="absolute top-3 inset-x-3 flex items-center justify-between gap-2">
                                                {isTeam ? (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-purple-600/90 backdrop-blur-xs px-2.5 py-1 text-[10px] font-bold text-white shadow-xs">
                                                        <span>👥</span>
                                                        <span>Team Package</span>
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center rounded-full bg-emerald-600/90 backdrop-blur-xs px-2.5 py-1 text-[10px] font-bold text-white shadow-xs">
                                                        ✓ Individual Package
                                                    </span>
                                                )}

                                                {pkg.is_top_package && (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/90 backdrop-blur-xs px-2.5 py-1 text-[10px] font-bold text-white shadow-xs">
                                                        ⭐ Top Rated
                                                    </span>
                                                )}
                                            </div>

                                            {/* Bottom Overlay Price & Category */}
                                            <div className="absolute bottom-3 inset-x-4 flex items-end justify-between">
                                                <span className="rounded-lg bg-black/60 px-2 py-1 text-[10px] font-bold text-white backdrop-blur-xs">
                                                    {pkg.event_category?.name || 'All Events'}
                                                </span>
                                                <span className="text-xl font-black text-white drop-shadow-md">
                                                    ₱{Number(pkg.price || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                                                </span>
                                            </div>
                                        </div>

                                        {/* Package Body */}
                                        <div className="p-5">
                                            <h3 className="text-base font-extrabold text-[#24221E] group-hover:text-[#A87520] transition-colors leading-snug">
                                                {pkg.name}
                                            </h3>

                                            {pkg.description && (
                                                <p className="mt-2 text-xs text-[#77736C] line-clamp-2 leading-relaxed">
                                                    {pkg.description}
                                                </p>
                                            )}

                                            {/* Services Included Chips */}
                                            {servicesIncluded.length > 0 && (
                                                <div className="mt-3 flex flex-wrap gap-1">
                                                    {servicesIncluded.slice(0, 4).map((s) => (
                                                        <span
                                                            key={s.id}
                                                            className="rounded-lg bg-[#EFE7D8]/80 px-2 py-0.5 text-[10px] font-semibold text-[#A87520]"
                                                        >
                                                            {s.name}
                                                        </span>
                                                    ))}
                                                    {servicesIncluded.length > 4 && (
                                                        <span className="rounded-lg bg-[#EFE7D8]/50 px-1.5 py-0.5 text-[10px] text-[#77736C]">
                                                            +{servicesIncluded.length - 4} more
                                                        </span>
                                                    )}
                                                </div>
                                            )}

                                            {/* Inclusions summary */}
                                            {inclusionsText && (
                                                <div className="mt-3.5 p-3 rounded-2xl bg-[#F8F5EF] border border-[#EFE7D8]">
                                                    <p className="text-[10px] font-bold uppercase tracking-wider text-[#77736C]">Key Inclusions:</p>
                                                    <p className="text-xs text-[#24221E] mt-0.5 line-clamp-2 leading-relaxed">
                                                        {inclusionsText}
                                                    </p>
                                                </div>
                                            )}

                                            {/* Supplier / Team Info */}
                                            <div className="mt-4 flex items-center gap-3 pt-3 border-t border-[#EFE7D8]">
                                                <Link
                                                    href={getSupplierUrl(supplier?.id)}
                                                    className="h-9 w-9 shrink-0 overflow-hidden rounded-full border border-white bg-gradient-to-tr from-[#C99632] to-[#A87520] text-white flex items-center justify-center font-bold text-xs shadow-2xs hover:scale-105 transition-transform"
                                                    title="View Profile"
                                                >
                                                    {picture ? (
                                                        <img src={picture} alt={businessName} className="h-full w-full object-cover" />
                                                    ) : (
                                                        coordinatorName?.charAt(0)?.toUpperCase() || 'S'
                                                    )}
                                                </Link>

                                                <div className="min-w-0 flex-1">
                                                    <p className="text-xs font-bold text-[#24221E] truncate">
                                                        {isTeam ? pkg.team.name : businessName}
                                                    </p>
                                                    <p className="text-[10px] text-[#77736C] truncate">
                                                        {isTeam
                                                            ? `Coordinated by ${coordinatorName} • ${acceptedMembers.length + 1} partners`
                                                            : profile?.address || 'Verified Event Partner'}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Action Bar */}
                                    <div className="p-5 pt-0 flex items-center justify-between gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setActivePackageModal(pkg)}
                                            className="rounded-xl border border-[#DCC9A8] bg-white px-3.5 py-2 text-xs font-bold text-[#24221E] hover:bg-[#EFE7D8] transition cursor-pointer"
                                        >
                                            View Details
                                        </button>

                                        <Link
                                            href={route('customer.bookings.create', { package_id: pkg.id })}
                                            className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#C99632] to-[#A87520] px-4 py-2 text-xs font-bold text-white shadow-xs hover:shadow-md transition transform active:scale-95"
                                        >
                                            <span>Book Now</span>
                                            <span>→</span>
                                        </Link>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                ) : (
                    /* Empty State */
                    <div className="mt-10 rounded-3xl border-2 border-dashed border-[#DCC9A8] bg-white p-12 text-center shadow-xs">
                        <div className="flex h-16 w-16 mx-auto items-center justify-center rounded-2xl bg-[#EFE7D8] text-3xl">
                            📦
                        </div>
                        <h3 className="mt-4 text-base font-bold text-[#24221E]">
                            {hasActiveFilters ? 'No packages match your search' : 'No packages available yet'}
                        </h3>
                        <p className="mt-1 text-xs text-[#77736C] max-w-md mx-auto">
                            {hasActiveFilters
                                ? 'Try resetting your filters or selecting a different package category or event partner.'
                                : 'Approved event partners and teams have not published any active packages yet. Please check back soon.'}
                        </p>
                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={clearFilters}
                                className="mt-5 inline-flex items-center gap-1.5 rounded-xl bg-[#C99632] px-5 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-[#A87520] transition cursor-pointer"
                            >
                                Reset All Filters
                            </button>
                        )}
                    </div>
                )}

                {/* Pagination */}
                {paginationLinks.length > 3 && (
                    <div className="mt-10 flex flex-wrap items-center justify-center gap-1.5">
                        {paginationLinks.map((link, idx) =>
                            link.url ? (
                                <Link
                                    key={idx}
                                    href={link.url}
                                    preserveScroll
                                    preserveState
                                    className={`px-3.5 py-2 rounded-xl text-xs font-bold transition ${
                                        link.active
                                            ? 'bg-[#C99632] text-white shadow-xs'
                                            : 'bg-white text-[#24221E] border border-[#EFE7D8] hover:bg-[#EFE7D8]'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={idx}
                                    className="px-3.5 py-2 rounded-xl text-xs font-bold bg-white/50 text-[#77736C]/50 border border-transparent cursor-not-allowed"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            )
                        )}
                    </div>
                )}
            </div>
            {/* Package Details Modal */}
            {activePackageModal && (() => {
                const modalIsTeam = Boolean(activePackageModal.team_id && activePackageModal.team);
                const modalSupplier = activePackageModal.supplier || activePackageModal.team?.coordinator;
                const modalProfile = modalSupplier?.supplier_profile || modalSupplier?.supplierProfile;
                const modalCoordinatorName = modalProfile?.business_name || modalSupplier?.name || 'Verified Event Partner';
                const modalInclusions = formatInclusions(activePackageModal.inclusions);
                const modalServices = activePackageModal.services || [];

                return (
                    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
                        <div className="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-8 max-h-[90vh] overflow-y-auto border border-[#EFE7D8] shadow-2xl">
                            <div className="flex items-start justify-between pb-4 border-b border-[#EFE7D8]">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="px-3 py-1 rounded-full bg-[#EFE7D8] text-[#A87520] text-[10px] font-bold uppercase tracking-wider">
                                            {activePackageModal.event_category?.name || 'All Events'}
                                        </span>
                                        <span className="px-3 py-1 rounded-full bg-[#F8F5EF] border border-[#DCC9A8] text-[#24221E] text-[10px] font-bold uppercase tracking-wider">
                                            {modalIsTeam ? 'Team Package' : 'Individual Package'}
                                        </span>
                                    </div>
                                    <h3 className="font-serif font-bold text-2xl text-[#24221E] mt-2">
                                        {activePackageModal.name}
                                    </h3>
                                    <p className="text-xs text-[#77736C] mt-1">
                                        {modalIsTeam
                                            ? `${activePackageModal.team.name} • Coordinated by ${modalCoordinatorName}`
                                            : `Provided by ${modalCoordinatorName}`}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setActivePackageModal(null)}
                                    aria-label="Close package details"
                                    className="p-2 text-[#77736C] hover:text-[#24221E] text-base font-bold cursor-pointer"
                                >
                                    ✕
                                </button>
                            </div>

                            <div className="mt-4 rounded-2xl overflow-hidden h-56 sm:h-64 w-full bg-[#EFE7D8]">
                                <img
                                    src={getPackageImage(activePackageModal)}
                                    alt={activePackageModal.name}
                                    className="w-full h-full object-cover"
                                    onError={(e) => {
                                        e.target.onerror = null;
                                        e.target.src = fallbackImage;
                                    }}
                                />
                            </div>

                            <div className="flex items-center justify-between mt-5 py-3.5 px-5 rounded-2xl bg-[#F8F5EF] border border-[#EFE7D8]">
                                <div>
                                    <span className="text-[10px] font-bold uppercase tracking-wider text-[#77736C]">Package Rate</span>
                                    <p className="font-serif font-bold text-2xl text-[#C99632]">
                                        ₱{Number(activePackageModal.price || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })}
                                    </p>
                                </div>
                                <Link
                                    href={route('customer.bookings.create', { package_id: activePackageModal.id })}
                                    className="inline-flex items-center gap-1.5 rounded-xl bg-gradient-to-r from-[#C99632] to-[#A87520] px-5 py-2.5 text-xs font-bold text-white shadow-xs hover:shadow-md transition"
                                >
                                    <span>Book Now</span>
                                    <span>→</span>
                                </Link>
                            </div>

                            <div className="mt-6 space-y-4 text-xs text-[#77736C]">
                                {activePackageModal.description && (
                                    <div>
                                        <h4 className="font-serif font-bold text-sm text-[#24221E] mb-1.5">Description</h4>
                                        <p className="leading-relaxed whitespace-pre-line">{activePackageModal.description}</p>
                                    </div>
                                )}

                                {modalServices.length > 0 && (
                                    <div>
                                        <h4 className="font-serif font-bold text-sm text-[#24221E] mb-2">Included Services</h4>
                                        <div className="flex flex-wrap gap-1.5">
                                            {modalServices.map((s) => (
                                                <span
                                                    key={s.id}
                                                    className="rounded-lg bg-[#EFE7D8]/80 px-2.5 py-1 text-[11px] font-semibold text-[#A87520]"
                                                >
                                                    {s.name}
                                                </span>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                {modalInclusions && (
                                    <div>
                                        <h4 className="font-serif font-bold text-sm text-[#24221E] mb-1.5">Package Inclusions</h4>
                                        <div className="p-4 rounded-2xl bg-[#F8F5EF] border border-[#EFE7D8] whitespace-pre-line leading-relaxed text-[#24221E]">
                                            {modalInclusions}
                                        </div>
                                    </div>
                                )}

                                <div className="pt-4 border-t border-[#EFE7D8] flex flex-wrap items-center justify-between gap-3">
                                    <Link
                                        href={getSupplierUrl(modalSupplier?.id)}
                                        className="rounded-xl border border-[#DCC9A8] bg-white px-4 py-2 text-xs font-bold text-[#24221E] hover:bg-[#EFE7D8] transition"
                                    >
                                        {modalIsTeam ? 'View Team Coordinator' : 'View Event Partner Profile'}
                                    </Link>
                                    <button
                                        type="button"
                                        onClick={() => setActivePackageModal(null)}
                                        className="rounded-xl px-4 py-2 text-xs font-semibold text-[#77736C] hover:text-[#24221E] cursor-pointer"
                                    >
                                        Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                );
            })()}
        </section>
    );
}
