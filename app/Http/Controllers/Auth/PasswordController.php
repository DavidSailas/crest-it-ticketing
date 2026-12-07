<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    /** Wrong current-password guesses allowed per minute (per person and address). */
    private const MAX_ATTEMPTS = 5;

    /** How long a verified current password stays valid while the person types the new one. */
    private const VERIFIED_MINUTES = 5;

    /**
     * Step 1 of "Change password": check the current password on its own, before the new-password
     * fields are even shown. Called by the profile page without reloading it.
     */
    public function verify(Request $request): JsonResponse
    {
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return response()->json([
                'message' => $this->tooManyMessage($key),
                'retry_after' => RateLimiter::availableIn($key),
            ], 429);
        }

        $current = (string) $request->input('current_password', '');

        if ($current === '') {
            return response()->json(['message' => 'Enter your current password to continue.'], 422);
        }

        if (! Hash::check($current, $request->user()->password)) {
            RateLimiter::hit($key, 60);

            $left = max(0, self::MAX_ATTEMPTS - RateLimiter::attempts($key));

            return response()->json([
                'message' => $left > 0
                    ? 'That isn\'t your current password. Please try again.'
                    : $this->tooManyMessage($key),
                'retry_after' => $left > 0 ? null : RateLimiter::availableIn($key),
            ], $left > 0 ? 422 : 429);
        }

        RateLimiter::clear($key);
        $request->session()->put('password_verified_until', now()->addMinutes(self::VERIFIED_MINUTES)->timestamp);

        return response()->json(['ok' => true]);
    }

    /**
     * Update the user's password.
     *
     * The current password is checked FIRST and on its own: if it is wrong nothing else is validated
     * and nothing is changed. It also counts toward the same attempt limit as the verify step.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->fail('current_password', $this->tooManyMessage($key));
        }

        // Verified a moment ago on this same page (step 1)? Then they don't have to retype it.
        $verifiedRecently = (int) $request->session()->get('password_verified_until', 0) >= time();

        if (! $verifiedRecently) {
            $current = (string) $request->input('current_password', '');

            if ($current === '') {
                $this->fail('current_password', 'Enter your current password to confirm it\'s you.');
            }

            if (! Hash::check($current, $user->password)) {
                RateLimiter::hit($key, 60);
                $this->fail('current_password', 'That isn\'t your current password. Please try again.');
            }
        }

        $validated = $request->validateWithBag('updatePassword', [
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'password.required' => 'Enter a new password.',
            'password.confirmed' => 'The two new passwords don\'t match.',
            'password.min' => 'Your new password must be at least :min characters long.',
            'password.mixed' => 'Your new password needs both uppercase and lowercase letters.',
            'password.letters' => 'Your new password needs at least one letter.',
            'password.numbers' => 'Your new password needs at least one number.',
            'password.symbols' => 'Your new password needs at least one symbol (for example ! ? # $).',
        ]);

        if (Hash::check($validated['password'], $user->password)) {
            $this->fail('password', 'Your new password must be different from your current one.');
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        RateLimiter::clear($key);
        $request->session()->forget('password_verified_until');

        return back()->with('status', 'password-updated');
    }

    private function throttleKey(Request $request): string
    {
        return 'password-change:'.$request->user()->id.'|'.$request->ip();
    }

    private function tooManyMessage(string $key): string
    {
        $seconds = RateLimiter::availableIn($key);

        return "Too many incorrect attempts. Please wait {$seconds} ".($seconds === 1 ? 'second' : 'seconds').' and try again.';
    }

    /** Stop and show one message under one field of the change-password form. */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message])->errorBag('updatePassword');
    }
}
