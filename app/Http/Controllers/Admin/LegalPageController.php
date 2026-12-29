<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LegalPage;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LegalPageController extends Controller
{
    public function edit(string $slug = 'terms'): View
    {
        abort_unless(isset(LegalPage::PAGES[$slug]), 404);

        return view('admin.legal', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('legal'),
            'page' => LegalPage::forSlug($slug),
            'published' => LegalPage::published(),
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        abort_unless(isset(LegalPage::PAGES[$slug]), 404);
        $data = $request->validate(['draft' => ['required', 'string', 'max:60000']]);
        $page = LegalPage::updateOrCreate(['slug' => $slug], $data);

        if (! $request->boolean('publish')) {
            return back()->with('status', 'Draft saved. Visitors do not see it yet.');
        }

        if ($gaps = Str::substrCount($page->draft, LegalPage::GAP)) {
            return back()->withErrors(['draft' => "Draft saved, but not published. {$gaps} ".Str::plural('part', $gaps).' marked '.LegalPage::GAP.' …] still '.($gaps === 1 ? 'needs' : 'need').' your answer.']);
        }

        $page->forceFill(['body' => $page->draft, 'published_at' => now()])->save();
        AuditLog::record('legal_page.published', $page, ['slug' => $slug]);

        return back()->with('status', $page->title().' is published.');
    }
}
