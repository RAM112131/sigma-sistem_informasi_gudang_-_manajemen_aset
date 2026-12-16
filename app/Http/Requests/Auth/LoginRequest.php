<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends FormRequest
{
    
    public function authorize(): bool
    {
        return true;
    }

    
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    
    public function messages(): array
    {
        return [
            'username.required' => 'Nama pengguna / Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ];
    }

    
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $credentials = [
            'username' => (string) $this->input('username'),
            'password' => (string) $this->input('password'),
            'is_aktif' => true,
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            $this->hitRateLimit();

            throw ValidationException::withMessages([
                'username' => __('Username atau kata sandi yang Anda masukkan tidak sesuai.'),
            ]);
        }

        $this->clearRateLimit();
    }

    
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    
    private function hitRateLimit(): void
    {
        RateLimiter::hit($this->throttleKey());
    }

    private function clearRateLimit(): void
    {
        RateLimiter::clear($this->throttleKey());
    }

    
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower((string) $this->input('username')).'|'.$this->ip());
    }
}
