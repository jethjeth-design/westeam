import GoogleButton from '@/Components/GoogleButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PasswordStrengthChecklist, { PasswordMatchIndicator } from '@/Components/PasswordStrengthChecklist';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

export default function Register() {
    const { errors: pageErrors } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const emailError = errors.email || pageErrors?.email;
    const generalError = pageErrors?.error;

    const submit = (e) => {
        e.preventDefault();

        post(route('supplier.register.store'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout maxWidth="max-w-md">
            <Head title="Event Partner Registration - Event & Wedding" />

            {/* Role Switcher Tabs */}
            <div className="mb-6 flex rounded-2xl bg-[#F4EDDA]/50 p-1 border border-[#E9DBB5]/60">
                <Link
                    href={route('register')}
                    className="flex-1 rounded-xl py-2 text-center text-xs font-medium text-[#77736C] transition-colors hover:text-[#24221E]"
                >
                    Customer Account
                </Link>
                <span className="flex-1 rounded-xl bg-white py-2 text-center text-xs font-semibold text-[#24221E] shadow-sm">
                    Event Partner Account
                </span>
            </div>

            {/* Header */}
            <div className="text-center">
                <div className="mb-2 inline-flex items-center gap-1.5 rounded-full bg-[#F4E7CE] px-3 py-1 text-xs font-medium text-[#A87520]">
                    <span>✦</span>
                    <span>Event Partner Portal</span>
                </div>
                <h1 className="font-serif text-3xl font-semibold tracking-tight text-[#24221E] sm:text-4xl">
                    Join as an Event Partner
                </h1>
                <p className="mt-2 text-sm text-[#77736C]">
                    Grow your business and connect with wedding clients
                </p>
            </div>

            {(generalError || (pageErrors?.email && !errors.email)) && (
                <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-center text-sm text-red-600">
                    {generalError || pageErrors?.email}
                </div>
            )}

            {/* Google Authentication */}
            <div className="mt-8">
                <GoogleButton
                    href={route('auth.google', { role: 'supplier' })}
                    text="Continue with Google"
                />

                <div className="relative my-7 flex items-center justify-center">
                    <div className="w-full border-t border-[#E5DFD5]" />
                    <span className="absolute bg-white px-3 text-xs font-light lowercase tracking-widest text-[#9E978D]">
                        or
                    </span>
                </div>
            </div>

            {/* Form */}
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <InputLabel htmlFor="name" value="Business / Contact Name" className="text-xs font-semibold uppercase tracking-wider text-[#77736C]" />

                    <TextInput
                        id="name"
                        name="name"
                        value={data.name}
                        className="mt-1.5 block w-full rounded-xl border-[#DFDAD4] bg-[#FCFAF7] px-4 py-2.5 text-sm text-[#24221E] shadow-sm transition-all focus:border-[#C58B38] focus:bg-white focus:ring-[#C58B38]"
                        autoComplete="name"
                        placeholder="e.g. Bella Events Photography"
                        isFocused={true}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                    />

                    <InputError message={errors.name} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="email" value="Business Email" className="text-xs font-semibold uppercase tracking-wider text-[#77736C]" />

                    <TextInput
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        className="mt-1.5 block w-full rounded-xl border-[#DFDAD4] bg-[#FCFAF7] px-4 py-2.5 text-sm text-[#24221E] shadow-sm transition-all focus:border-[#C58B38] focus:bg-white focus:ring-[#C58B38]"
                        autoComplete="username"
                        placeholder="partner@example.com"
                        onChange={(e) => setData('email', e.target.value)}
                        required
                    />

                    <InputError message={emailError} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="password" value="Password" className="text-xs font-semibold uppercase tracking-wider text-[#77736C]" />

                    <TextInput
                        id="password"
                        type="password"
                        name="password"
                        value={data.password}
                        className="mt-1.5 block w-full rounded-xl border-[#DFDAD4] bg-[#FCFAF7] px-4 py-2.5 text-sm text-[#24221E] shadow-sm transition-all focus:border-[#C58B38] focus:bg-white focus:ring-[#C58B38]"
                        autoComplete="new-password"
                        placeholder="••••••••"
                        onChange={(e) => setData('password', e.target.value)}
                        required
                    />

                    <InputError message={errors.password} className="mt-2" />
                    <PasswordStrengthChecklist password={data.password} />
                </div>

                <div>
                    <InputLabel
                        htmlFor="password_confirmation"
                        value="Confirm Password"
                        className="text-xs font-semibold uppercase tracking-wider text-[#77736C]"
                    />

                    <TextInput
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        value={data.password_confirmation}
                        className="mt-1.5 block w-full rounded-xl border-[#DFDAD4] bg-[#FCFAF7] px-4 py-2.5 text-sm text-[#24221E] shadow-sm transition-all focus:border-[#C58B38] focus:bg-white focus:ring-[#C58B38]"
                        autoComplete="new-password"
                        placeholder="••••••••"
                        onChange={(e) =>
                            setData('password_confirmation', e.target.value)
                        }
                        required
                    />

                    <PasswordMatchIndicator
                        password={data.password}
                        confirmation={data.password_confirmation}
                    />
                    <InputError
                        message={errors.password_confirmation}
                        className="mt-2"
                    />
                </div>

                <div className="rounded-xl border border-[#E9DBB5]/70 bg-[#FAF6ED] p-3 text-xs text-[#7A6032]">
                    <span className="font-semibold">Note:</span> New event partner accounts are initialized with pending status and reviewed by an administrator.
                </div>

                <div className="pt-2">
                    <button
                        type="submit"
                        disabled={processing}
                        className="w-full rounded-xl bg-[#24221E] px-4 py-3 text-sm font-semibold tracking-wide text-white shadow-md transition-all duration-200 hover:bg-[#3F3D39] hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-[#C58B38] focus:ring-offset-2 active:scale-[0.99] disabled:opacity-50"
                    >
                        {processing ? 'Registering event partner...' : 'Register as Event Partner'}
                    </button>
                </div>
            </form>

            {/* Footer */}
            <div className="mt-8 border-t border-[#EFECE9] pt-6 text-center text-xs text-[#77736C]">
                <span>Already registered as an event partner? </span>
                <Link
                    href={route('login')}
                    className="font-medium text-[#C58B38] transition-colors hover:text-[#A87520] hover:underline"
                >
                    Sign in here
                </Link>
            </div>

            {/* Terms and Privacy Footer Note */}
            <div className="mt-6 text-center text-[11px] text-[#9E978D]">
                By continuing, you agree to our{' '}
                <a href="#" className="font-medium text-[#C58B38] hover:underline">
                    Terms of Service
                </a>{' '}
                and{' '}
                <a href="#" className="font-medium text-[#C58B38] hover:underline">
                    Privacy Policy
                </a>
            </div>
        </GuestLayout>
    );
}
