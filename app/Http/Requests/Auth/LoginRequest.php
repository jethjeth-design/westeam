<?php

namespace App\Http\Requests\Auth;

use App\Services\LoginAttemptService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $email = LoginAttemptService::normalizeEmail($this->string('email')->toString());

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            $status = LoginAttemptService::recordFailure($email);

            if ($status['is_locked']) {
                $this->session()->flash(
                    'login_lockout',
                    LoginAttemptService::buildLockoutPayload(
                        $status['seconds_remaining'],
                        $status['locked_until']
                    )
                );

                throw ValidationException::withMessages([
                    'email' => LoginAttemptService::formatLockoutMessage(
                        $status['seconds_remaining'],
                        $status['locked_until']
                    ),
                ]);
            }

            throw ValidationException::withMessages([
                'email' => LoginAttemptService::formatFailedAttemptMessage($status['remaining_attempts']),
            ]);
        }

        LoginAttemptService::clear($email, $this->ip());
        $this->session()->forget('login_lockout');
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $email = LoginAttemptService::normalizeEmail($this->string('email')->toString());

        if (! LoginAttemptService::isLockedOut($email)) {
            return;
        }

        event(new Lockout($this));

        $seconds = LoginAttemptService::secondsRemaining($email);
        $lockedUntil = LoginAttemptService::lockedUntil($email);

        $this->session()->flash(
            'login_lockout',
            LoginAttemptService::buildLockoutPayload($seconds, $lockedUntil)
        );

        throw ValidationException::withMessages([
            'email' => LoginAttemptService::formatLockoutMessage($seconds, $lockedUntil),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(LoginAttemptService::normalizeEmail($this->string('email')->toString()).'|'.$this->ip());
    }
}
