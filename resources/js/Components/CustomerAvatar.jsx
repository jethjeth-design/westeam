import { useEffect, useState } from 'react';

/**
 * Resolve a user's avatar URL from a User object or explicit src override.
 */
export function resolveAvatarUrl(user, srcOverride = null) {
    if (srcOverride) {
        return srcOverride;
    }

    const raw = user?.avatar_url || user?.avatar;
    if (!raw) {
        return null;
    }

    if (raw.startsWith('http://') || raw.startsWith('https://') || raw.startsWith('/') || raw.startsWith('blob:') || raw.startsWith('data:')) {
        return raw;
    }

    return `/storage/${raw.replace(/^\/+/, '')}`;
}

export default function CustomerAvatar({
    user,
    src = null,
    alt = null,
    className = 'w-9 h-9 rounded-full',
    textClassName = 'text-xs',
    showDefaultIcon = false,
}) {
    const resolvedSrc = resolveAvatarUrl(user, src);
    const [imgError, setImgError] = useState(false);

    useEffect(() => {
        setImgError(false);
    }, [resolvedSrc]);

    const displayName = alt || user?.name || 'Customer';
    const initial = displayName.trim().charAt(0).toUpperCase() || 'C';

    return (
        <div
            className={`relative overflow-hidden flex items-center justify-center bg-gradient-to-tr from-[#C99632] to-[#A87520] text-white font-bold select-none shrink-0 ${className}`}
        >
            {resolvedSrc && !imgError ? (
                <img
                    src={resolvedSrc}
                    alt={displayName}
                    className="h-full w-full object-cover"
                    onError={() => setImgError(true)}
                />
            ) : showDefaultIcon ? (
                <svg
                    className="h-1/2 w-1/2 text-white/95"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeWidth="1.8"
                        d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
                    />
                </svg>
            ) : (
                <span className={textClassName}>{initial}</span>
            )}
        </div>
    );
}
