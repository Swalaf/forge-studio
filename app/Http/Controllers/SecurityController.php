<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Notifications\AccountSecurityChanged;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * "Login & security": every signed-in user (customer, developer or admin)
 * can change their sign-in email and password. Both need the current
 * password, and an email goes out so an unexpected change is noticed.
 */
class SecurityController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        [$title, $sub, $nav] = match ($user->role) {
            'admin' => ['Forge Admin', 'Owner console', Nav::admin('security')],
            'author' => ['Forge Market', 'Author workspace', Nav::author('security')],
            default => ['Forge Market', 'Customer account', Nav::account('security')],
        };

        return view('security.edit', ['dashTitle' => $title, 'dashSub' => $sub, 'navGroups' => $nav, 'user' => $user]);
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => trim((string) $request->input('email'))]);
        $data = $request->validateWithBag('email', [
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'That password is not correct.',
            'email.unique' => 'Another account already uses that email address.',
        ]);

        if (strcasecmp($data['email'], $user->email) === 0) {
            return back()->with('status', 'That is already your email address.');
        }

        $old = $user->email;
        $user->forceFill(['email' => $data['email']])->save();
        AuditLog::record('user.email_changed', $user, ['from' => $old, 'to' => $data['email']]);

        $this->notify(fn () => Notification::route('mail', $old)->notify(new AccountSecurityChanged('email', $user->name, $data['email'])));
        $this->notify(fn () => $user->notify(new AccountSecurityChanged('email_new', $user->name, $data['email'])));

        return back()->with('status', 'Email updated. Use '.$data['email'].' to sign in from now on.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'That password is not correct.',
            'password.different' => 'Choose a password different from your current one.',
        ]);

        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // Sign out every other device; keep this one signed in.
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
        $request->session()->regenerate();

        AuditLog::record('user.password_changed', $user);
        $this->notify(fn () => $user->notify(new AccountSecurityChanged('password', $user->name)));

        return back()->with('status', 'Password changed. Other devices have been signed out.');
    }

    /**
     * Send the email after the response has gone back to the browser, so the
     * user never waits on the mail server. A mail problem must not undo or
     * hide a change that already happened.
     */
    private function notify(callable $send): void
    {
        app()->terminating(function () use ($send) {
            try {
                $send();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
