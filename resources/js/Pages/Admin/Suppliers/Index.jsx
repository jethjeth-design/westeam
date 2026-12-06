import DashboardLayout from '@/Layouts/DashboardLayout';
import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { Head, router, usePage } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';

const QUICK_REJECTION_REASONS = [
    'Incomplete business profile details',
    'Missing or invalid contact information',
    'Unclear or missing profile/cover photos',
    'Service category does not match offerings',
];

function resolveStorageUrl(explicitUrl, rawPath) {
    const value = explicitUrl || rawPath;
    if (!value) {
        return null;
    }

    if (
        value.startsWith('http://') ||
        value.startsWith('https://') ||
        value.startsWith('/')
    ) {
        return value;
    }

    return `/storage/${value.replace(/^\/+/, '')}`;
}

function SupplierAvatar({ supplier, className = 'h-11 w-11 rounded-2xl', textClassName = 'text-sm' }) {
    const src = resolveStorageUrl(supplier?.profile_picture_url, supplier?.profile_picture);
    const [imgError, setImgError] = useState(false);

    useEffect(() => {
        setImgError(false);
    }, [src]);

    const name = supplier?.business_name || supplier?.user?.name || 'E';
    const initial = name.trim().charAt(0).toUpperCase() || 'E';

    return (
        <div
            className={`relative shrink-0 overflow-hidden bg-gradient-to-br from-champagnegold to-darkgold text-white font-black flex items-center justify-center shadow-xs ${className}`}
        >
            {src && !imgError ? (
                <img
                    src={src}
                    alt={name}
                    className="h-full w-full object-cover"
                    onError={() => setImgError(true)}
                />
            ) : (
                <span className={textClassName}>{initial}</span>
            )}
        </div>
    );
}

function StatusBadge({ status }) {
    const config = {
        pending: {
            classes: 'bg-amber-50 text-amber-800 ring-amber-600/20',
            dot: 'bg-amber-500 animate-pulse',
            label: 'Pending Review',
        },
        approved: {
            classes: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            dot: 'bg-emerald-500',
            label: 'Approved',
        },
        rejected: {
            classes: 'bg-red-50 text-red-700 ring-red-600/20',
            dot: 'bg-red-500',
            label: 'Rejected',
        },
    }[status] || {
        classes: 'bg-champagne text-warmgray ring-warmbeige',
        dot: 'bg-warmgray',
        label: status || 'Unknown',
    };

    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ring-1 ring-inset ${config.classes}`}
        >
            <span className={`h-1.5 w-1.5 rounded-full ${config.dot}`} />
            {config.label}
        </span>
    );
}

export default function Index({
    suppliers,
    filters = {},
    stats = { total: 0, pending: 0, approved: 0, rejected: 0 },
    initialSupplier = null,
}) {
    const { errors } = usePage().props;

    const [search, setSearch] = useState(filters.search || '');
    const [status, setStatus] = useState(filters.status || 'all');

    // Unified modal state: 'view' | 'approve' | 'reject' | null
    const [activeModal, setActiveModal] = useState(initialSupplier ? 'view' : null);
    const [selectedSupplier, setSelectedSupplier] = useState(initialSupplier);
    const [coverError, setCoverError] = useState(false);

    const [rejectionReason, setRejectionReason] = useState('');
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (initialSupplier) {
            setSelectedSupplier(initialSupplier);
            setActiveModal('view');
        }
    }, [initialSupplier]);

    useEffect(() => {
        setCoverError(false);
    }, [selectedSupplier?.id]);

    /*
    |--------------------------------------------------------------------------
    | Filtering & Search
    |--------------------------------------------------------------------------
    */

    const applyFilters = (nextSearch, nextStatus) => {
        router.get(
            route('admin.suppliers.index'),
            {
                search: nextSearch,
                status: nextStatus,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        applyFilters(search, status);
    };

    const handleStatusChange = (nextStatus) => {
        setStatus(nextStatus);
        applyFilters(search, nextStatus);
    };

    const handleClearSearch = () => {
        setSearch('');
        applyFilters('', status);
    };

    /*
    |--------------------------------------------------------------------------
    | Modal Handlers
    |--------------------------------------------------------------------------
    */

    const openModal = (type, supplier) => {
        setSelectedSupplier(supplier);
        if (type === 'reject') {
            setRejectionReason(supplier?.rejection_reason || '');
        }
        setActiveModal(type);
    };

    const closeModal = () => {
        if (processing) {
            return;
        }
        setActiveModal(null);
    };

    const approveSupplier = () => {
        if (!selectedSupplier || processing) {
            return;
        }

        setProcessing(true);

        router.post(
            route('admin.suppliers.approve', selectedSupplier.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveModal(null);
                    setSelectedSupplier(null);
                },
                onFinish: () => {
                    setProcessing(false);
                },
            }
        );
    };

    const rejectSupplier = (e) => {
        e.preventDefault();
        if (!selectedSupplier || processing) {
            return;
        }

        setProcessing(true);

        router.post(
            route('admin.suppliers.reject', selectedSupplier.id),
            {
                rejection_reason: rejectionReason,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActiveModal(null);
                    setSelectedSupplier(null);
                    setRejectionReason('');
                },
                onFinish: () => {
                    setProcessing(false);
                },
            }
        );
    };

    const handleQuickReason = (reason) => {
        setRejectionReason((prev) => {
            const trimmed = prev.trim();
            if (!trimmed) {
                return reason;
            }
            if (trimmed.includes(reason)) {
                return prev;
            }
            return `${trimmed}. ${reason}`;
        });
    };

    const supplierList = suppliers?.data || [];
    const coverSrc = resolveStorageUrl(
        selectedSupplier?.cover_photo_url,
        selectedSupplier?.cover_photo
    );

    const statusTabs = [
        { key: 'all', label: 'All Partners', count: stats.total ?? 0 },
        { key: 'pending', label: 'Pending', count: stats.pending ?? 0 },
        { key: 'approved', label: 'Approved', count: stats.approved ?? 0 },
        { key: 'rejected', label: 'Rejected', count: stats.rejected ?? 0 },
    ];

    const statCards = [
        {
            key: 'all',
            label: 'Total Event Partners',
            value: stats.total ?? 0,
            icon: '🏢',
            valueClass: 'text-softcharcoal',
            iconBg: 'bg-champagne text-darkgold',
        },
        {
            key: 'pending',
            label: 'Pending Review',
            value: stats.pending ?? 0,
            icon: '⏳',
            valueClass: 'text-amber-600',
            iconBg: 'bg-amber-50 text-amber-600',
        },
        {
            key: 'approved',
            label: 'Approved Partners',
            value: stats.approved ?? 0,
            icon: '✓',
            valueClass: 'text-emerald-600',
            iconBg: 'bg-emerald-50 text-emerald-600',
        },
        {
            key: 'rejected',
            label: 'Rejected',
            value: stats.rejected ?? 0,
            icon: '✕',
            valueClass: 'text-red-600',
            iconBg: 'bg-red-50 text-red-600',
        },
    ];

    return (
        <DashboardLayout>
            <Head title="Event Partners - Admin" />

            <div className="min-h-screen bg-ivory/60 p-4 sm:p-6 lg:p-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    {/* =====================================================
                        HEADER
                    ====================================================== */}
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div>
                            <div className="flex items-center gap-2">
                                <span className="inline-flex items-center rounded-md bg-champagne px-2.5 py-1 text-xs font-bold text-darkgold ring-1 ring-inset ring-warmbeige">
                                    🛡️ Admin Portal
                                </span>
                                <span className="text-xs text-warmgray">• Partner Verification</span>
                            </div>
                            <h1 className="mt-2 text-2xl sm:text-3xl font-black tracking-tight text-softcharcoal">
                                Event Partners
                            </h1>
                            <p className="mt-1 text-sm text-warmgray">
                                Review business profiles, verify credentials, and approve or reject event partner applications.
                            </p>
                        </div>

                        {stats.pending > 0 && (
                            <button
                                type="button"
                                onClick={() => handleStatusChange('pending')}
                                className="inline-flex items-center gap-2 self-start sm:self-auto rounded-2xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-bold text-amber-800 shadow-2xs transition hover:bg-amber-100 cursor-pointer"
                            >
                                <span className="h-2 w-2 rounded-full bg-amber-500 animate-pulse" />
                                <span>{stats.pending} awaiting verification</span>
                            </button>
                        )}
                    </div>

                    {/* =====================================================
                        KPI STAT CARDS
                    ====================================================== */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {statCards.map((card) => {
                            const isSelected = status === card.key;
                            return (
                                <button
                                    key={card.key}
                                    type="button"
                                    onClick={() => handleStatusChange(card.key)}
                                    className={`text-left rounded-3xl border bg-white p-5 shadow-xs transition hover:shadow-md cursor-pointer ${
                                        isSelected
                                            ? 'border-champagnegold ring-2 ring-champagne'
                                            : 'border-warmbeige/80 hover:border-warmbeige'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                            {card.label}
                                        </span>
                                        <span
                                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-base font-bold ${card.iconBg}`}
                                        >
                                            {card.icon}
                                        </span>
                                    </div>
                                    <p className={`mt-2.5 text-2xl sm:text-3xl font-black ${card.valueClass}`}>
                                        {card.value}
                                    </p>
                                </button>
                            );
                        })}
                    </div>

                    {/* =====================================================
                        FILTER TABS + SEARCH BAR
                    ====================================================== */}
                    <div className="rounded-3xl border border-warmbeige/80 bg-white p-4 sm:p-5 shadow-xs space-y-4">
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            {/* Status Tabs */}
                            <div className="flex flex-wrap gap-1.5 rounded-2xl bg-ivory p-1.5 border border-champagne">
                                {statusTabs.map((tab) => {
                                    const active = status === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => handleStatusChange(tab.key)}
                                            className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer ${
                                                active
                                                    ? 'bg-champagnegold text-white shadow-xs'
                                                    : 'text-softcharcoal hover:bg-champagne/60'
                                            }`}
                                        >
                                            <span>{tab.label}</span>
                                            <span
                                                className={`rounded-full px-1.5 py-0.5 text-[10px] font-extrabold ${
                                                    active
                                                        ? 'bg-white/25 text-white'
                                                        : 'bg-champagne text-darkgold'
                                                }`}
                                            >
                                                {tab.count}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            {/* Search Form */}
                            <form
                                onSubmit={handleSearchSubmit}
                                className="flex flex-1 flex-col gap-2 sm:flex-row lg:max-w-md"
                            >
                                <div className="relative flex-1">
                                    <span className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-warmgray">
                                        <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                    </span>
                                    <input
                                        type="text"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Search business, owner, email, location..."
                                        className="w-full rounded-xl border border-warmbeige bg-ivory/60 py-2.5 pl-10 pr-8 text-xs text-softcharcoal outline-none transition focus:border-champagnegold focus:bg-white focus:ring-2 focus:ring-champagne"
                                    />
                                    {search && (
                                        <button
                                            type="button"
                                            onClick={handleClearSearch}
                                            aria-label="Clear search"
                                            className="absolute inset-y-0 right-0 flex items-center pr-3 text-xs font-bold text-warmgray hover:text-softcharcoal cursor-pointer"
                                        >
                                            ✕
                                        </button>
                                    )}
                                </div>

                                <button
                                    type="submit"
                                    className="rounded-xl bg-champagnegold px-5 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-darkgold active:scale-95 cursor-pointer"
                                >
                                    Search
                                </button>
                            </form>
                        </div>
                    </div>

                    {/* =====================================================
                        EVENT PARTNERS TABLE (DESKTOP) & CARDS (MOBILE)
                    ====================================================== */}
                    <div className="overflow-hidden rounded-3xl border border-warmbeige/80 bg-white shadow-xs">
                        {supplierList.length > 0 ? (
                            <>
                                {/* Desktop Table */}
                                <div className="hidden md:block overflow-x-auto">
                                    <table className="min-w-full divide-y divide-champagne">
                                        <thead className="bg-ivory">
                                            <tr>
                                                <th className="px-6 py-4 text-left text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Event Partner
                                                </th>
                                                <th className="px-6 py-4 text-left text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Contact & Location
                                                </th>
                                                <th className="px-6 py-4 text-left text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Categories
                                                </th>
                                                <th className="px-6 py-4 text-left text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Status
                                                </th>
                                                <th className="px-6 py-4 text-right text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Actions
                                                </th>
                                            </tr>
                                        </thead>

                                        <tbody className="divide-y divide-champagne/80">
                                            {supplierList.map((supplier) => (
                                                <tr
                                                    key={supplier.id}
                                                    className="transition hover:bg-ivory/70"
                                                >
                                                    {/* Partner Identity */}
                                                    <td className="px-6 py-4">
                                                        <div className="flex items-center gap-3.5">
                                                            <SupplierAvatar
                                                                supplier={supplier}
                                                                className="h-12 w-12 rounded-2xl"
                                                                textClassName="text-base"
                                                            />
                                                            <div className="min-w-0">
                                                                <div className="flex items-center gap-2">
                                                                    <p className="truncate font-bold text-sm text-softcharcoal">
                                                                        {supplier.business_name || supplier.user?.name || 'Unnamed Partner'}
                                                                    </p>
                                                                    {supplier.is_featured && (
                                                                        <span className="inline-flex items-center rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-inset ring-amber-300">
                                                                            ★ Featured
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <p className="truncate text-xs text-warmgray">
                                                                    {supplier.user?.email}
                                                                </p>
                                                                {supplier.business_name && supplier.user?.name && (
                                                                    <p className="truncate text-[11px] text-warmgray/80">
                                                                        Owner: {supplier.user.name}
                                                                    </p>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>

                                                    {/* Contact & Location */}
                                                    <td className="px-6 py-4 text-xs">
                                                        <p className="font-semibold text-softcharcoal">
                                                            {supplier.contact_number || (
                                                                <span className="font-normal text-warmgray">No contact #</span>
                                                            )}
                                                        </p>
                                                        <p className="mt-0.5 max-w-[210px] truncate text-warmgray">
                                                            {supplier.address || 'No address provided'}
                                                        </p>
                                                    </td>

                                                    {/* Categories */}
                                                    <td className="px-6 py-4">
                                                        <div className="flex flex-wrap gap-1.5 max-w-[220px]">
                                                            {supplier.categories?.length > 0 ? (
                                                                <>
                                                                    {supplier.categories.slice(0, 2).map((category) => (
                                                                        <span
                                                                            key={category.id}
                                                                            className="rounded-lg bg-champagne px-2.5 py-1 text-[11px] font-bold text-darkgold"
                                                                        >
                                                                            {category.name}
                                                                        </span>
                                                                    ))}
                                                                    {supplier.categories.length > 2 && (
                                                                        <span className="rounded-lg bg-ivory px-2 py-1 text-[11px] font-semibold text-warmgray border border-warmbeige">
                                                                            +{supplier.categories.length - 2}
                                                                        </span>
                                                                    )}
                                                                </>
                                                            ) : (
                                                                <span className="text-xs italic text-warmgray">
                                                                    No category
                                                                </span>
                                                            )}
                                                        </div>
                                                    </td>

                                                    {/* Status */}
                                                    <td className="px-6 py-4 whitespace-nowrap">
                                                        <StatusBadge status={supplier.status} />
                                                    </td>

                                                    {/* Actions */}
                                                    <td className="px-6 py-4 whitespace-nowrap">
                                                        <div className="flex justify-end gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() => openModal('view', supplier)}
                                                                className="rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/50 cursor-pointer"
                                                            >
                                                                View
                                                            </button>

                                                            {supplier.status !== 'approved' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openModal('approve', supplier)}
                                                                    className="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white shadow-2xs transition hover:bg-emerald-700 cursor-pointer"
                                                                >
                                                                    Approve
                                                                </button>
                                                            )}

                                                            {supplier.status === 'pending' && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openModal('reject', supplier)}
                                                                    className="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-bold text-red-700 transition hover:bg-red-600 hover:text-white cursor-pointer"
                                                                >
                                                                    Reject
                                                                </button>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile Cards */}
                                <div className="divide-y divide-champagne md:hidden">
                                    {supplierList.map((supplier) => (
                                        <div key={supplier.id} className="p-4 space-y-3">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex items-center gap-3 min-w-0">
                                                    <SupplierAvatar
                                                        supplier={supplier}
                                                        className="h-12 w-12 rounded-2xl"
                                                        textClassName="text-base"
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="truncate font-bold text-sm text-softcharcoal">
                                                            {supplier.business_name || supplier.user?.name || 'Unnamed Partner'}
                                                        </p>
                                                        <p className="truncate text-xs text-warmgray">
                                                            {supplier.user?.email}
                                                        </p>
                                                    </div>
                                                </div>
                                                <StatusBadge status={supplier.status} />
                                            </div>

                                            <div className="grid grid-cols-2 gap-2 rounded-2xl bg-ivory p-3 text-xs">
                                                <div>
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">Contact</p>
                                                    <p className="mt-0.5 font-semibold text-softcharcoal truncate">
                                                        {supplier.contact_number || 'Not provided'}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">Location</p>
                                                    <p className="mt-0.5 font-semibold text-softcharcoal truncate">
                                                        {supplier.address || 'Not provided'}
                                                    </p>
                                                </div>
                                            </div>

                                            {supplier.categories?.length > 0 && (
                                                <div className="flex flex-wrap gap-1.5">
                                                    {supplier.categories.map((cat) => (
                                                        <span
                                                            key={cat.id}
                                                            className="rounded-lg bg-champagne px-2.5 py-0.5 text-[11px] font-bold text-darkgold"
                                                        >
                                                            {cat.name}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}

                                            <div className="flex flex-wrap gap-2 pt-1">
                                                <button
                                                    type="button"
                                                    onClick={() => openModal('view', supplier)}
                                                    className="flex-1 rounded-xl border border-warmbeige bg-white py-2 text-xs font-bold text-softcharcoal hover:bg-champagne/40"
                                                >
                                                    View Details
                                                </button>
                                                {supplier.status !== 'approved' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openModal('approve', supplier)}
                                                        className="flex-1 rounded-xl bg-emerald-600 py-2 text-xs font-bold text-white hover:bg-emerald-700"
                                                    >
                                                        Approve
                                                    </button>
                                                )}
                                                {supplier.status === 'pending' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openModal('reject', supplier)}
                                                        className="flex-1 rounded-xl border border-red-200 bg-red-50 py-2 text-xs font-bold text-red-700 hover:bg-red-600 hover:text-white"
                                                    >
                                                        Reject
                                                    </button>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="px-6 py-16 text-center">
                                <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-champagne text-2xl">
                                    🏢
                                </div>
                                <h3 className="mt-4 text-base font-extrabold text-softcharcoal">
                                    No event partners found
                                </h3>
                                <p className="mt-1 text-xs text-warmgray max-w-sm mx-auto">
                                    Try clearing your search query or switching to a different status filter.
                                </p>
                                {(search || status !== 'all') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearch('');
                                            setStatus('all');
                                            applyFilters('', 'all');
                                        }}
                                        className="mt-4 inline-flex items-center rounded-xl border border-warmbeige bg-white px-4 py-2 text-xs font-bold text-softcharcoal hover:bg-champagne/40 cursor-pointer"
                                    >
                                        Reset Filters
                                    </button>
                                )}
                            </div>
                        )}
                    </div>

                    {/* =====================================================
                        PAGINATION
                    ====================================================== */}
                    {suppliers?.links && suppliers.links.length > 3 && (
                        <div className="flex flex-col items-center justify-between gap-3 sm:flex-row">
                            <p className="text-xs text-warmgray">
                                Showing <span className="font-bold text-softcharcoal">{suppliers.from || 0}</span> to{' '}
                                <span className="font-bold text-softcharcoal">{suppliers.to || 0}</span> of{' '}
                                <span className="font-bold text-softcharcoal">{suppliers.total || 0}</span> event partners
                            </p>

                            <div className="flex flex-wrap gap-1.5">
                                {suppliers.links.map((link, index) => (
                                    <button
                                        key={index}
                                        type="button"
                                        disabled={!link.url}
                                        onClick={() =>
                                            link.url &&
                                            router.get(link.url, {}, { preserveState: true, preserveScroll: true })
                                        }
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`rounded-xl px-3.5 py-2 text-xs font-bold transition ${
                                            link.active
                                                ? 'bg-champagnegold text-white shadow-xs'
                                                : 'border border-warmbeige bg-white text-softcharcoal hover:bg-ivory'
                                        } ${!link.url ? 'cursor-not-allowed opacity-45' : 'cursor-pointer'}`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* =====================================================
                VIEW SUPPLIER MODAL (Accessible Dialog)
            ====================================================== */}
            <Transition appear show={activeModal === 'view' && Boolean(selectedSupplier)} as={Fragment}>
                <Dialog as="div" className="relative z-50" onClose={closeModal}>
                    <TransitionChild
                        as={Fragment}
                        enter="ease-out duration-200"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-150"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-softcharcoal/70 backdrop-blur-xs" />
                    </TransitionChild>

                    <div className="fixed inset-0 overflow-y-auto p-4 sm:p-6">
                        <div className="flex min-h-full items-center justify-center">
                            <TransitionChild
                                as={Fragment}
                                enter="ease-out duration-200"
                                enterFrom="opacity-0 scale-95 translate-y-2"
                                enterTo="opacity-100 scale-100 translate-y-0"
                                leave="ease-in duration-150"
                                leaveFrom="opacity-100 scale-100 translate-y-0"
                                leaveTo="opacity-0 scale-95 translate-y-2"
                            >
                                <DialogPanel className="flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-3xl border border-warmbeige/70 bg-white shadow-2xl">
                                    {selectedSupplier && (
                                        <>
                                            {/* Fixed Hero Header */}
                                            <div className="relative h-44 sm:h-48 w-full shrink-0 overflow-hidden bg-gradient-to-br from-softcharcoal via-warmgray-800 to-darkgold">
                                                {coverSrc && !coverError && (
                                                    <img
                                                        src={coverSrc}
                                                        alt="Cover"
                                                        className="absolute inset-0 h-full w-full object-cover"
                                                        onError={() => setCoverError(true)}
                                                    />
                                                )}
                                                <div className="absolute inset-0 bg-gradient-to-t from-black/80 via-black/35 to-black/15" />

                                                {/* Top Controls */}
                                                <div className="relative z-10 flex items-center justify-between px-5 pt-4">
                                                    <div className="flex items-center gap-2">
                                                        <StatusBadge status={selectedSupplier.status} />
                                                        {selectedSupplier.is_featured && (
                                                            <span className="inline-flex items-center rounded-full bg-amber-400/90 px-2.5 py-1 text-[11px] font-black text-softcharcoal shadow-xs">
                                                                ★ Featured
                                                            </span>
                                                        )}
                                                    </div>

                                                    <button
                                                        type="button"
                                                        onClick={closeModal}
                                                        aria-label="Close modal"
                                                        className="flex h-9 w-9 items-center justify-center rounded-full bg-black/35 text-white backdrop-blur-sm transition hover:bg-black/55 cursor-pointer"
                                                    >
                                                        ✕
                                                    </button>
                                                </div>

                                                {/* Partner Identity Inside Fixed Header */}
                                                <div className="absolute inset-x-0 bottom-0 z-10 flex items-end gap-4 px-5 pb-4 sm:px-6">
                                                    <SupplierAvatar
                                                        supplier={selectedSupplier}
                                                        className="h-16 w-16 sm:h-20 sm:w-20 rounded-2xl border-2 border-white shadow-lg"
                                                        textClassName="text-2xl sm:text-3xl"
                                                    />
                                                    <div className="min-w-0 flex-1 text-white">
                                                        <h2 className="truncate text-lg sm:text-xl font-black leading-tight drop-shadow-xs">
                                                            {selectedSupplier.business_name || selectedSupplier.user?.name}
                                                        </h2>
                                                        <p className="truncate text-xs sm:text-sm text-white/85">
                                                            {selectedSupplier.user?.email}
                                                        </p>
                                                        {selectedSupplier.user?.name && selectedSupplier.business_name && (
                                                            <p className="truncate text-[11px] text-white/75">
                                                                Account Owner: {selectedSupplier.user.name}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Scrollable Body */}
                                            <div className="flex-1 overflow-y-auto p-5 sm:p-6 space-y-5">
                                                {/* Rejection Notice if Rejected */}
                                                {selectedSupplier.status === 'rejected' && (
                                                    <div className="rounded-2xl border border-red-200 bg-red-50 p-4">
                                                        <p className="text-[11px] font-extrabold uppercase tracking-wider text-red-700">
                                                            Rejection Reason
                                                        </p>
                                                        <p className="mt-1 text-xs sm:text-sm text-red-900">
                                                            {selectedSupplier.rejection_reason || 'No specific reason recorded.'}
                                                        </p>
                                                    </div>
                                                )}

                                                {/* Quick Metrics Strip */}
                                                <div className="grid grid-cols-3 gap-3">
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">Experience</p>
                                                        <p className="mt-1 text-sm font-black text-softcharcoal">
                                                            {selectedSupplier.years_of_experience != null
                                                                ? `${selectedSupplier.years_of_experience} yrs`
                                                                : '—'}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">Bookings</p>
                                                        <p className="mt-1 text-sm font-black text-softcharcoal">
                                                            {selectedSupplier.booking_items_count ?? 0}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">Reviews</p>
                                                        <p className="mt-1 text-sm font-black text-softcharcoal">
                                                            {selectedSupplier.reviews_count ?? 0}
                                                        </p>
                                                    </div>
                                                </div>

                                                {/* Business Info Grid */}
                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <div className="flex items-start gap-3 rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-base shadow-2xs">
                                                            📞
                                                        </span>
                                                        <div className="min-w-0">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Contact Number
                                                            </p>
                                                            <p className="mt-0.5 text-sm font-semibold text-softcharcoal break-words">
                                                                {selectedSupplier.contact_number || (
                                                                    <span className="font-normal text-warmgray">Not provided</span>
                                                                )}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="flex items-start gap-3 rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-base shadow-2xs">
                                                            📍
                                                        </span>
                                                        <div className="min-w-0">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Address
                                                            </p>
                                                            <p className="mt-0.5 text-sm font-semibold text-softcharcoal break-words">
                                                                {selectedSupplier.address || (
                                                                    <span className="font-normal text-warmgray">Not provided</span>
                                                                )}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="flex items-start gap-3 rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-base shadow-2xs">
                                                            🔗
                                                        </span>
                                                        <div className="min-w-0 flex-1">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Facebook Page
                                                            </p>
                                                            {selectedSupplier.facebook_page || selectedSupplier.facebook_url ? (
                                                                <a
                                                                    href={
                                                                        (selectedSupplier.facebook_page || selectedSupplier.facebook_url).startsWith('http')
                                                                            ? selectedSupplier.facebook_page || selectedSupplier.facebook_url
                                                                            : `https://${selectedSupplier.facebook_page || selectedSupplier.facebook_url}`
                                                                    }
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="mt-0.5 block truncate text-sm font-semibold text-darkgold hover:underline"
                                                                >
                                                                    {selectedSupplier.facebook_page || selectedSupplier.facebook_url}
                                                                </a>
                                                            ) : (
                                                                <p className="mt-0.5 text-sm text-warmgray">Not provided</p>
                                                            )}
                                                        </div>
                                                    </div>

                                                    <div className="flex items-start gap-3 rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-base shadow-2xs">
                                                            🗓️
                                                        </span>
                                                        <div className="min-w-0">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Submitted / Updated
                                                            </p>
                                                            <p className="mt-0.5 text-sm font-semibold text-softcharcoal">
                                                                {selectedSupplier.updated_at
                                                                    ? new Date(selectedSupplier.updated_at).toLocaleDateString('en-US', {
                                                                          month: 'short',
                                                                          day: 'numeric',
                                                                          year: 'numeric',
                                                                      })
                                                                    : '—'}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Categories */}
                                                <div>
                                                    <p className="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                        Event Partner Categories
                                                    </p>
                                                    {selectedSupplier.categories?.length > 0 ? (
                                                        <div className="flex flex-wrap gap-2">
                                                            {selectedSupplier.categories.map((cat) => (
                                                                <span
                                                                    key={cat.id}
                                                                    className="rounded-xl bg-champagne px-3 py-1.5 text-xs font-bold text-darkgold ring-1 ring-inset ring-warmbeige"
                                                                >
                                                                    {cat.name}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    ) : (
                                                        <p className="text-xs italic text-warmgray">
                                                            No categories selected by this partner.
                                                        </p>
                                                    )}
                                                </div>

                                                {/* Description */}
                                                <div>
                                                    <p className="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                        About Business
                                                    </p>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <p className="whitespace-pre-line text-sm leading-relaxed text-softcharcoal">
                                                            {selectedSupplier.description || (
                                                                <span className="italic text-warmgray">
                                                                    No business description provided.
                                                                </span>
                                                            )}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Fixed Footer */}
                                            <div className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-champagne bg-ivory px-5 py-4 sm:px-6">
                                                <button
                                                    type="button"
                                                    onClick={closeModal}
                                                    className="rounded-xl border border-warmbeige bg-white px-4 py-2.5 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/40 cursor-pointer"
                                                >
                                                    Close
                                                </button>

                                                <div className="flex flex-wrap items-center gap-2">
                                                    {selectedSupplier.status !== 'rejected' && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openModal('reject', selectedSupplier)}
                                                            className="rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-bold text-red-700 transition hover:bg-red-600 hover:text-white cursor-pointer"
                                                        >
                                                            ✕ Reject
                                                        </button>
                                                    )}

                                                    {selectedSupplier.status !== 'approved' && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openModal('approve', selectedSupplier)}
                                                            className="rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 cursor-pointer"
                                                        >
                                                            ✓ Approve Event Partner
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        </>
                                    )}
                                </DialogPanel>
                            </TransitionChild>
                        </div>
                    </div>
                </Dialog>
            </Transition>

            {/* =====================================================
                APPROVE CONFIRMATION MODAL
            ====================================================== */}
            <Transition appear show={activeModal === 'approve' && Boolean(selectedSupplier)} as={Fragment}>
                <Dialog as="div" className="relative z-[60]" onClose={closeModal}>
                    <TransitionChild
                        as={Fragment}
                        enter="ease-out duration-200"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-150"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-softcharcoal/75 backdrop-blur-xs" />
                    </TransitionChild>

                    <div className="fixed inset-0 overflow-y-auto p-4">
                        <div className="flex min-h-full items-center justify-center">
                            <TransitionChild
                                as={Fragment}
                                enter="ease-out duration-200"
                                enterFrom="opacity-0 scale-95"
                                enterTo="opacity-100 scale-100"
                                leave="ease-in duration-150"
                                leaveFrom="opacity-100 scale-100"
                                leaveTo="opacity-0 scale-95"
                            >
                                <DialogPanel className="w-full max-w-md overflow-hidden rounded-3xl border border-warmbeige/60 bg-white shadow-2xl">
                                    {selectedSupplier && (
                                        <>
                                            <div className="bg-gradient-to-br from-emerald-600 to-emerald-700 px-6 py-7 text-center text-white">
                                                <div className="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-white/20 text-2xl font-black shadow-inner backdrop-blur-xs">
                                                    ✓
                                                </div>
                                                <h2 className="text-xl font-black">Approve Event Partner?</h2>
                                                <p className="mt-1 text-xs text-emerald-100">
                                                    This partner will become visible to customers and able to accept bookings.
                                                </p>
                                            </div>

                                            <div className="p-6 space-y-4">
                                                <div className="flex items-center gap-3.5 rounded-2xl border border-emerald-100 bg-emerald-50/70 p-4">
                                                    <SupplierAvatar
                                                        supplier={selectedSupplier}
                                                        className="h-12 w-12 rounded-2xl"
                                                        textClassName="text-base"
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="truncate text-sm font-black text-softcharcoal">
                                                            {selectedSupplier.business_name || selectedSupplier.user?.name}
                                                        </p>
                                                        <p className="truncate text-xs text-warmgray">
                                                            {selectedSupplier.user?.email}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="flex gap-3 border-t border-champagne bg-ivory px-6 py-4">
                                                <button
                                                    type="button"
                                                    onClick={closeModal}
                                                    disabled={processing}
                                                    className="flex-1 rounded-xl border border-warmbeige bg-white py-2.5 text-xs font-bold text-softcharcoal transition hover:bg-champagne/40 disabled:opacity-50 cursor-pointer"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={approveSupplier}
                                                    disabled={processing}
                                                    className="flex-1 rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
                                                >
                                                    {processing ? 'Approving...' : '✓ Yes, Approve'}
                                                </button>
                                            </div>
                                        </>
                                    )}
                                </DialogPanel>
                            </TransitionChild>
                        </div>
                    </div>
                </Dialog>
            </Transition>

            {/* =====================================================
                REJECT CONFIRMATION MODAL
            ====================================================== */}
            <Transition appear show={activeModal === 'reject' && Boolean(selectedSupplier)} as={Fragment}>
                <Dialog as="div" className="relative z-[60]" onClose={closeModal}>
                    <TransitionChild
                        as={Fragment}
                        enter="ease-out duration-200"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-150"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-softcharcoal/75 backdrop-blur-xs" />
                    </TransitionChild>

                    <div className="fixed inset-0 overflow-y-auto p-4">
                        <div className="flex min-h-full items-center justify-center">
                            <TransitionChild
                                as={Fragment}
                                enter="ease-out duration-200"
                                enterFrom="opacity-0 scale-95"
                                enterTo="opacity-100 scale-100"
                                leave="ease-in duration-150"
                                leaveFrom="opacity-100 scale-100"
                                leaveTo="opacity-0 scale-95"
                            >
                                <DialogPanel className="w-full max-w-lg overflow-hidden rounded-3xl border border-warmbeige/60 bg-white shadow-2xl">
                                    {selectedSupplier && (
                                        <form onSubmit={rejectSupplier}>
                                            <div className="bg-gradient-to-br from-red-600 to-rose-600 px-6 py-5 text-white">
                                                <div className="flex items-center justify-between gap-3">
                                                    <div className="flex items-center gap-3">
                                                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-white/20 text-lg font-black backdrop-blur-xs">
                                                            ✕
                                                        </div>
                                                        <div>
                                                            <h2 className="text-lg font-black">Reject Event Partner</h2>
                                                            <p className="text-xs text-red-100">
                                                                Provide feedback so the partner knows what to update
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={closeModal}
                                                        disabled={processing}
                                                        aria-label="Close modal"
                                                        className="flex h-8 w-8 items-center justify-center rounded-full bg-white/20 text-white transition hover:bg-white/35 disabled:opacity-50 cursor-pointer"
                                                    >
                                                        ✕
                                                    </button>
                                                </div>
                                            </div>

                                            <div className="p-6 space-y-4">
                                                {/* Partner Summary */}
                                                <div className="flex items-center gap-3.5 rounded-2xl border border-red-100 bg-red-50/70 p-4">
                                                    <SupplierAvatar
                                                        supplier={selectedSupplier}
                                                        className="h-11 w-11 rounded-2xl"
                                                        textClassName="text-sm"
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-red-600">
                                                            Rejecting Application
                                                        </p>
                                                        <p className="truncate text-sm font-black text-softcharcoal">
                                                            {selectedSupplier.business_name || selectedSupplier.user?.name}
                                                        </p>
                                                        <p className="truncate text-xs text-warmgray">
                                                            {selectedSupplier.user?.email}
                                                        </p>
                                                    </div>
                                                </div>

                                                {/* Quick-select Reason Chips */}
                                                <div>
                                                    <p className="mb-2 text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                                        Quick Reasons
                                                    </p>
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {QUICK_REJECTION_REASONS.map((reason) => (
                                                            <button
                                                                key={reason}
                                                                type="button"
                                                                onClick={() => handleQuickReason(reason)}
                                                                className="rounded-lg border border-warmbeige bg-ivory px-2.5 py-1 text-[11px] font-semibold text-softcharcoal transition hover:border-red-300 hover:bg-red-50 cursor-pointer"
                                                            >
                                                                + {reason}
                                                            </button>
                                                        ))}
                                                    </div>
                                                </div>

                                                {/* Rejection Reason Textarea */}
                                                <div>
                                                    <div className="mb-1.5 flex items-center justify-between">
                                                        <label
                                                            htmlFor="rejection_reason"
                                                            className="block text-xs font-bold uppercase tracking-wider text-softcharcoal"
                                                        >
                                                            Rejection Reason{' '}
                                                            <span className="font-normal normal-case text-warmgray">(optional)</span>
                                                        </label>
                                                        <span className="text-[11px] text-warmgray">
                                                            {rejectionReason.length}/1000
                                                        </span>
                                                    </div>
                                                    <textarea
                                                        id="rejection_reason"
                                                        value={rejectionReason}
                                                        onChange={(e) => setRejectionReason(e.target.value)}
                                                        maxLength={1000}
                                                        rows="4"
                                                        placeholder="Explain why this event partner application is being rejected so they can correct it..."
                                                        className="w-full rounded-2xl border border-warmbeige bg-white px-4 py-3 text-sm text-softcharcoal shadow-2xs outline-none transition focus:border-red-400 focus:ring-2 focus:ring-red-100"
                                                    />
                                                    {errors?.rejection_reason && (
                                                        <p className="mt-1.5 text-xs font-semibold text-red-600">
                                                            {errors.rejection_reason}
                                                        </p>
                                                    )}
                                                    <p className="mt-1.5 text-[11px] text-warmgray">
                                                        💡 This message will be sent to the event partner in their notification.
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="flex gap-3 border-t border-champagne bg-ivory px-6 py-4">
                                                <button
                                                    type="button"
                                                    onClick={closeModal}
                                                    disabled={processing}
                                                    className="flex-1 rounded-xl border border-warmbeige bg-white py-2.5 text-xs font-bold text-softcharcoal transition hover:bg-champagne/40 disabled:opacity-50 cursor-pointer"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="submit"
                                                    disabled={processing}
                                                    className="flex-1 rounded-xl bg-red-600 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
                                                >
                                                    {processing ? 'Rejecting...' : '✕ Reject Event Partner'}
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </DialogPanel>
                            </TransitionChild>
                        </div>
                    </div>
                </Dialog>
            </Transition>
        </DashboardLayout>
    );
}
