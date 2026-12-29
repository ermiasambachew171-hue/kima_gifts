<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\ValidPhoneNumber;
use App\Services\CustomerMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(Request $request): Response
    {
        return Inertia::render('Login', [
            'redirectTo' => $this->safeRedirectPath($request->query('redirect_to')),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
            'redirect_to' => ['nullable', 'string', 'max:2000'],
        ]);
        $key = Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many login attempts. Please try again shortly.']);
        }

        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password'], 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return $this->authenticatedRedirect($request);
    }

    public function showRegister(Request $request): Response
    {
        return Inertia::render('Register', [
            'redirectTo' => $this->safeRedirectPath($request->query('redirect_to')),
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:32', new ValidPhoneNumber],
            'country' => ['nullable', 'string', 'max:80'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'redirect_to' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'country' => $data['country'] ?? null,
            'password' => Hash::make($data['password']),
            'is_active' => true,
            // Deliberately no verification barrier: customers may order now.
            'email_verified_at' => null,
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        $welcomeSent = app(CustomerMailer::class)->welcome($user);

        $redirect = $this->authenticatedRedirect($request)
            ->with('success', 'Welcome to Kima Gifts. Your account is ready and you can order now.');
        if (! $welcomeSent) {
            $redirect->with('warning', 'Your account was created, but the welcome email could not be sent. You can still order now.');
        }

        return $redirect;
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function authenticatedRedirect(Request $request): RedirectResponse
    {
        $path = $this->safeRedirectPath($request->input('redirect_to'));

        return $path ? redirect()->to($path) : redirect()->intended(route('dashboard'));
    }

    private function safeRedirectPath(mixed $path): ?string
    {
        if (! is_string($path) || $path === '' || ! str_starts_with($path, '/')
            || str_starts_with($path, '//') || str_contains($path, '\\')
            || preg_match('/[\r\n]/', $path)) {
            return null;
        }

        $parts = parse_url($path);

        return is_array($parts) && ! isset($parts['scheme']) && ! isset($parts['host']) ? $path : null;
    }
}
