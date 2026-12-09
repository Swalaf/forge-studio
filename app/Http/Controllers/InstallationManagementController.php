<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InstallationRequest;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Installation requests for the people who do the work: authors see requests for
 * their own scripts (/author/installations); admins see every request (/admin/installations).
 */
class InstallationManagementController extends Controller
{
    private const TABS = ['open' => 'To do', 'awaiting_details' => 'Waiting for buyer', 'completed' => 'Completed', 'all' => 'All'];

    public function index(Request $request): View
    {
        $isAdmin = $request->user()->role === 'admin';
        $tab = array_key_exists($request->string('tab')->value(), self::TABS) ? $request->string('tab')->value() : 'open';

        $query = InstallationRequest::with('product', 'customer', 'license')
            ->when(! $isAdmin, fn ($q) => $q->where('owner_id', $request->user()->id));
        match ($tab) {
            'open' => $query->whereIn('status', ['submitted', 'in_progress']),
            'all' => null,
            default => $query->where('status', $tab),
        };

        return view('installations.manage', [
            'dashTitle' => $isAdmin ? 'Forge Admin' : 'Forge Market',
            'dashSub' => $isAdmin ? 'Owner console' : 'Author workspace',
            'navGroups' => $isAdmin ? Nav::admin('installations') : Nav::author('installations'),
            'routePrefix' => $isAdmin ? 'admin' : 'author',
            'installations' => $query->latest('submitted_at')->latest()->paginate(10)->withQueryString(),
            'tabs' => self::TABS,
            'tab' => $tab,
        ]);
    }

    public function start(Request $request, InstallationRequest $installation): RedirectResponse
    {
        $this->authorizeOwner($request, $installation);

        if ($installation->status !== 'submitted') {
            return back()->withErrors(['installation' => 'Only requests with the buyer\'s details can be started.']);
        }

        $installation->update(['status' => 'in_progress']);

        return back()->with('status', 'Marked as installing.');
    }

    public function complete(Request $request, InstallationRequest $installation): RedirectResponse
    {
        $this->authorizeOwner($request, $installation);

        if (! in_array($installation->status, ['submitted', 'in_progress'], true)) {
            return back()->withErrors(['installation' => 'This request has no details to install with yet.']);
        }

        $data = $request->validate(['owner_notes' => ['nullable', 'string', 'max:2000']]);

        // Server credentials are only kept as long as they're needed.
        $installation->update($data + ['status' => 'completed', 'completed_at' => now(), 'access_details' => null]);
        AuditLog::record('installation.completed', $installation);

        return back()->with('status', 'Installation completed. The buyer\'s access details have been deleted.');
    }

    private function authorizeOwner(Request $request, InstallationRequest $installation): void
    {
        abort_unless($request->user()->role === 'admin' || $installation->owner_id === $request->user()->id, 403);
    }
}
