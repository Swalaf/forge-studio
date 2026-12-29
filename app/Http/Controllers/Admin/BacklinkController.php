<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backlink;
use App\Models\OutreachContact;
use App\Services\Outreach\BacklinkChecker;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BacklinkController extends Controller
{
    public function index(): View
    {
        $counts = Backlink::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.backlinks', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('backlinks'),
            'backlinks' => Backlink::with('contact')->orderByRaw("case status when 'lost' then 0 when 'unknown' then 1 when 'live' then 2 else 3 end")->latest('id')->paginate(50),
            'contacts' => OutreachContact::orderBy('name')->get(['id', 'name']),
            'stats' => [
                ['k' => 'Live links', 'v' => (string) ($counts['live'] ?? 0)],
                ['k' => 'Live and followed', 'v' => (string) Backlink::where('status', 'live')->where('is_followed', true)->count()],
                ['k' => 'Lost', 'v' => (string) ($counts['lost'] ?? 0)],
                ['k' => 'No link yet', 'v' => (string) ($counts['waiting'] ?? 0)],
            ],
        ]);
    }

    public function store(Request $request, BacklinkChecker $checker): RedirectResponse
    {
        $data = $request->validate([
            'page_url' => ['required', 'url:http,https', 'max:2000'],
            'outreach_contact_id' => ['nullable', 'exists:outreach_contacts,id'],
        ]);
        $backlink = Backlink::track($data['page_url'], OutreachContact::find($data['outreach_contact_id'] ?? null));
        $checker->check($backlink);

        return back()->with('status', 'Added. Result: '.Backlink::STATUSES[$backlink->status].'.');
    }

    public function check(Backlink $backlink, BacklinkChecker $checker): RedirectResponse
    {
        $checker->check($backlink);

        return back()->with('status', 'Checked. Result: '.Backlink::STATUSES[$backlink->status].'.');
    }

    public function destroy(Backlink $backlink): RedirectResponse
    {
        $backlink->delete();

        return back()->with('status', 'Removed from the list.');
    }
}
