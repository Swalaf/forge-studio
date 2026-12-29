<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EmailSend;
use App\Models\Lead;
use App\Models\ServiceRequest;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.leads', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('leads'),
            'leads' => $this->filtered($request)->orderByDesc('score')->orderByDesc('last_activity_at')->paginate(25)->withQueryString(),
            'counts' => Lead::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'subscribed' => Lead::subscribed()->count(),
        ]);
    }

    public function show(Lead $lead): View
    {
        return view('admin.lead-show', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('leads'),
            'lead' => $lead,
            'orders' => $lead->user?->orders()->latest()->take(10)->get() ?? collect(),
            'enquiries' => ServiceRequest::where('contact_email', $lead->email)->latest()->take(10)->get(),
            'sends' => EmailSend::where('email', $lead->email)->join('email_steps', 'email_steps.id', '=', 'email_sends.email_step_id')
                ->latest('email_sends.created_at')->take(10)->get(['email_steps.subject', 'email_sends.created_at']),
        ]);
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Lead::STATUSES)],
            'tags' => ['nullable', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $lead->update([
            'status' => $data['status'],
            'tags' => str($data['tags'] ?? '')->lower()->explode(',')->map(fn ($tag) => trim($tag))->filter()->unique()->values()->all(),
            'notes' => $data['notes'] ?? null,
        ]);
        AuditLog::record('lead.updated', $lead, ['status' => $lead->status]);

        return back()->with('status', 'Lead saved.');
    }

    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('leads.exported');

        return response()->streamDownload(function () use ($request): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Email', 'Name', 'Status', 'Score', 'Email status', 'Tags', 'Source', 'Medium', 'Campaign', 'Added'], escape: '');

            foreach ($this->filtered($request)->lazyById() as $lead) {
                fputcsv($out, array_map($this->safeCell(...), [
                    $lead->email, $lead->name, $lead->status, $lead->score, $lead->emailStatus(), implode(', ', $lead->tags ?? []),
                    $lead->traffic_source, $lead->traffic_medium, $lead->traffic_campaign, $lead->created_at->toDateString(),
                ]), escape: '');
            }

            fclose($out);
        }, 'leads-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /** Visitors choose these values, so stop spreadsheets from running them as formulas. */
    private function safeCell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function filtered(Request $request): Builder
    {
        $search = $request->string('q')->trim()->value();
        $status = $request->string('status')->value();
        $tag = $request->string('tag')->lower()->trim()->value();

        return Lead::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->when(in_array($status, Lead::STATUSES, true), fn (Builder $q) => $q->where('status', $status))
            ->when($status === 'subscribed', fn (Builder $q) => $q->subscribed())
            ->when($tag !== '', fn (Builder $q) => $q->whereJsonContains('tags', $tag));
    }
}
