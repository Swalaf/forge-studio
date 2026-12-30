<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Prospect;
use App\Models\ProspectMessage;
use App\Models\Setting;
use App\Services\Prospects\ProspectSender;
use App\Support\Nav;
use App\Support\ProspectSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Businesses found for our apps. The owner approves each message before the site sends it. */
class ProspectController extends Controller
{
    public const VIEWS = ['waiting' => 'Waiting for approval', 'approved' => 'Approved', 'sent' => 'Sent', 'closed' => 'Closed'];

    public function index(Request $request, ProspectSender $sender): View
    {
        $filters = $request->validate(['view' => ['nullable', Rule::in(array_keys(self::VIEWS))], 'app' => ['nullable', Rule::in(array_keys(config('prospects.apps')))], 'country' => ['nullable', Rule::in(array_keys(config('prospects.markets')))]]);
        $view = $filters['view'] ?? 'waiting';
        $chosen = fn (Builder $query) => $query->where(array_filter(['app' => $filters['app'] ?? null, 'country' => $filters['country'] ?? null]));

        return view('admin.prospects', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('prospects'),
            'view' => $view,
            'app' => $filters['app'] ?? null,
            'country' => $filters['country'] ?? null,
            'messages' => $view === 'closed' ? null : $this->messages($view)->whereHas('prospect', $chosen)->with('prospect')->paginate(25)->withQueryString(),
            'closed' => $view === 'closed' ? $chosen(Prospect::query())->whereNotIn('status', Prospect::OPEN)->latest('updated_at')->paginate(25)->withQueryString() : null,
            'counts' => Prospect::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'waiting' => $this->messages('waiting')->count(),
            'sentToday' => $sender->sentToday(),
            'limit' => ProspectSettings::dailyLimit(),
            'problem' => ProspectSettings::problem(),
            'paused' => Setting::get(ProspectSettings::PAUSED),
            'findEnabled' => ProspectSettings::finding(),
            'autoApprove' => ProspectSettings::autoApprove(),
            'sendEnabled' => Setting::get(ProspectSettings::SEND) === '1',
        ]);
    }

    public function find(): RedirectResponse
    {
        Artisan::queue('prospects:find', ['--now' => true])->onQueue('reviews');

        return back()->with('status', 'Searching now. New businesses appear here in a minute or two. Nobody is contacted.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['daily_limit' => ['required', 'integer', 'min:1', 'max:'.config('prospects.max_daily_limit')]]);

        if ($request->boolean('send_enabled') && $problem = ProspectSettings::problem()) {
            return back()->withErrors(['send_enabled' => $problem]);
        }

        Setting::put(ProspectSettings::FIND, $request->boolean('find_enabled') ? '1' : '0', 'prospects');
        Setting::put(ProspectSettings::SEND, $request->boolean('send_enabled') ? '1' : '0', 'prospects');
        Setting::put(ProspectSettings::AUTO_APPROVE, $request->boolean('auto_approve') ? '1' : '0', 'prospects');
        Setting::put(ProspectSettings::DAILY_LIMIT, (string) $data['daily_limit'], 'prospects');
        Setting::put(ProspectSettings::PAUSED, null, 'prospects');
        AuditLog::record('prospects.settings', null, ['find' => $request->boolean('find_enabled'), 'send' => $request->boolean('send_enabled'), 'auto_approve' => $request->boolean('auto_approve'), 'limit' => $data['daily_limit']]);

        return back()->with('status', 'Saved.');
    }

    public function updateMessage(Request $request, ProspectMessage $message): RedirectResponse
    {
        abort_if($message->sent_at, 409);
        $data = $request->validate(['subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000']]);
        // Changed text needs a new approval.
        $message->fill($data)->forceFill(['approved_at' => null, 'approved_by' => null, 'error' => null])->save();

        if ($request->boolean('approve')) {
            $this->approveMessages($request, [$message->id]);
        }

        return back()->with('status', $request->boolean('approve') ? 'Saved and approved.' : 'Saved. It still needs your approval.');
    }

    /** Approves the ticked messages, exactly as they are shown. */
    public function approve(Request $request): RedirectResponse
    {
        $data = $request->validate(['messages' => ['required', 'array', 'max:25'], 'messages.*' => ['integer']], ['messages.required' => 'Tick at least one message.']);
        $count = $this->approveMessages($request, $data['messages']);

        return back()->with('status', $count.' approved. They go out slowly on weekdays while sending is switched on.');
    }

    public function updateStatus(Request $request, Prospect $prospect): RedirectResponse
    {
        // Somebody who unsubscribed stays unsubscribed.
        abort_if($prospect->status === 'do_not_contact', 409);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Prospect::STATUSES))]]);
        $prospect->update($data + ($data['status'] === 'contacted' ? [] : ['follow_up_on' => null]));

        return back()->with('status', $prospect->name.' is now marked "'.Prospect::STATUSES[$data['status']].'".');
    }

    /** @param  array<int, int|string>  $ids */
    private function approveMessages(Request $request, array $ids): int
    {
        $messages = ProspectMessage::pending()->whereNull('approved_at')->whereKey($ids)->get();

        foreach ($messages as $message) {
            $message->forceFill(['approved_at' => now(), 'approved_by' => $request->user()->id, 'error' => null])->save();
            AuditLog::record('prospect.approved', $message->prospect, ['kind' => $message->kind]);
        }

        return $messages->count();
    }

    private function messages(string $view): Builder
    {
        return match ($view) {
            'approved' => ProspectMessage::pending()->whereNotNull('approved_at')->oldest('approved_at')->oldest('id'),
            'sent' => ProspectMessage::whereNotNull('sent_at')->latest('sent_at')->latest('id'),
            default => ProspectMessage::pending()->whereNull('approved_at')->oldest('id'),
        };
    }
}
