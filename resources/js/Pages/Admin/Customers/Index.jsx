import CustomerAvatar from '@/Components/CustomerAvatar';
import DashboardLayout from '@/Layouts/DashboardLayout';
import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { Head, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';

function BookingStatusBadge({ status }) {
    const map = {
        pending: 'bg-amber-50 text-amber-700 ring-amber-600/20',
        accepted: 'bg-blue-50 text-blue-700 ring-blue-600/20',
        confirmed: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        completed: 'bg-champagne text-darkgold ring-champagnegold/30',
        rejected: 'bg-red-50 text-red-700 ring-red-600/20',
        cancelled: 'bg-ivory text-warmgray ring-warmbeige',
    };

    return (
        <span
            className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold capitalize ring-1 ring-inset ${map[status] || 'bg-ivory text-warmgray ring-warmbeige'}`}
        >
            {status}
        </span>
    );
}

export default function Index({
    customers,
    filters = {},
    stats = { total: 0, with_bookings: 0, verified: 0, total_bookings: 0 },
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [bookingFilter, setBookingFilter] = useState(filters.booking_filter || 'all');
    const [selectedCustomer, setSelectedCustomer] = useState(null);

    const applyFilters = (nextSearch, nextBookingFilter) => {
        router.get(
            route('admin.customers.index'),
            {
                search: nextSearch,
                booking_filter: nextBookingFilter,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            }
        );
    };

    const handleSearch = (e) => {
        e.preventDefault();
        applyFilters(search, bookingFilter);
    };

    const handleFilterChange = (nextFilter) => {
        setBookingFilter(nextFilter);
        applyFilters(search, nextFilter);
    };

    const handleClearSearch = () => {
        setSearch('');
        applyFilters('', bookingFilter);
    };

    const formatCurrency = (amount) =>
        Number(amount || 0).toLocaleString('en-PH', {
            style: 'currency',
            currency: 'PHP',
            maximumFractionDigits: 0,
        });

    const formatDate = (dateStr) => {
        if (!dateStr) return '—';
        return new Date(dateStr).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });
    };

    const customerList = customers?.data || [];

    const filterTabs = [
        { key: 'all', label: 'All Customers' },
        { key: 'with_bookings', label: 'With Bookings' },
        { key: 'no_bookings', label: 'No Bookings Yet' },
        { key: 'verified', label: 'Verified Only' },
    ];

    const statCards = [
        {
            key: 'all',
            label: 'Total Customers',
            value: stats.total ?? 0,
            icon: '👥',
            valueClass: 'text-softcharcoal',
            iconBg: 'bg-champagne text-darkgold',
        },
        {
            key: 'with_bookings',
            label: 'Active Bookers',
            value: stats.with_bookings ?? 0,
            icon: '🎉',
            valueClass: 'text-darkgold',
            iconBg: 'bg-champagne text-darkgold',
        },
        {
            key: 'verified',
            label: 'Verified Accounts',
            value: stats.verified ?? 0,
            icon: '✓',
            valueClass: 'text-emerald-600',
            iconBg: 'bg-emerald-50 text-emerald-600',
        },
        {
            key: null,
            label: 'Total Bookings',
            value: stats.total_bookings ?? 0,
            icon: '📅',
            valueClass: 'text-blue-600',
            iconBg: 'bg-blue-50 text-blue-600',
        },
    ];

    return (
        <DashboardLayout>
            <Head title="Customers - Admin" />

            <div className="min-h-screen bg-ivory/60 p-4 sm:p-6 lg:p-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    {/* =====================================================
                        HEADER
                    ====================================================== */}
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="inline-flex items-center rounded-md bg-champagne px-2.5 py-1 text-xs font-bold text-darkgold ring-1 ring-inset ring-warmbeige">
                                🛡️ Admin Portal
                            </span>
                            <span className="text-xs text-warmgray">• Customer Directory</span>
                        </div>
                        <h1 className="mt-2 text-2xl sm:text-3xl font-black tracking-tight text-softcharcoal">
                            Customers
                        </h1>
                        <p className="mt-1 text-sm text-warmgray">
                            Monitor registered customer accounts, verification status, booking activity, and total spend.
                        </p>
                    </div>

                    {/* =====================================================
                        KPI STAT CARDS
                    ====================================================== */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {statCards.map((card) => {
                            const isClickable = Boolean(card.key);
                            const isSelected = card.key && bookingFilter === card.key;
                            const Tag = isClickable ? 'button' : 'div';
                            return (
                                <Tag
                                    key={card.label}
                                    type={isClickable ? 'button' : undefined}
                                    onClick={isClickable ? () => handleFilterChange(card.key) : undefined}
                                    className={`text-left rounded-3xl border bg-white p-5 shadow-xs transition ${
                                        isClickable ? 'hover:shadow-md cursor-pointer' : ''
                                    } ${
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
                                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-base ${card.iconBg}`}
                                        >
                                            {card.icon}
                                        </span>
                                    </div>
                                    <p className={`mt-2.5 text-2xl sm:text-3xl font-black ${card.valueClass}`}>
                                        {card.value}
                                    </p>
                                </Tag>
                            );
                        })}
                    </div>

                    {/* =====================================================
                        FILTER TABS + SEARCH BAR
                    ====================================================== */}
                    <div className="rounded-3xl border border-warmbeige/80 bg-white p-4 sm:p-5 shadow-xs">
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            {/* Tabs */}
                            <div className="flex flex-wrap gap-1.5 rounded-2xl bg-ivory p-1.5 border border-champagne">
                                {filterTabs.map((tab) => {
                                    const active = bookingFilter === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => handleFilterChange(tab.key)}
                                            className={`rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer ${
                                                active
                                                    ? 'bg-champagnegold text-white shadow-xs'
                                                    : 'text-softcharcoal hover:bg-champagne/60'
                                            }`}
                                        >
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>

                            {/* Search Form */}
                            <form
                                onSubmit={handleSearch}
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
                                        placeholder="Search customer name or email..."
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
                        CUSTOMERS TABLE (DESKTOP) & CARDS (MOBILE)
                    ====================================================== */}
                    <div className="overflow-hidden rounded-3xl border border-warmbeige/80 bg-white shadow-xs">
                        {customerList.length > 0 ? (
                            <>
                                {/* Desktop Table */}
                                <div className="hidden md:block overflow-x-auto">
                                    <table className="min-w-full divide-y divide-champagne text-left text-sm">
                                        <thead className="bg-ivory">
                                            <tr>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Customer
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Verification
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Bookings
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Total Spend
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Joined
                                                </th>
                                                <th className="px-6 py-4 text-right text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Actions
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-champagne/80">
                                            {customerList.map((customer) => (
                                                <tr key={customer.id} className="transition hover:bg-ivory/70">
                                                    <td className="px-6 py-4">
                                                        <div className="flex items-center gap-3.5">
                                                            <CustomerAvatar
                                                                user={customer}
                                                                className="h-11 w-11 rounded-2xl shadow-xs"
                                                                textClassName="text-sm font-black"
                                                            />
                                                            <div className="min-w-0">
                                                                <p className="truncate font-bold text-sm text-softcharcoal">
                                                                    {customer.name}
                                                                </p>
                                                                <p className="truncate text-xs text-warmgray">
                                                                    {customer.email}
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </td>

                                                    <td className="px-6 py-4">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            {customer.email_verified_at ? (
                                                                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                                    ✓ Verified
                                                                </span>
                                                            ) : (
                                                                <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-bold text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                                                    Unverified
                                                                </span>
                                                            )}
                                                            {customer.google_id && (
                                                                <span className="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700 ring-1 ring-inset ring-blue-600/20">
                                                                    Google
                                                                </span>
                                                            )}
                                                        </div>
                                                    </td>

                                                    <td className="px-6 py-4 whitespace-nowrap">
                                                        <span className="inline-flex items-center rounded-full bg-champagne px-3 py-1 text-xs font-bold text-darkgold ring-1 ring-inset ring-champagnegold/20">
                                                            {customer.bookings_count ?? 0}{' '}
                                                            {customer.bookings_count === 1 ? 'booking' : 'bookings'}
                                                        </span>
                                                    </td>

                                                    <td className="px-6 py-4 text-xs font-extrabold text-softcharcoal whitespace-nowrap">
                                                        {formatCurrency(customer.total_spent)}
                                                    </td>

                                                    <td className="px-6 py-4 text-xs font-medium text-warmgray whitespace-nowrap">
                                                        {formatDate(customer.created_at)}
                                                    </td>

                                                    <td className="px-6 py-4 text-right whitespace-nowrap">
                                                        <button
                                                            type="button"
                                                            onClick={() => setSelectedCustomer(customer)}
                                                            className="rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/50 cursor-pointer"
                                                        >
                                                            View
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile Cards */}
                                <div className="divide-y divide-champagne md:hidden">
                                    {customerList.map((customer) => (
                                        <div key={customer.id} className="p-4 space-y-3">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="flex items-center gap-3 min-w-0">
                                                    <CustomerAvatar
                                                        user={customer}
                                                        className="h-11 w-11 rounded-2xl shadow-xs"
                                                        textClassName="text-sm font-black"
                                                    />
                                                    <div className="min-w-0">
                                                        <p className="truncate font-bold text-sm text-softcharcoal">
                                                            {customer.name}
                                                        </p>
                                                        <p className="truncate text-xs text-warmgray">
                                                            {customer.email}
                                                        </p>
                                                    </div>
                                                </div>
                                                <span className="inline-flex shrink-0 items-center rounded-full bg-champagne px-2.5 py-0.5 text-[11px] font-bold text-darkgold">
                                                    {customer.bookings_count ?? 0} bookings
                                                </span>
                                            </div>

                                            <div className="grid grid-cols-2 gap-2 rounded-2xl bg-ivory p-3 text-xs">
                                                <div>
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">Total Spend</p>
                                                    <p className="mt-0.5 font-extrabold text-softcharcoal">
                                                        {formatCurrency(customer.total_spent)}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">Joined</p>
                                                    <p className="mt-0.5 font-semibold text-softcharcoal">
                                                        {formatDate(customer.created_at)}
                                                    </p>
                                                </div>
                                            </div>

                                            <button
                                                type="button"
                                                onClick={() => setSelectedCustomer(customer)}
                                                className="w-full rounded-xl border border-warmbeige bg-white py-2 text-xs font-bold text-softcharcoal hover:bg-champagne/40"
                                            >
                                                View Customer Profile
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="px-6 py-16 text-center">
                                <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-champagne text-2xl">
                                    👤
                                </div>
                                <h3 className="mt-4 text-base font-extrabold text-softcharcoal">
                                    No customers found
                                </h3>
                                <p className="mt-1 text-xs text-warmgray max-w-sm mx-auto">
                                    Try clearing your search query or switching to a different filter.
                                </p>
                                {(search || bookingFilter !== 'all') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearch('');
                                            setBookingFilter('all');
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
                    {customers?.links && customers.links.length > 3 && (
                        <div className="flex flex-col items-center justify-between gap-3 sm:flex-row">
                            <p className="text-xs text-warmgray">
                                Showing <span className="font-bold text-softcharcoal">{customers.from || 0}</span> to{' '}
                                <span className="font-bold text-softcharcoal">{customers.to || 0}</span> of{' '}
                                <span className="font-bold text-softcharcoal">{customers.total || 0}</span> customers
                            </p>

                            <div className="flex flex-wrap gap-1.5">
                                {customers.links.map((link, i) => (
                                    <button
                                        key={i}
                                        type="button"
                                        disabled={!link.url}
                                        onClick={() =>
                                            link.url &&
                                            router.get(link.url, {}, { preserveState: true, preserveScroll: true })
                                        }
                                        className={`rounded-xl px-3.5 py-2 text-xs font-bold transition ${
                                            link.active
                                                ? 'bg-champagnegold text-white shadow-xs'
                                                : 'border border-warmbeige bg-white text-softcharcoal hover:bg-ivory'
                                        } ${!link.url ? 'cursor-not-allowed opacity-45' : 'cursor-pointer'}`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* =====================================================
                VIEW CUSTOMER DETAILS MODAL
            ====================================================== */}
            <Transition appear show={Boolean(selectedCustomer)} as={Fragment}>
                <Dialog as="div" className="relative z-50" onClose={() => setSelectedCustomer(null)}>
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
                                    {selectedCustomer && (
                                        <>
                                            {/* Header */}
                                            <div className="relative shrink-0 bg-gradient-to-br from-softcharcoal via-warmgray-800 to-darkgold px-6 py-6 text-white">
                                                <div className="flex items-start justify-between gap-4">
                                                    <div className="flex items-center gap-4 min-w-0">
                                                        <CustomerAvatar
                                                            user={selectedCustomer}
                                                            className="h-16 w-16 rounded-2xl border-2 border-white/80 shadow-lg"
                                                            textClassName="text-2xl font-black"
                                                        />
                                                        <div className="min-w-0">
                                                            <h2 className="truncate text-lg sm:text-xl font-black">
                                                                {selectedCustomer.name}
                                                            </h2>
                                                            <p className="truncate text-xs sm:text-sm text-white/80">
                                                                {selectedCustomer.email}
                                                            </p>
                                                            <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                                                <span className="inline-flex items-center rounded-full bg-emerald-500/20 px-2.5 py-0.5 text-[11px] font-bold text-emerald-100 ring-1 ring-inset ring-emerald-300/30">
                                                                    Customer Account
                                                                </span>
                                                                {selectedCustomer.email_verified_at && (
                                                                    <span className="inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold text-white">
                                                                        ✓ Verified
                                                                    </span>
                                                                )}
                                                                {selectedCustomer.google_id && (
                                                                    <span className="inline-flex items-center rounded-full bg-blue-400/20 px-2.5 py-0.5 text-[11px] font-bold text-blue-100">
                                                                        Google Linked
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <button
                                                        type="button"
                                                        onClick={() => setSelectedCustomer(null)}
                                                        aria-label="Close modal"
                                                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/30 cursor-pointer"
                                                    >
                                                        ✕
                                                    </button>
                                                </div>
                                            </div>

                                            {/* Body */}
                                            <div className="flex-1 overflow-y-auto p-6 space-y-5">
                                                {/* Metrics Strip */}
                                                <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Bookings
                                                        </p>
                                                        <p className="mt-1 text-base font-black text-softcharcoal">
                                                            {selectedCustomer.bookings_count ?? 0}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Total Spend
                                                        </p>
                                                        <p className="mt-1 text-base font-black text-darkgold">
                                                            {formatCurrency(selectedCustomer.total_spent)}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Reviews
                                                        </p>
                                                        <p className="mt-1 text-base font-black text-softcharcoal">
                                                            {selectedCustomer.reviews_given_count ?? 0}
                                                        </p>
                                                    </div>
                                                    <div className="rounded-2xl border border-champagne bg-ivory/80 p-3 text-center">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Member Since
                                                        </p>
                                                        <p className="mt-1 text-xs font-bold text-softcharcoal">
                                                            {formatDate(selectedCustomer.created_at)}
                                                        </p>
                                                    </div>
                                                </div>

                                                {/* Recent Bookings */}
                                                <div>
                                                    <div className="mb-2.5 flex items-center justify-between">
                                                        <h3 className="text-xs font-extrabold uppercase tracking-wider text-warmgray">
                                                            Recent Bookings ({selectedCustomer.bookings?.length || 0})
                                                        </h3>
                                                    </div>

                                                    {selectedCustomer.bookings?.length > 0 ? (
                                                        <div className="space-y-2.5">
                                                            {selectedCustomer.bookings.map((booking) => (
                                                                <div
                                                                    key={booking.id}
                                                                    className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between rounded-2xl border border-champagne bg-ivory/70 p-3.5"
                                                                >
                                                                    <div className="min-w-0">
                                                                        <p className="truncate text-sm font-bold text-softcharcoal">
                                                                            {booking.event_name || 'Event Booking'}
                                                                        </p>
                                                                        <p className="mt-0.5 text-[11px] text-warmgray">
                                                                            {booking.booking_reference || `#BK-${booking.id}`} •{' '}
                                                                            {booking.event_date ? formatDate(booking.event_date) : 'Date TBD'}
                                                                        </p>
                                                                    </div>

                                                                    <div className="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                                                        <span className="text-xs font-black text-softcharcoal">
                                                                            {formatCurrency(booking.total_amount)}
                                                                        </span>
                                                                        <BookingStatusBadge status={booking.overall_status} />
                                                                    </div>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    ) : (
                                                        <div className="rounded-2xl border border-dashed border-warmbeige bg-ivory/50 p-6 text-center">
                                                            <p className="text-xs text-warmgray">
                                                                This customer has not placed any bookings yet.
                                                            </p>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Footer */}
                                            <div className="flex shrink-0 items-center justify-end border-t border-champagne bg-ivory px-6 py-4">
                                                <button
                                                    type="button"
                                                    onClick={() => setSelectedCustomer(null)}
                                                    className="rounded-xl border border-warmbeige bg-white px-5 py-2.5 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/40 cursor-pointer"
                                                >
                                                    Close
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
        </DashboardLayout>
    );
}
