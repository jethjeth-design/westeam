const PASSWORD_RULES = [
    {
        id: 'minLength',
        label: 'At least 8 characters',
        test: (value) => value.length >= 8,
    },
    {
        id: 'uppercase',
        label: 'One uppercase letter (A-Z)',
        test: (value) => /\p{Lu}/u.test(value),
    },
    {
        id: 'lowercase',
        label: 'One lowercase letter (a-z)',
        test: (value) => /\p{Ll}/u.test(value),
    },
    {
        id: 'number',
        label: 'One number (0-9)',
        test: (value) => /\p{N}/u.test(value),
    },
    {
        id: 'special',
        label: 'One special character (e.g. !@#$%)',
        test: (value) => /[\p{S}\p{P}]/u.test(value),
    },
];

export default function PasswordStrengthChecklist({ password = '', className = '' }) {
    const value = password || '';
    const hasInput = value.length > 0;

    return (
        <div
            className={`mt-2 rounded-xl border border-[#E9DBB5]/70 bg-[#FAF6ED]/70 px-3 py-2.5 ${className}`}
        >
            <p className="text-[11px] font-semibold text-[#5C5346]">
                Password requirements:
            </p>
            <ul className="mt-1.5 grid grid-cols-1 gap-1 sm:grid-cols-2">
                {PASSWORD_RULES.map((rule) => {
                    const passed = rule.test(value);

                    return (
                        <li
                            key={rule.id}
                            className={`flex items-center gap-1.5 text-[11px] transition-colors ${
                                passed
                                    ? 'font-semibold text-emerald-700'
                                    : hasInput
                                        ? 'text-[#8C4A3A]'
                                        : 'text-[#77736C]'
                            }`}
                        >
                            <span className="inline-flex h-3.5 w-3.5 shrink-0 items-center justify-center text-[10px]">
                                {passed ? '✓' : '•'}
                            </span>
                            <span>{rule.label}</span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

export function PasswordMatchIndicator({ password = '', confirmation = '' }) {
    if (!confirmation) {
        return null;
    }

    const matches = password === confirmation;

    return (
        <p
            className={`mt-1.5 text-xs font-medium ${
                matches ? 'text-emerald-700' : 'text-red-600'
            }`}
        >
            {matches ? '✓ Passwords match' : '✕ Passwords do not match'}
        </p>
    );
}
