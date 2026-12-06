import CustomerAvatar, { resolveAvatarUrl } from '@/Components/CustomerAvatar';
import InputError from '@/Components/InputError';
import { Transition } from '@headlessui/react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
const MAX_AVATAR_BYTES = 2 * 1024 * 1024;

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
    className = '',
}) {
    const user = usePage().props.auth.user;
    const isCustomer = user?.role === 'customer';
    const fileInputRef = useRef(null);

    const [previewUrl, setPreviewUrl] = useState(null);
    const [clientAvatarError, setClientAvatarError] = useState('');
    const [removingAvatar, setRemovingAvatar] = useState(false);
    const [avatarRemovedNotice, setAvatarRemovedNotice] = useState(false);

    const { data, setData, post, patch, errors, processing, recentlySuccessful, clearErrors } =
        useForm({
            name: user.name,
            email: user.email,
            ...(isCustomer ? { avatar: null, _method: 'patch' } : {}),
        });

    useEffect(() => {
        return () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
            }
        };
    }, [previewUrl]);

    const currentAvatarUrl = resolveAvatarUrl(user);
    const hasSavedAvatar = Boolean(currentAvatarUrl);
    const hasPreview = Boolean(previewUrl);

    const resetFileInput = () => {
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleFileChange = (e) => {
        const file = e.target.files?.[0];
        setAvatarRemovedNotice(false);

        if (!file) {
            return;
        }

        const extension = file.name.split('.').pop()?.toLowerCase() || '';
        const isValidType =
            ALLOWED_MIME_TYPES.includes(file.type) || ALLOWED_EXTENSIONS.includes(extension);

        if (!isValidType) {
            setClientAvatarError('Please select a valid JPG, JPEG, PNG, or WEBP image.');
            resetFileInput();
            return;
        }

        if (file.size > MAX_AVATAR_BYTES) {
            setClientAvatarError('The profile picture must not exceed 2 MB.');
            resetFileInput();
            return;
        }

        setClientAvatarError('');
        clearErrors('avatar');

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        const objectUrl = URL.createObjectURL(file);
        setPreviewUrl(objectUrl);
        setData('avatar', file);
    };

    const handleCancelPreview = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
        setPreviewUrl(null);
        setData('avatar', null);
        setClientAvatarError('');
        clearErrors('avatar');
        resetFileInput();
    };

    const handleRemovePhoto = () => {
        setClientAvatarError('');
        clearErrors('avatar');

        if (hasPreview && !hasSavedAvatar) {
            handleCancelPreview();
            return;
        }

        if (hasSavedAvatar) {
            setRemovingAvatar(true);
            router.delete(route('profile.avatar.destroy'), {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    handleCancelPreview();
                    setAvatarRemovedNotice(true);
                    setTimeout(() => setAvatarRemovedNotice(false), 3000);
                },
                onFinish: () => {
                    setRemovingAvatar(false);
                },
            });
        }
    };

    const submit = (e) => {
        e.preventDefault();

        if (!isCustomer) {
            patch(route('profile.update'));
            return;
        }

        post(route('profile.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                }
                setPreviewUrl(null);
                setData('avatar', null);
                setClientAvatarError('');
                setAvatarRemovedNotice(false);
                resetFileInput();
            },
        });
    };

    return (
        <section className={className}>
            <header className="flex items-center gap-3">
                <div className="flex h-10 w-10 items-center justify-center rounded-2xl bg-champagne text-champagnegold text-lg">
                    👤
                </div>
                <div>
                    <h2 className="text-lg font-black text-softcharcoal">
                        Profile Information
                    </h2>
                    <p className="mt-0.5 text-xs text-warmgray">
                        {isCustomer
                            ? 'Update your profile picture, display name, and primary email address.'
                            : "Update your account's display name and primary email address."}
                    </p>
                </div>
            </header>

            <form onSubmit={submit} className="mt-6 max-w-xl space-y-5">
                {isCustomer && (
                    <div className="rounded-2xl border border-warmbeige/80 bg-ivory/60 p-4 sm:p-5">
                        <div className="flex flex-col items-center gap-4 text-center sm:flex-row sm:items-center sm:gap-5 sm:text-left">
                            <div className="relative shrink-0">
                                <CustomerAvatar
                                    user={user}
                                    src={previewUrl}
                                    className="h-24 w-24 rounded-full shadow-md ring-4 ring-champagne"
                                    textClassName="text-3xl font-black"
                                    showDefaultIcon={!hasPreview && !hasSavedAvatar}
                                />
                                {hasPreview && (
                                    <span className="absolute -bottom-1 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-champagnegold px-2.5 py-0.5 text-[10px] font-bold text-white shadow-xs">
                                        Preview
                                    </span>
                                )}
                            </div>

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                                    <h3 className="text-xs font-bold uppercase tracking-wider text-softcharcoal">
                                        Profile Picture
                                    </h3>
                                    {hasPreview && (
                                        <span className="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-[11px] font-semibold text-amber-800 border border-amber-200">
                                            Ready to save
                                        </span>
                                    )}
                                    {avatarRemovedNotice && (
                                        <span className="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 border border-emerald-200">
                                            ✓ Photo removed
                                        </span>
                                    )}
                                </div>

                                <p className="mt-1 text-xs text-warmgray">
                                    {hasPreview
                                        ? 'Previewing your selected image. Click Save Profile below to apply changes.'
                                        : 'Accepted formats: JPG, JPEG, PNG, WEBP. Maximum file size: 2 MB.'}
                                </p>

                                <input
                                    ref={fileInputRef}
                                    id="avatar"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    onChange={handleFileChange}
                                    className="hidden"
                                />

                                <div className="mt-3 flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                                    <button
                                        type="button"
                                        onClick={() => fileInputRef.current?.click()}
                                        disabled={processing || removingAvatar}
                                        className="inline-flex items-center gap-1.5 rounded-xl bg-champagnegold px-4 py-2 text-xs font-bold text-white shadow-xs transition hover:bg-darkgold active:scale-95 disabled:opacity-50 cursor-pointer"
                                    >
                                        <svg className="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        <span>{hasSavedAvatar || hasPreview ? 'Change Photo' : 'Upload Photo'}</span>
                                    </button>

                                    {hasPreview && hasSavedAvatar && (
                                        <button
                                            type="button"
                                            onClick={handleCancelPreview}
                                            disabled={processing || removingAvatar}
                                            className="inline-flex items-center gap-1.5 rounded-xl border border-warmbeige bg-white px-3.5 py-2 text-xs font-bold text-softcharcoal shadow-2xs transition hover:bg-champagne/50 active:scale-95 disabled:opacity-50 cursor-pointer"
                                        >
                                            Cancel
                                        </button>
                                    )}

                                    {(hasSavedAvatar || hasPreview) && (
                                        <button
                                            type="button"
                                            onClick={handleRemovePhoto}
                                            disabled={processing || removingAvatar}
                                            className="inline-flex items-center gap-1.5 rounded-xl border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-bold text-red-600 shadow-2xs transition hover:bg-red-100 active:scale-95 disabled:opacity-50 cursor-pointer"
                                        >
                                            <span>{removingAvatar ? 'Removing...' : 'Remove Photo'}</span>
                                        </button>
                                    )}
                                </div>

                                <InputError
                                    className="mt-2"
                                    message={clientAvatarError || errors.avatar}
                                />
                            </div>
                        </div>
                    </div>
                )}

                <div>
                    <label htmlFor="name" className="block text-xs font-bold uppercase tracking-wider text-softcharcoal">
                        Full Name <span className="text-red-500">*</span>
                    </label>

                    <input
                        id="name"
                        type="text"
                        className="mt-1.5 w-full rounded-2xl border border-warmbeige bg-white px-4 py-2.5 text-sm text-softcharcoal shadow-xs transition focus:border-champagnegold focus:outline-none focus:ring-2 focus:ring-champagne"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                        autoComplete="name"
                    />

                    <InputError className="mt-1.5" message={errors.name} />
                </div>

                <div>
                    <label htmlFor="email" className="block text-xs font-bold uppercase tracking-wider text-softcharcoal">
                        Email Address <span className="text-red-500">*</span>
                    </label>

                    <input
                        id="email"
                        type="email"
                        className="mt-1.5 w-full rounded-2xl border border-warmbeige bg-white px-4 py-2.5 text-sm text-softcharcoal shadow-xs transition focus:border-champagnegold focus:outline-none focus:ring-2 focus:ring-champagne"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        required
                        autoComplete="username"
                    />

                    <InputError className="mt-1.5" message={errors.email} />
                </div>

                {mustVerifyEmail && user.email_verified_at === null && (
                    <div className="rounded-2xl border border-amber-200 bg-amber-50/70 p-4 text-xs text-amber-900">
                        <p className="font-medium">
                            ⚠️ Your email address is unverified.
                        </p>
                        <Link
                            href={route('verification.send')}
                            method="post"
                            as="button"
                            className="mt-2 inline-flex items-center rounded-xl bg-amber-600 px-3 py-1.5 text-xs font-bold text-white shadow-2xs hover:bg-amber-700 transition"
                        >
                            Resend Verification Email
                        </Link>

                        {status === 'verification-link-sent' && (
                            <div className="mt-2 font-bold text-emerald-700">
                                ✓ A new verification link has been sent to your email.
                            </div>
                        )}
                    </div>
                )}

                <div className="flex items-center gap-4 pt-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex items-center gap-1.5 rounded-2xl bg-champagnegold px-6 py-2.5 text-xs font-bold text-white shadow-xs transition hover:bg-darkgold active:scale-95 disabled:opacity-50"
                    >
                        {processing ? 'Saving...' : 'Save Profile'}
                    </button>

                    <Transition
                        show={recentlySuccessful}
                        enter="transition ease-in-out duration-300"
                        enterFrom="opacity-0 translate-x-2"
                        enterTo="opacity-100 translate-x-0"
                        leave="transition ease-in-out duration-300"
                        leaveTo="opacity-0"
                    >
                        <span className="inline-flex items-center gap-1 text-xs font-bold text-emerald-600 bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200">
                            ✓ Saved successfully
                        </span>
                    </Transition>
                </div>
            </form>
        </section>
    );
}
