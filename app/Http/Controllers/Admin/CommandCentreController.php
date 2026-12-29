<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Growth\CommandCentre;
use App\Services\Growth\OwnerReports;
use App\Support\LaunchChecklist;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CommandCentreController extends Controller
{
    public function index(CommandCentre $centre, OwnerReports $reports): View
    {
        return view('admin.command', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('command'),
            'goal' => $centre->goal(),
            'week' => $centre->week(),
            'alerts' => $centre->alerts(),
            'waiting' => $centre->waiting(),
            'recipient' => $reports->recipient(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['goal' => ['required', 'integer', 'min:1', 'max:10000000']]);
        Setting::put(CommandCentre::GOAL_SETTING, (string) $data['goal'], 'marketing');
        // Reports only ever go to the admin who switches them on.
        Setting::put(OwnerReports::RECIPIENT_SETTING, $request->boolean('reports') ? (string) $request->user()->id : null, 'marketing');
        AuditLog::record('command_centre.updated', null, ['goal' => $data['goal'], 'reports' => $request->boolean('reports')]);

        return back()->with('status', 'Saved.');
    }

    public function sendReport(Request $request, OwnerReports $reports): RedirectResponse
    {
        try {
            $reports->sendWeekly($request->user());
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['reports' => 'The email could not be sent. Check the email settings on the server.']);
        }

        return back()->with('status', 'Report sent to '.$request->user()->email.'.');
    }

    public function launch(Request $request): View
    {
        $products = Product::software()->orderBy('title')->get();
        $product = $products->firstWhere('id', $request->integer('product')) ?? $products->first();

        return view('admin.launch', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('launch'),
            'site' => LaunchChecklist::site(),
            'products' => $products,
            'product' => $product,
            'productList' => $product ? LaunchChecklist::product($product) : [],
        ]);
    }
}
