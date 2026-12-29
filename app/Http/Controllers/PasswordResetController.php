<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('ForgotPassword');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        try {
            $status = Password::sendResetLink($data);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput($request->only('email'))
                ->with('error', 'The reset email could not be sent. Please try again shortly.');
        }

        if (! in_array($status, [Password::RESET_LINK_SENT, Password::INVALID_USER], true)) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        // Use the same response for known and unknown addresses to avoid account
        // enumeration. The broker still applies its per-account resend throttle.
        return back()->with('status', __('passwords.sent'));
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('ResetPassword', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $status = Password::reset($data, function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                event(new PasswordReset($user));
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withInput($request->only('email'))
                ->with('error', 'The password could not be reset. Please request a new link and try again.');
        }

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        $request->session()->regenerate();

        return redirect()->route('login')->with('status', __('passwords.reset'));
    }
}
