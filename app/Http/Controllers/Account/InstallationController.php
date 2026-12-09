<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\InstallationRequest;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InstallationController extends Controller
{
    public function index(Request $request): View
    {
        return view('installations.customer', [
            'dashTitle' => 'Forge Market', 'dashSub' => 'Customer account', 'navGroups' => Nav::account('installations'),
            'installations' => InstallationRequest::with('product', 'license')
                ->where('customer_id', $request->user()->id)->latest()->paginate(10),
        ]);
    }

    public function update(Request $request, InstallationRequest $installation): RedirectResponse
    {
        abort_unless($installation->customer_id === $request->user()->id, 403);

        if (! in_array($installation->status, ['awaiting_details', 'submitted'], true)) {
            return back()->withErrors(['installation' => 'This installation is already underway. Contact the developer to change details.']);
        }

        $data = $request->validate([
            'site_url' => ['required', 'url', 'max:255'],
            'access_details' => ['required', 'string', 'max:5000'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $installation->update($data + ['status' => 'submitted', 'submitted_at' => now()]);

        return back()->with('status', 'Details sent. The developer will start your installation.');
    }
}
