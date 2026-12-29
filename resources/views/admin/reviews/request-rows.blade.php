@forelse ($requests as $request)
    <div class="admin-review" style="align-items:center">
        <div style="flex:1 1 200px;min-width:0"><strong style="font-size:14px">{{ $request->name ?: 'Name unknown' }}</strong><div class="review-meta" style="overflow-wrap:anywhere">{{ $request->product->title }} · {{ $request->email ?? 'WhatsApp only' }}</div></div>
        <div class="review-meta" style="flex:1 1 170px;margin:0">{{ collect([
            $request->sent_count ? $request->sent_count.' '.Str::plural('email', $request->sent_count).' sent' : null,
            $request->status === 'active' && $request->email && $request->next_send_at ? 'next '.($request->next_send_at->isPast() ? 'now' : $request->next_send_at->format('d M')) : null,
            $request->whatsapp_opened_at ? 'WhatsApp opened '.$request->whatsapp_opened_at->format('d M') : null,
            $request->stop_reason,
        ])->filter()->implode(' · ') }}</div>
        <x-pill :tone="['active' => 'wait', 'reviewed' => 'ok', 'stopped' => 'bad'][$request->status] ?? 'info'">{{ \App\Models\ReviewRequest::STATUSES[$request->status] }}</x-pill>
        <div style="display:flex;gap:7px;flex-wrap:wrap">
            @if ($request->phone && in_array($request->status, ['active', 'done'], true))<form method="POST" target="_blank" action="{{ route('admin.review-requests.whatsapp', $request) }}">@csrf<button class="btn btn-dark btn-sm">Open WhatsApp</button></form>@endif
            @if (in_array($request->status, ['draft', 'active'], true))<form method="POST" action="{{ route('admin.review-requests.stop', $request) }}">@csrf<button class="btn btn-outline btn-sm">{{ $request->status === 'draft' ? 'Take off' : 'Stop' }}</button></form>@endif
        </div>
    </div>
@empty
    <p style="padding:32px 18px;text-align:center;color:var(--muted);font-size:14px">Nobody here yet.</p>
@endforelse
