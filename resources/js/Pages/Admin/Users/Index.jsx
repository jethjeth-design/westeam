import DashboardLayout from '@/Layouts/DashboardLayout';
import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { Head, Link, router } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';

function resolveUserAvatar(user) {
    const supplierProfile = user?.supplier_profile || user?.supplierProfile;
    const raw =
        supplierProfile?.profile_picture_url ||
        supplierProfile?.profile_picture ||
        user?.avatar_url ||
        user?.avatar;

    if (!raw) {
        return null;
    }

    if (
        raw.startsWith('http://') ||
        raw.startsWith('https://') ||
        raw.startsWith('/')
    ) {
        return raw;
    }

    return `/storage/${raw.replace(/^\/+/, '')}`;
}

function UserAvatar({ user, className = 'h-11 w-11 rounded-2xl', textClassName = 'text-sm' }) {
    const src = resolveUserAvatar(user);
    const [imgError, setImgError] = useState(false);

    useEffect(() => {
        setImgError(false);
    }, [src]);

    const roleBg = {
        admin: 'from-purple-600 to-indigo-700',
        supplier: 'from-champagnegold to-darkgold',
        customer: 'from-emerald-500 to-teal-600',
    }[user?.role] || 'from-champagnegold to-darkgold';

    const initial = user?.name?.trim()?.charAt(0)?.toUpperCase() || 'U';

    return (
        <div
            className={`relative shrink-0 overflow-hidden bg-gradient-to-br ${roleBg} text-white font-black flex items-center justify-center shadow-xs ${className}`}
        >
            {src && !imgError ? (
                <img
                    src={src}
                    alt={user?.name || 'User'}
                    className="h-full w-full object-cover"
                    onError={() => setImgError(true)}
                />
            ) : (
                <span className={textClassName}>{initial}</span>
            )}
        </div>
    );
}

function RoleBadge({ role }) {
    const config = {
        admin: {
            classes: 'bg-purple-50 text-purple-700 ring-purple-600/20',
            label: 'Administrator',
            icon: '🛡️',
        },
        supplier: {
            classes: 'bg-champagne text-darkgold ring-champagnegold/30',
            label: 'Event Partner',
            icon: '🏢',
        },
        customer: {
            classes: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            label: 'Customer',
            icon: '👤',
        },
    }[role] || {
        classes: 'bg-champagne text-softcharcoal ring-warmbeige',
        label: role || 'Member',
        icon: '👤',
    };

    return (
        <span
            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold ring-1 ring-inset ${config.classes}`}
        >
            <span>{config.icon}</span>
            <span>{config.label}</span>
        </span>
    );
}

function SupplierStatusChip({ status }) {
    const map = {
        approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        pending: 'bg-amber-50 text-amber-800 border-amber-200',
        rejected: 'bg-red-50 text-red-700 border-red-200',
    };

    return (
        <span
            className={`inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-bold capitalize ${map[status] || 'bg-ivory text-warmgray border-warmbeige'}`}
        >
            Partner: {status}
        </span>
    );
}

export default function Index({
    users,
    filters = {},
    stats = { total: 0, admin: 0, supplier: 0, customer: 0 },
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [role, setRole] = useState(filters.role || 'all');

    // Modal state: 'view' | 'delete' | null
    const [activeModal, setActiveModal] = useState(null);
    const [selectedUser, setSelectedUser] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const applyFilters = (nextSearch, nextRole) => {
        router.get(
            route('admin.users.index'),
            {
                search: nextSearch,
                role: nextRole === 'all' ? '' : nextRole,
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
        applyFilters(search, role);
    };

    const handleRoleChange = (nextRole) => {
        setRole(nextRole);
        applyFilters(search, nextRole);
    };

    const handleClearSearch = () => {
        setSearch('');
        applyFilters('', role);
    };

    const openModal = (type, user) => {
        setSelectedUser(user);
        setActiveModal(type);
    };

    const closeModal = () => {
        if (deleting) {
            return;
        }
        setActiveModal(null);
    };

    const confirmDelete = () => {
        if (!selectedUser || deleting || selectedUser.role === 'admin') {
            return;
        }

        setDeleting(true);

        router.delete(route('admin.users.destroy', selectedUser.id), {
            preserveScroll: true,
            onSuccess: () => {
                setActiveModal(null);
                setSelectedUser(null);
            },
            onFinish: () => {
                setDeleting(false);
            },
        });
    };

    const userList = users?.data || [];

    const roleTabs = [
        { key: 'all', label: 'All Users', count: stats.total ?? 0 },
        { key: 'customer', label: 'Customers', count: stats.customer ?? 0 },
        { key: 'supplier', label: 'Event Partners', count: stats.supplier ?? 0 },
        { key: 'admin', label: 'Admins', count: stats.admin ?? 0 },
    ];

    const statCards = [
        {
            key: 'all',
            label: 'Total Accounts',
            value: stats.total ?? 0,
            icon: '👥',
            valueClass: 'text-softcharcoal',
            iconBg: 'bg-champagne text-darkgold',
        },
        {
            key: 'customer',
            label: 'Customers',
            value: stats.customer ?? 0,
            icon: '👤',
            valueClass: 'text-emerald-600',
            iconBg: 'bg-emerald-50 text-emerald-600',
        },
        {
            key: 'supplier',
            label: 'Event Partners',
            value: stats.supplier ?? 0,
            icon: '🏢',
            valueClass: 'text-darkgold',
            iconBg: 'bg-champagne text-darkgold',
        },
        {
            key: 'admin',
            label: 'Administrators',
            value: stats.admin ?? 0,
            icon: '🛡️',
            valueClass: 'text-purple-700',
            iconBg: 'bg-purple-50 text-purple-700',
        },
    ];

    const formatDate = (dateStr) => {
        if (!dateStr) return '—';
        return new Date(dateStr).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
        });
    };

    const selectedSupplierProfile =
        selectedUser?.supplier_profile || selectedUser?.supplierProfile;

    return (
        <DashboardLayout>
            <Head title="All Users - Admin" />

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
                                <span className="text-xs text-warmgray">• Account Directory</span>
                            </div>
                            <h1 className="mt-2 text-2xl sm:text-3xl font-black tracking-tight text-softcharcoal">
                                All Users
                            </h1>
                            <p className="mt-1 text-sm text-warmgray">
                                Inspect user accounts, verification status, roles, and manage platform access.
                            </p>
                        </div>
                    </div>

                    {/* =====================================================
                        KPI STAT CARDS
                    ====================================================== */}
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {statCards.map((card) => {
                            const isSelected = role === card.key;
                            return (
                                <button
                                    key={card.key}
                                    type="button"
                                    onClick={() => handleRoleChange(card.key)}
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
                                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-base ${card.iconBg}`}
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
                    <div className="rounded-3xl border border-warmbeige/80 bg-white p-4 sm:p-5 shadow-xs">
                        <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            {/* Role Tabs */}
                            <div className="flex flex-wrap gap-1.5 rounded-2xl bg-ivory p-1.5 border border-champagne">
                                {roleTabs.map((tab) => {
                                    const active = role === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => handleRoleChange(tab.key)}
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
                                        placeholder="Search name, email, or business..."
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
                        USERS TABLE (DESKTOP) & CARDS (MOBILE)
                    ====================================================== */}
                    <div className="overflow-hidden rounded-3xl border border-warmbeige/80 bg-white shadow-xs">
                        {userList.length > 0 ? (
                            <>
                                {/* Desktop Table */}
                                <div className="hidden md:block overflow-x-auto">
                                    <table className="min-w-full divide-y divide-champagne text-left text-sm">
                                        <thead className="bg-ivory">
                                            <tr>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    User
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Role & Profile
                                                </th>
                                                <th className="px-6 py-4 text-[11px] font-extrabold uppercase tracking-wider text-warmgray">
                                                    Verification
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
                                            {userList.map((user) => {
                                                const sp = user.supplier_profile || user.supplierProfile;
                                                return (
                                                    <tr key={user.id} className="transition hover:bg-ivory/70">
                                                        {/* User Identity */}
                                                        <td className="px-6 py-4">
                                                            <div className="flex items-center gap-3.5">
                                                                <UserAvatar
                                                                    user={user}
                                                                    className="h-11 w-11 rounded-2xl"
                                                                    textClassName="text-sm"
                                                                />
                                                                <div className="min-w-0">
                                                                    <p className="truncate font-bold text-sm text-softcharcoal">
                                                                        {user.name}
                                                                    </p>
                                                                    <p className="truncate text-xs text-warmgray">
                                                                        {user.email}
                                                                    </p>
                                                                    {sp?.business_name && (
                                                                        <p className="truncate text-[11px] font-semibold text-darkgold">
                                                                            {sp.business_name}
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </td>

                                                        {/* Role & Status */}
                                                        <td className="px-6 py-4">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <RoleBadge role={user.role} />
                                                                {user.role === 'supplier' && sp?.status && (
                                                                    <SupplierStatusChip status={sp.status} />
                                                                )}
                                                            </div>
                                                        </td>

                                                        {/* Verification & Auth */}
                                                        <td className="px-6 py-4">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                {user.email_verified_at ? (
                                                                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                                        ✓ Verified
                                                                    </span>
                                                                ) : (
                                                                    <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-bold text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                                                        Unverified
                                                                    </span>
                                                                )}
                                                                {user.google_id && (
                                                                    <span className="inline-flex items-center rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700 ring-1 ring-inset ring-blue-600/20">
                                                                        Google
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>

                                                        {/* Joined */}
                                                        <td className="px-6 py-4 text-xs font-medium text-warmgray whitespace-nowrap">
                                                            {formatDate(user.created_at)}
                                                        </td>

                                                        {/* Actions */}
                                                        <td className="px-6 py-4 whitespace-nowrap">
                                                            <div className="flex justify-end gap-2">
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openModal('view', user)}
                                                                    className="rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/50 cursor-pointer"
                                                                >
                                                                    View
                                                                </button>
                                                                {user.role !== 'admin' && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => openModal('delete', user)}
                                                                        className="rounded-xl border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-bold text-red-700 transition hover:bg-red-600 hover:text-white cursor-pointer"
                                                                    >
                                                                        Delete
                                                                    </button>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile Cards */}
                                <div className="divide-y divide-champagne md:hidden">
                                    {userList.map((user) => {
                                        const sp = user.supplier_profile || user.supplierProfile;
                                        return (
                                            <div key={user.id} className="p-4 space-y-3">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        <UserAvatar
                                                            user={user}
                                                            className="h-11 w-11 rounded-2xl"
                                                            textClassName="text-sm"
                                                        />
                                                        <div className="min-w-0">
                                                            <p className="truncate font-bold text-sm text-softcharcoal">
                                                                {user.name}
                                                            </p>
                                                            <p className="truncate text-xs text-warmgray">
                                                                {user.email}
                                                            </p>
                                                            {sp?.business_name && (
                                                                <p className="truncate text-[11px] font-semibold text-darkgold">
                                                                    {sp.business_name}
                                                                </p>
                                                            )}
                                                        </div>
                                                    </div>
                                                    <RoleBadge role={user.role} />
                                                </div>

                                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        {user.email_verified_at ? (
                                                            <span className="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                                                ✓ Verified
                                                            </span>
                                                        ) : (
                                                            <span className="rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-bold text-amber-700">
                                                                Unverified
                                                            </span>
                                                        )}
                                                        {user.google_id && (
                                                            <span className="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-700">
                                                                Google
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="text-[11px] text-warmgray">
                                                        Joined {formatDate(user.created_at)}
                                                    </span>
                                                </div>

                                                <div className="flex gap-2 pt-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => openModal('view', user)}
                                                        className="flex-1 rounded-xl border border-warmbeige bg-white py-2 text-xs font-bold text-softcharcoal hover:bg-champagne/40"
                                                    >
                                                        View Details
                                                    </button>
                                                    {user.role !== 'admin' && (
                                                        <button
                                                            type="button"
                                                            onClick={() => openModal('delete', user)}
                                                            className="flex-1 rounded-xl border border-red-200 bg-red-50 py-2 text-xs font-bold text-red-700 hover:bg-red-600 hover:text-white"
                                                        >
                                                            Delete
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </>
                        ) : (
                            <div className="px-6 py-16 text-center">
                                <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-champagne text-2xl">
                                    👥
                                </div>
                                <h3 className="mt-4 text-base font-extrabold text-softcharcoal">
                                    No users found
                                </h3>
                                <p className="mt-1 text-xs text-warmgray max-w-sm mx-auto">
                                    Try clearing your search query or switching to a different role filter.
                                </p>
                                {(search || role !== 'all') && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSearch('');
                                            setRole('all');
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
                    {users?.links && users.links.length > 3 && (
                        <div className="flex flex-col items-center justify-between gap-3 sm:flex-row">
                            <p className="text-xs text-warmgray">
                                Showing <span className="font-bold text-softcharcoal">{users.from || 0}</span> to{' '}
                                <span className="font-bold text-softcharcoal">{users.to || 0}</span> of{' '}
                                <span className="font-bold text-softcharcoal">{users.total || 0}</span> users
                            </p>

                            <div className="flex flex-wrap gap-1.5">
                                {users.links.map((link, index) => (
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
                VIEW USER DETAILS MODAL
            ====================================================== */}
            <Transition appear show={activeModal === 'view' && Boolean(selectedUser)} as={Fragment}>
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
                                <DialogPanel className="flex max-h-[90vh] w-full max-w-xl flex-col overflow-hidden rounded-3xl border border-warmbeige/70 bg-white shadow-2xl">
                                    {selectedUser && (
                                        <>
                                            {/* Header */}
                                            <div className="relative shrink-0 bg-gradient-to-br from-softcharcoal via-warmgray-800 to-darkgold px-6 py-6 text-white">
                                                <div className="flex items-start justify-between gap-4">
                                                    <div className="flex items-center gap-4 min-w-0">
                                                        <UserAvatar
                                                            user={selectedUser}
                                                            className="h-16 w-16 rounded-2xl border-2 border-white/80 shadow-lg"
                                                            textClassName="text-2xl"
                                                        />
                                                        <div className="min-w-0">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <h2 className="truncate text-lg sm:text-xl font-black">
                                                                    {selectedUser.name}
                                                                </h2>
                                                            </div>
                                                            <p className="truncate text-xs sm:text-sm text-white/80">
                                                                {selectedUser.email}
                                                            </p>
                                                            <div className="mt-2 flex flex-wrap items-center gap-1.5">
                                                                <RoleBadge role={selectedUser.role} />
                                                                {selectedUser.google_id && (
                                                                    <span className="inline-flex items-center rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold text-white">
                                                                        Google Linked
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <button
                                                        type="button"
                                                        onClick={closeModal}
                                                        aria-label="Close modal"
                                                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-white transition hover:bg-white/30 cursor-pointer"
                                                    >
                                                        ✕
                                                    </button>
                                                </div>
                                            </div>

                                            {/* Body */}
                                            <div className="flex-1 overflow-y-auto p-6 space-y-5">
                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <div className="rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Account ID
                                                        </p>
                                                        <p className="mt-1 text-sm font-bold text-softcharcoal">
                                                            #{selectedUser.id}
                                                        </p>
                                                    </div>

                                                    <div className="rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Email Verification
                                                        </p>
                                                        <p className="mt-1 text-sm font-bold text-softcharcoal">
                                                            {selectedUser.email_verified_at
                                                                ? `✓ Verified (${formatDate(selectedUser.email_verified_at)})`
                                                                : '⏳ Not verified'}
                                                        </p>
                                                    </div>

                                                    <div className="rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Sign-In Method
                                                        </p>
                                                        <p className="mt-1 text-sm font-bold text-softcharcoal">
                                                            {selectedUser.google_id ? 'Google OAuth / Email' : 'Email & Password'}
                                                        </p>
                                                    </div>

                                                    <div className="rounded-2xl border border-champagne bg-ivory/70 p-4">
                                                        <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                            Joined Date
                                                        </p>
                                                        <p className="mt-1 text-sm font-bold text-softcharcoal">
                                                            {formatDate(selectedUser.created_at)}
                                                        </p>
                                                    </div>
                                                </div>

                                                {/* Role-specific summary */}
                                                {selectedUser.role === 'supplier' && (
                                                    <div className="rounded-2xl border border-warmbeige bg-ivory p-4">
                                                        <div className="flex items-center justify-between gap-3">
                                                            <div>
                                                                <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                    Event Partner Profile
                                                                </p>
                                                                <p className="mt-1 text-sm font-black text-softcharcoal">
                                                                    {selectedSupplierProfile?.business_name || 'Not set up yet'}
                                                                </p>
                                                            </div>
                                                            {selectedSupplierProfile?.status && (
                                                                <SupplierStatusChip status={selectedSupplierProfile.status} />
                                                            )}
                                                        </div>
                                                        {selectedSupplierProfile?.id && (
                                                            <Link
                                                                href={route('admin.suppliers.index', { view: selectedSupplierProfile.id })}
                                                                className="mt-3 inline-flex items-center gap-1 text-xs font-bold text-darkgold hover:underline"
                                                            >
                                                                Inspect in Event Partners →
                                                            </Link>
                                                        )}
                                                    </div>
                                                )}

                                                {selectedUser.role === 'customer' && (
                                                    <div className="grid grid-cols-2 gap-3">
                                                        <div className="rounded-2xl border border-champagne bg-ivory/80 p-4 text-center">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Total Bookings
                                                            </p>
                                                            <p className="mt-1 text-xl font-black text-softcharcoal">
                                                                {selectedUser.bookings_count ?? 0}
                                                            </p>
                                                        </div>
                                                        <div className="rounded-2xl border border-champagne bg-ivory/80 p-4 text-center">
                                                            <p className="text-[10px] font-bold uppercase tracking-wider text-warmgray">
                                                                Reviews Given
                                                            </p>
                                                            <p className="mt-1 text-xl font-black text-softcharcoal">
                                                                {selectedUser.reviews_given_count ?? 0}
                                                            </p>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>

                                            {/* Footer */}
                                            <div className="flex shrink-0 items-center justify-between gap-3 border-t border-champagne bg-ivory px-6 py-4">
                                                <button
                                                    type="button"
                                                    onClick={closeModal}
                                                    className="rounded-xl border border-warmbeige bg-white px-4 py-2.5 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/40 cursor-pointer"
                                                >
                                                    Close
                                                </button>

                                                {selectedUser.role !== 'admin' && (
                                                    <button
                                                        type="button"
                                                        onClick={() => openModal('delete', selectedUser)}
                                                        className="rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs font-bold text-red-700 transition hover:bg-red-600 hover:text-white cursor-pointer"
                                                    >
                                                        🗑️ Delete Account
                                                    </button>
                                                )}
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
                DELETE USER CONFIRMATION MODAL
            ====================================================== */}
            <Transition appear show={activeModal === 'delete' && Boolean(selectedUser)} as={Fragment}>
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
                                    {selectedUser && (
                                        <>
                                            <div className="bg-gradient-to-br from-red-600 to-rose-600 px-6 py-6 text-center text-white">
                                                <div className="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-white/20 text-2xl shadow-inner backdrop-blur-xs">
                                                    ⚠️
                                                </div>
                                                <h2 className="text-xl font-black">Delete User Account?</h2>
                                                <p className="mt-1 text-xs text-red-100">
                                                    This action permanently removes the user and cannot be undone.
                                                </p>
                                            </div>

                                            <div className="p-6 space-y-4">
                                                <div className="flex items-center gap-3.5 rounded-2xl border border-red-100 bg-red-50/70 p-4">
                                                    <UserAvatar
                                                        user={selectedUser}
                                                        className="h-12 w-12 rounded-2xl"
                                                        textClassName="text-base"
                                                    />
                                                    <div className="min-w-0 flex-1">
                                                        <p className="truncate text-sm font-black text-softcharcoal">
                                                            {selectedUser.name}
                                                        </p>
                                                        <p className="truncate text-xs text-warmgray">
                                                            {selectedUser.email}
                                                        </p>
                                                        <div className="mt-1">
                                                            <RoleBadge role={selectedUser.role} />
                                                        </div>
                                                    </div>
                                                </div>

                                                <p className="text-xs text-warmgray leading-relaxed">
                                                    Deleting this account will revoke platform access immediately and remove associated profile data.
                                                </p>
                                            </div>

                                            <div className="flex gap-3 border-t border-champagne bg-ivory px-6 py-4">
                                                <button
                                                    type="button"
                                                    onClick={closeModal}
                                                    disabled={deleting}
                                                    className="flex-1 rounded-xl border border-warmbeige bg-white py-2.5 text-xs font-bold text-softcharcoal transition hover:bg-champagne/40 disabled:opacity-50 cursor-pointer"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={confirmDelete}
                                                    disabled={deleting}
                                                    className="flex-1 rounded-xl bg-red-600 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
                                                >
                                                    {deleting ? 'Deleting...' : 'Yes, Delete User'}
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
