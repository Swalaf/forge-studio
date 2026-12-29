<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\AuditLog;
use App\Models\OutreachContact;
use App\Models\OutreachMessage;
use App\Models\Product;
use App\Models\User;
use App\Services\Outreach\PitchWriter;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Creators and websites we would like to work with. Messages are written and
 * approved here, then sent by the admin from their own email.
 */
class OutreachController extends Controller
{
    /** Keeps outreach personal: more than this in a day is a mailing, not a conversation. */
    private const MAX_APPROVED_PER_DAY = 20;

    private const FOLLOW_UP_DAYS = 7;

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(array_keys(OutreachContact::STATUSES))], 'kind' => ['nullable', Rule::in(array_keys(OutreachContact::KINDS))]]);

        return view('admin.outreach', $this->page() + [
            'contacts' => OutreachContact::with('product')->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind))->latest()->paginate(30)->withQueryString(),
            'due' => OutreachContact::where('status', 'contacted')->whereDate('follow_up_on', '<=', today())->orderBy('follow_up_on')->get(),
            'counts' => OutreachContact::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'products' => $this->products(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $contact = OutreachContact::create($this->validated($request));

        return redirect()->route('admin.outreach.show', $contact)->with('status', 'Contact added.');
    }

    public function show(OutreachContact $contact): View
    {
        $partner = $contact->email ? User::where('email', $contact->email)->first() : null;

        return view('admin.outreach-contact', $this->page() + [
            'contact' => $contact->load(['messages', 'backlinks', 'product']),
            'products' => $this->products(),
            'partner' => $partner,
            'earned' => $partner ? (int) AffiliateCommission::where('affiliate_id', $partner->id)->where('status', '!=', 'reversed')->sum('amount_cents') : 0,
        ]);
    }

    public function update(Request $request, OutreachContact $contact): RedirectResponse
    {
        $contact->update($this->validated($request, $contact) + $request->validate([
            'status' => ['required', Rule::in(array_keys(OutreachContact::STATUSES))],
            'follow_up_on' => ['nullable', 'date'],
        ]));

        return back()->with('status', 'Saved.');
    }

    public function destroy(OutreachContact $contact): RedirectResponse
    {
        // Keep people who asked us to stop, so nobody adds and writes to them again.
        if ($contact->status === 'do_not_contact') {
            return back()->withErrors(['status' => 'Keep this one. It stops you from writing to them again by mistake.']);
        }
        $contact->delete();

        return redirect()->route('admin.outreach.index')->with('status', 'Deleted.');
    }

    public function draft(OutreachContact $contact, PitchWriter $writer): RedirectResponse
    {
        $kind = $contact->load(['messages', 'product'])->nextMessageKind();

        if (! $kind) {
            return back()->withErrors(['message' => 'There is nothing more to send to this person. Everyone gets one message and at most one reminder.']);
        }
        $contact->messages()->create(['kind' => $kind] + $writer->write($contact, $kind));

        return back()->with('status', 'Draft ready. Fill in the marked parts, then approve it.');
    }

    public function updateMessage(Request $request, OutreachMessage $message): RedirectResponse
    {
        abort_if($message->sent_at, 409);
        $data = $request->validate(['subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:5000']]);
        // Changed text needs a new approval.
        $message->fill($data)->forceFill(['approved_at' => null, 'approved_by' => null])->save();

        return $request->boolean('approve') ? $this->approve($request, $message) : back()->with('status', 'Draft saved.');
    }

    public function markSent(OutreachMessage $message): RedirectResponse
    {
        abort_unless($message->approved_at && ! $message->sent_at, 409);
        $message->forceFill(['sent_at' => now()])->save();
        $message->contact->update([
            'status' => $message->contact->status === 'found' ? 'contacted' : $message->contact->status,
            'follow_up_on' => $message->kind === 'pitch' ? today()->addDays(self::FOLLOW_UP_DAYS) : null,
        ]);
        AuditLog::record('outreach.sent', $message->contact, ['kind' => $message->kind]);

        return back()->with('status', 'Marked as sent.');
    }

    private function approve(Request $request, OutreachMessage $message): RedirectResponse
    {
        $contact = $message->contact;

        $problem = match (true) {
            in_array($contact->status, ['declined', 'do_not_contact'], true) => 'This person does not want to hear from you.',
            ! $contact->email => 'Add their email address first.',
            Str::contains($message->subject.$message->body, PitchWriter::GAP) => 'Fill in every part marked '.PitchWriter::GAP.' …] first. The personal part is why people reply.',
            OutreachMessage::where('approved_at', '>=', today())->count() >= self::MAX_APPROVED_PER_DAY => 'You have approved '.self::MAX_APPROVED_PER_DAY.' messages today. Continue tomorrow, so your email is not marked as spam.',
            default => null,
        };

        if ($problem) {
            return back()->withErrors(['message' => $problem]);
        }

        $message->forceFill(['approved_at' => now(), 'approved_by' => $request->user()->id])->save();
        AuditLog::record('outreach.approved', $contact, ['kind' => $message->kind]);

        return back()->with('status', 'Approved. Open it in your email to send it.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?OutreachContact $contact = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email'))) ?: null]);

        return $request->validate([
            'kind' => ['required', Rule::in(array_keys(OutreachContact::KINDS))],
            'name' => ['required', 'string', 'max:150'],
            'url' => ['required', 'url:http,https', 'max:300'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('outreach_contacts', 'email')->ignore($contact)],
            'audience' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('listing_type', 'software')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['email.unique' => 'You already have this person in your list.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function page(): array
    {
        return ['dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('outreach')];
    }

    /** @return Collection<int, Product> */
    private function products(): Collection
    {
        return Product::software()->live()->orderBy('title')->get();
    }
}
