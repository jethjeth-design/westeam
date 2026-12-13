import DashboardLayout from '@/Layouts/DashboardLayout';
import {
    Dialog,
    DialogPanel,
    Transition,
    TransitionChild,
} from '@headlessui/react';
import { Head, Link, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';

const ROLE_CONFIG = {
    admin: {
        label: 'Admin',
        icon: '🛡️',
        classes: 'bg-purple-50 text-purple-700 ring-purple-600/20',
    },
    supplier: {
        label: 'Event Partner',
        icon: '🏢',
        classes: 'bg-champagne text-darkgold ring-champagnegold/30',
    },
    customer: {
        label: 'Customer',
        icon: '👤',
        classes: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    },
    guest: {
        label: 'Guest / Unknown',
        icon: '🌐',
        classes: 'bg-gray-100 text-gray-700 ring-gray-500/20',
    },
};

const ACTIVITY_BADGE_CONFIG = {
    login: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    logout: 'bg-slate-100 text-slate-700 ring-slate-600/20',
    failed_login: 'bg-red-50 text-red-700 ring-red-600/20',
    account_registered: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
    booking_created: 'bg-blue-50 text-blue-700 ring-blue-600/20',
    booking_cancelled: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    booking_updated: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    package_created: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    package_updated: 'bg-purple-50 text-purple-700 ring-purple-600/20',
    package_deleted: 'bg-rose-50 text-rose-700 ring-rose-600/20',
    profile_updated: 'bg-champagne text-darkgold ring-champagnegold/30',
    password_updated: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    password_reset: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    payment_submitted: 'bg-teal-50 text-teal-700 ring-teal-600/20',
    payment_verified: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    payment_rejected: 'bg-red-50 text-red-700 ring-red-600/20',
    supplier_approved: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    supplier_rejected: 'bg-red-50 text-red-700 ring-red-600/20',
};

function formatDateTime(value) {
    if (!value) {
        return { date: '—', time: '' };
    }

    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return { date: String(value), time: '' };
    }

    return {
        date: parsed.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        }),
        time: parsed.toLocaleTimeString('en-US', {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
        }),
    };
}

export default function Index({
    logs,
    suspiciousAlerts = [],
    activityTypes = {},
    filters = {},
    stats = { total: 0, today: 0, failedLoginsToday: 0, suspicious: 0 },
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [role, setRole] = useState(filters.role || 'all');
    const [activityType, setActivityType] = useState(filters.activity_type || 'all');
    const [suspicious, setSuspicious] = useState(filters.suspicious || 'all');
    const [fromDate, setFromDate] = useState(filters.from_date || '');
    const [toDate, setToDate] = useState(filters.to_date || '');
    const [selectedLog, setSelectedLog] = useState(null);

    const applyFilters = (next = {}) => {
        const params = {
            search: next.search !== undefined ? next.search : search,
            role: next.role !== undefined ? next.role : role,
            activity_type: next.activity_type !== undefined ? next.activity_type : activityType,
            suspicious: next.suspicious !== undefined ? next.suspicious : suspicious,
            from_date: next.from_date !== undefined ? next.from_date : fromDate,
            to_date: next.to_date !== undefined ? next.to_date : toDate,
        };

        router.get(route('admin.activity-logs.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const handleClearFilters = () => {
        setSearch('');
        setRole('all');
        setActivityType('all');
        setSuspicious('all');
        setFromDate('');
        setToDate('');

        applyFilters({
            search: '',
            role: 'all',
            activity_type: 'all',
            suspicious: 'all',
            from_date: '',
            to_date: '',
        });
    };

    const logRows = logs?.data || [];

    const statCards = [
        {
            label: 'Total Activity Logs',
            value: stats.total ?? 0,
            icon: '📋',
            iconBg: 'bg-champagne text-darkgold',
            valueClass: 'text-softcharcoal',
        },
        {
            label: 'Activities Today',
            value: stats.today ?? 0,
            icon: '📆',
            iconBg: 'bg-blue-50 text-blue-600',
            valueClass: 'text-blue-700',
        },
        {
            label: 'Failed Logins Today',
            value: stats.failedLoginsToday ?? 0,
            icon: '🔐',
            iconBg: 'bg-amber-50 text-amber-600',
            valueClass: 'text-amber-700',
        },
        {
            label: 'Suspicious Alerts',
            value: stats.suspicious ?? 0,
            icon: '🚨',
            iconBg: stats.suspicious > 0 ? 'bg-red-100 text-red-600' : 'bg-emerald-50 text-emerald-600',
            valueClass: stats.suspicious > 0 ? 'text-red-600' : 'text-emerald-700',
        },
    ];

    return (
        <DashboardLayout>
            <Head title="Activity Logs & Monitoring - Admin" />

            <div className="min-h-screen bg-ivory/60 p-4 sm:p-6 lg:p-10">
                <div className="mx-auto max-w-7xl space-y-6">
                    {/* Header */}
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div>
                            <div className="flex items-center gap-2">
                                <span className="inline-flex items-center rounded-md bg-champagne px-2.5 py-1 text-xs font-bold text-darkgold ring-1 ring-inset ring-indigo-700/10">
                                    🛡️ Admin Portal
                                </span>
                                <span className="text-xs text-warmgray">• Security &amp; Audit Trail</span>
                            </div>
                            <h1 className="mt-2 text-2xl sm:text-3xl font-black tracking-tight text-softcharcoal">
                                Activity Logs &amp; Monitoring
                            </h1>
                            <p className="mt-1 text-sm text-warmgray">
                                Read-only audit log of authentication, bookings, packages, profile updates, payments, and partner approvals.
                            </p>
                        </div>

                        <div className="flex items-center gap-2">
                            <span className="inline-flex items-center gap-1.5 rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-warmgray shadow-2xs">
                                <span>🔒</span>
                                <span>Immutable Audit Records</span>
                            </span>
                        </div>
                    </div>

                    {/* Stat Cards */}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {statCards.map((card) => (
                            <div
                                key={card.label}
                                className="rounded-2xl border border-warmbeige/80 bg-white p-5 shadow-xs"
                            >
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-bold uppercase tracking-wider text-warmgray">
                                        {card.label}
                                    </span>
                                    <div className={`flex h-10 w-10 items-center justify-center rounded-xl text-lg ${card.iconBg}`}>
                                        {card.icon}
                                    </div>
                                </div>
                                <p className={`mt-3 text-2xl font-black ${card.valueClass}`}>
                                    {card.value}
                                </p>
                            </div>
                        ))}
                    </div>

                    {/* Suspicious Activity Monitoring Alert */}
                    {suspiciousAlerts.length > 0 && (
                        <div className="rounded-2xl border border-red-200 bg-red-50/80 p-4 sm:p-5 shadow-xs">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex items-start gap-3">
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-100 text-lg">
                                        🚨
                                    </div>
                                    <div>
                                        <h2 className="text-sm font-extrabold text-red-900">
                                            Suspicious Activity Detected ({stats.suspicious} flagged{' '}
                                            {stats.suspicious === 1 ? 'event' : 'events'})
                                        </h2>
                                        <p className="mt-0.5 text-xs text-red-800">
                                            Latest alert: {suspiciousAlerts[0].description} (IP:{' '}
                                            <span className="font-mono font-semibold">
                                                {suspiciousAlerts[0].ip_address || 'N/A'}
                                            </span>
                                            )
                                        </p>
                                    </div>
                                </div>

                                <button
                                    type="button"
                                    onClick={() => {
                                        const next = suspicious === 'only' ? 'all' : 'only';
                                        setSuspicious(next);
                                        applyFilters({ suspicious: next });
                                    }}
                                    className={`shrink-0 rounded-xl px-4 py-2 text-xs font-bold shadow-xs transition active:scale-95 ${
                                        suspicious === 'only'
                                            ? 'bg-white text-red-700 border border-red-300 hover:bg-red-100'
                                            : 'bg-red-600 text-white hover:bg-red-700'
                                    }`}
                                >
                                    {suspicious === 'only' ? 'Show All Logs' : 'View Suspicious Only'}
                                </button>
                            </div>
                        </div>
                    )}

                    {/* Search & Filters */}
                    <div className="rounded-2xl border border-warmbeige/80 bg-white p-4 sm:p-5 shadow-xs">
                        <form onSubmit={handleSearchSubmit} className="grid grid-cols-1 gap-3 md:grid-cols-12">
                            {/* Search */}
                            <div className="md:col-span-4">
                                <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                    Search
                                </label>
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="User name, ID, description, IP..."
                                    className="w-full rounded-xl border border-warmbeige bg-ivory/40 px-3.5 py-2 text-xs text-softcharcoal focus:border-champagnegold focus:bg-white focus:outline-none focus:ring-2 focus:ring-champagne"
                                />
                            </div>

                            {/* Role */}
                            <div className="md:col-span-2">
                                <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                    User Role
                                </label>
                                <select
                                    value={role}
                                    onChange={(e) => {
                                        setRole(e.target.value);
                                        applyFilters({ role: e.target.value });
                                    }}
                                    className="w-full rounded-xl border border-warmbeige bg-ivory/40 px-3 py-2 text-xs text-softcharcoal focus:border-champagnegold focus:bg-white focus:outline-none focus:ring-2 focus:ring-champagne"
                                >
                                    <option value="all">All Roles</option>
                                    <option value="admin">Admin</option>
                                    <option value="supplier">Event Partner</option>
                                    <option value="customer">Customer</option>
                                    <option value="guest">Guest / Unknown</option>
                                </select>
                            </div>

                            {/* Activity Type */}
                            <div className="md:col-span-2">
                                <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                    Activity Type
                                </label>
                                <select
                                    value={activityType}
                                    onChange={(e) => {
                                        setActivityType(e.target.value);
                                        applyFilters({ activity_type: e.target.value });
                                    }}
                                    className="w-full rounded-xl border border-warmbeige bg-ivory/40 px-3 py-2 text-xs text-softcharcoal focus:border-champagnegold focus:bg-white focus:outline-none focus:ring-2 focus:ring-champagne"
                                >
                                    <option value="all">All Activities</option>
                                    {Object.entries(activityTypes).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {/* Date From */}
                            <div className="md:col-span-2">
                                <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                    From Date
                                </label>
                                <input
                                    type="date"
                                    value={fromDate}
                                    onChange={(e) => {
                                        setFromDate(e.target.value);
                                        applyFilters({ from_date: e.target.value });
                                    }}
                                    className="w-full rounded-xl border border-warmbeige bg-ivory/40 px-3 py-2 text-xs text-softcharcoal focus:border-champagnegold focus:bg-white focus:outline-none focus:ring-2 focus:ring-champagne"
                                />
                            </div>

                            {/* Date To */}
                            <div className="md:col-span-2">
                                <label className="mb-1 block text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                    To Date
                                </label>
                                <input
                                    type="date"
                                    value={toDate}
                                    onChange={(e) => {
                                        setToDate(e.target.value);
                                        applyFilters({ to_date: e.target.value });
                                    }}
                                    className="w-full rounded-xl border border-warmbeige bg-ivory/40 px-3 py-2 text-xs text-softcharcoal focus:border-champagnegold focus:bg-white focus:outline-none focus:ring-2 focus:ring-champagne"
                                />
                            </div>

                            {/* Action Row */}
                            <div className="md:col-span-12 flex flex-wrap items-center justify-between gap-3 pt-1">
                                <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-softcharcoal">
                                    <input
                                        type="checkbox"
                                        checked={suspicious === 'only'}
                                        onChange={(e) => {
                                            const next = e.target.checked ? 'only' : 'all';
                                            setSuspicious(next);
                                            applyFilters({ suspicious: next });
                                        }}
                                        className="rounded border-warmbeige text-red-600 focus:ring-red-500"
                                    />
                                    <span>Highlight suspicious activities only</span>
                                </label>

                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={handleClearFilters}
                                        className="rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-warmgray transition hover:bg-champagne/40 hover:text-softcharcoal"
                                    >
                                        Clear Filters
                                    </button>
                                    <button
                                        type="submit"
                                        className="rounded-xl bg-champagnegold px-4 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-darkgold active:scale-95"
                                    >
                                        Apply Search
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>

                    {/* Logs Table */}
                    <div className="overflow-hidden rounded-2xl border border-warmbeige/80 bg-white shadow-xs">
                        {logRows.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[820px] text-left text-sm">
                                    <thead className="border-b border-champagne bg-ivory">
                                        <tr>
                                            {['Date & Time', 'User', 'Role', 'Activity Type', 'Description', 'IP Address', 'Flag'].map((heading) => (
                                                <th
                                                    key={heading}
                                                    className="px-4 py-3 text-[11px] font-bold uppercase tracking-wider text-warmgray"
                                                >
                                                    {heading}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-champagne">
                                        {logRows.map((log) => {
                                            const dt = formatDateTime(log.created_at);
                                            const roleCfg = ROLE_CONFIG[log.user_role] || ROLE_CONFIG.guest;
                                            const typeBadge =
                                                ACTIVITY_BADGE_CONFIG[log.activity_type] ||
                                                'bg-champagne text-softcharcoal ring-warmbeige';
                                            const typeLabel =
                                                activityTypes[log.activity_type] || log.activity_type;

                                            return (
                                                <tr
                                                    key={log.id}
                                                    onClick={() => setSelectedLog(log)}
                                                    className={`cursor-pointer transition ${
                                                        log.is_suspicious
                                                            ? 'bg-red-50/70 hover:bg-red-100/70'
                                                            : 'hover:bg-ivory/60'
                                                    }`}
                                                >
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <p className="text-xs font-bold text-softcharcoal">{dt.date}</p>
                                                        <p className="text-[11px] text-warmgray">{dt.time}</p>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <p className="text-xs font-bold text-softcharcoal">
                                                            {log.user_name || 'Guest'}
                                                        </p>
                                                        {log.metadata?.attempted_email && (
                                                            <p className="text-[11px] font-medium text-warmgray">
                                                                {log.metadata.attempted_email}
                                                            </p>
                                                        )}
                                                        <p className="text-[11px] text-warmgray">
                                                            {log.user_id ? `ID #${log.user_id}` : 'Unauthenticated'}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <span
                                                            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 ring-inset ${roleCfg.classes}`}
                                                        >
                                                            <span>{roleCfg.icon}</span>
                                                            <span>{roleCfg.label}</span>
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <span
                                                            className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold ring-1 ring-inset ${typeBadge}`}
                                                        >
                                                            {typeLabel}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 max-w-xs">
                                                        <p className="line-clamp-2 text-xs text-softcharcoal">
                                                            {log.description}
                                                        </p>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        <span className="font-mono text-xs text-warmgray">
                                                            {log.ip_address || '—'}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 whitespace-nowrap">
                                                        {log.is_suspicious ? (
                                                            <span className="inline-flex items-center gap-1 rounded-full bg-red-600 px-2.5 py-0.5 text-[10px] font-extrabold text-white shadow-2xs">
                                                                <span>🚨</span>
                                                                <span>Suspicious</span>
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                                Normal
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <div className="p-12 text-center">
                                <p className="text-3xl">🛡️</p>
                                <p className="mt-2 text-sm font-bold text-softcharcoal">
                                    No activity logs match your filters
                                </p>
                                <p className="mt-1 text-xs text-warmgray">
                                    Try clearing filters or selecting a wider date range.
                                </p>
                            </div>
                        )}

                        {/* Pagination */}
                        {logs?.links && logs.links.length > 3 && (
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-champagne bg-ivory/40 px-4 py-3">
                                <p className="text-xs text-warmgray">
                                    Showing <strong className="text-softcharcoal">{logs.from ?? 0}</strong> to{' '}
                                    <strong className="text-softcharcoal">{logs.to ?? 0}</strong> of{' '}
                                    <strong className="text-softcharcoal">{logs.total ?? 0}</strong> records
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {logs.links.map((link, idx) =>
                                        link.url ? (
                                            <Link
                                                key={idx}
                                                href={link.url}
                                                preserveScroll
                                                preserveState
                                                className={`rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                                                    link.active
                                                        ? 'bg-champagnegold text-white shadow-xs'
                                                        : 'border border-warmbeige bg-white text-softcharcoal hover:bg-champagne/40'
                                                }`}
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        ) : (
                                            <span
                                                key={idx}
                                                className="rounded-lg border border-warmbeige/50 bg-white/60 px-3 py-1.5 text-xs font-semibold text-warmgray/60"
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        )
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Read-only Activity Log Details Modal */}
            <Transition show={Boolean(selectedLog)} as={Fragment}>
                <Dialog as="div" className="relative z-50" onClose={() => setSelectedLog(null)}>
                    <TransitionChild
                        as={Fragment}
                        enter="ease-out duration-200"
                        enterFrom="opacity-0"
                        enterTo="opacity-100"
                        leave="ease-in duration-150"
                        leaveFrom="opacity-100"
                        leaveTo="opacity-0"
                    >
                        <div className="fixed inset-0 bg-softcharcoal/50 backdrop-blur-xs" />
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
                                <DialogPanel className="w-full max-w-lg rounded-3xl border border-warmbeige bg-white p-6 shadow-2xl">
                                    {selectedLog && (
                                        <div className="space-y-4">
                                            <div className="flex items-start justify-between gap-3 border-b border-champagne pb-4">
                                                <div>
                                                    <span className="text-[11px] font-bold uppercase tracking-wider text-warmgray">
                                                        Activity Log #{selectedLog.id}
                                                    </span>
                                                    <h3 className="mt-1 text-lg font-black text-softcharcoal">
                                                        {activityTypes[selectedLog.activity_type] || selectedLog.activity_type}
                                                    </h3>
                                                </div>
                                                {selectedLog.is_suspicious && (
                                                    <span className="inline-flex items-center gap-1 rounded-full bg-red-600 px-3 py-1 text-xs font-bold text-white">
                                                        🚨 Suspicious
                                                    </span>
                                                )}
                                            </div>

                                            <div className="grid grid-cols-2 gap-3 text-xs">
                                                <div className="rounded-xl bg-ivory p-3">
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">User</p>
                                                    <p className="mt-0.5 font-bold text-softcharcoal">
                                                        {selectedLog.user_name || 'Guest'}
                                                    </p>
                                                    <p className="text-[11px] text-warmgray">
                                                        {selectedLog.user_id ? `User ID: #${selectedLog.user_id}` : 'No user ID'}
                                                    </p>
                                                </div>
                                                <div className="rounded-xl bg-ivory p-3">
                                                    <p className="text-[10px] font-bold uppercase text-warmgray">Role</p>
                                                    <p className="mt-0.5 font-bold text-softcharcoal">
                                                        {(ROLE_CONFIG[selectedLog.user_role] || ROLE_CONFIG.guest).label}
                                                    </p>
                                                    <p className="text-[11px] text-warmgray">
                                                        IP: <span className="font-mono">{selectedLog.ip_address || '—'}</span>
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="rounded-xl border border-warmbeige/70 bg-white p-3.5 text-xs">
                                                <p className="text-[10px] font-bold uppercase text-warmgray">
                                                    Activity Description
                                                </p>
                                                <p className="mt-1 leading-relaxed text-softcharcoal">
                                                    {selectedLog.description}
                                                </p>
                                            </div>

                                            {selectedLog.activity_type === 'failed_login' && selectedLog.metadata && (
                                                <div className="grid grid-cols-2 gap-3 rounded-xl border border-red-100 bg-red-50/50 p-3.5 text-xs">
                                                    <div>
                                                        <p className="text-[10px] font-bold uppercase text-warmgray">Attempted Email</p>
                                                        <p className="mt-0.5 font-semibold text-softcharcoal break-all">
                                                            {selectedLog.metadata.attempted_email || '—'}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <p className="text-[10px] font-bold uppercase text-warmgray">Auth Method</p>
                                                        <p className="mt-0.5 font-semibold text-softcharcoal">
                                                            {selectedLog.metadata.auth_method === 'google' ? 'Google OAuth' : 'Email & Password'}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <p className="text-[10px] font-bold uppercase text-warmgray">Restriction Status</p>
                                                        <p className="mt-0.5 font-semibold text-softcharcoal">
                                                            {selectedLog.metadata.lockout ? '15-Minute Lockout Active' : `Attempt #${selectedLog.metadata.recent_attempts ?? '—'}`}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        <p className="text-[10px] font-bold uppercase text-warmgray">Locked Until</p>
                                                        <p className="mt-0.5 font-semibold text-softcharcoal">
                                                            {selectedLog.metadata.locked_until
                                                                ? `${formatDateTime(selectedLog.metadata.locked_until).date} ${formatDateTime(selectedLog.metadata.locked_until).time}`
                                                                : '—'}
                                                        </p>
                                                    </div>
                                                </div>
                                            )}

                                            <div className="flex items-center justify-between text-xs text-warmgray">
                                                <span>
                                                    Recorded:{' '}
                                                    <strong className="text-softcharcoal">
                                                        {formatDateTime(selectedLog.created_at).date}{' '}
                                                        {formatDateTime(selectedLog.created_at).time}
                                                    </strong>
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={() => setSelectedLog(null)}
                                                    className="rounded-xl bg-champagnegold px-4 py-2 text-xs font-bold text-white transition hover:bg-darkgold"
                                                >
                                                    Close
                                                </button>
                                            </div>
                                        </div>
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
