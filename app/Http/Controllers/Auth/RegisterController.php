<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SubscriptionController;
use App\Models\User;
use App\Services\Leads\LeadRecorder;
use App\Support\TrafficSource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.index', [
            'mode' => 'signup',
            'role' => in_array($request->query('role'), ['customer', 'author'], true) ? $request->query('role') : 'customer',
        ]);
    }

    public function store(Request $request, LeadRecorder $leads): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'min:8'],
            'intended_role' => ['required', 'in:customer,author'],
            'terms' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'company' => $data['company'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['intended_role'] === 'author' ? 'author' : 'customer',
        ]);

        $user->forceFill(TrafficSource::attributes($request))->save();

        if ($user->isCustomer()) {
            rescue(function () use ($leads, $user, $request): void {
                $lead = $leads->record($user->email, 'signup', $user->name, $user, TrafficSource::attributes($request));

                if ($request->boolean('marketing') && ! $lead->isSubscribed()) {
                    SubscriptionController::sendConfirmation($lead);
                }
            });
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended($user->isAuthor() ? route('author.overview') : route('account.overview'))
            ->with('ga_event', ['sign_up', ['method' => 'email', 'account_type' => $user->role]]);
    }
}
