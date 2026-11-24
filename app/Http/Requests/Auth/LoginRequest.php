<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\StudentCredentials;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The field is still called "email" in the form, but it now accepts
     * an email OR a Student Id.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $login = StudentCredentials::clean($this->input('email'));

        $user = str_contains($login, '@')
            ? User::where('email', $login)->first()
            : User::where('username', StudentCredentials::studentId($login))->first();

        $password   = (string) $this->input('password');
        $candidates = [$password];

        // Students: "DE LA CRUZ 0123", "delacruz0123" and "DELACRUZ0123" all work.
        if ($user && $user->role === 'student') {
            $alt = StudentCredentials::alnum($password);

            if ($alt !== '' && $alt !== $password) {
                $candidates[] = $alt;
            }
        }

        $ok = false;

        if ($user) {
            foreach ($candidates as $candidate) {
                if (Auth::attempt(['id' => $user->id, 'password' => $candidate], $this->boolean('remember'))) {
                    $ok = true;
                    break;
                }
            }
        }

        if (! $ok) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')) . '|' . $this->ip());
    }
}