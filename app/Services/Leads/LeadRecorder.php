<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\ServiceRequest;
use App\Models\User;

/**
 * Keeps one lead per email address, whether they came from the offer form,
 * an account, an enquiry or a checkout.
 */
class LeadRecorder
{
    /**
     * @param  array<string, int|string|null>  $source  columns from TrafficSource::attributes()
     */
    public function record(string $email, string $origin, ?string $name = null, ?User $user = null, array $source = []): Lead
    {
        $lead = Lead::firstOrCreate(['email' => Lead::normalizeEmail($email)], ['origin' => $origin, 'name' => $name] + $source);

        $lead->fill(['last_activity_at' => now()]);
        $lead->name ??= $name;
        $lead->user_id ??= $user?->id;

        return $this->refresh($lead);
    }

    /** Lead records are a by-product: a failure here must never stop a sign-up or a sale. */
    public function recordSafely(string $email, string $origin, ?string $name = null, ?User $user = null, array $source = []): void
    {
        rescue(fn () => $this->record($email, $origin, $name, $user, $source));
    }

    public function refresh(Lead $lead): Lead
    {
        $lead->unsetRelation('user');

        if ($lead->user?->orders()->where('status', 'paid')->exists()) {
            $lead->status = 'customer';
        }

        $lead->score = $lead->calculateScore();
        $lead->save();

        return $lead;
    }

    /** Adds customers and enquiries from before leads existed. Returns how many were new. */
    public function importExisting(): int
    {
        $before = Lead::count();
        $columns = ['visit_id', 'traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content'];

        ServiceRequest::whereNotNull('contact_email')->lazyById()->each(function (ServiceRequest $request) use ($columns): void {
            $this->import($request->contact_email, 'enquiry', $request->contact_name, null, $request->only($columns), $request);
        });
        User::where('role', 'customer')->lazyById()->each(function (User $user) use ($columns): void {
            $this->import($user->email, 'signup', $user->name, $user, $user->only($columns), $user);
        });

        return Lead::count() - $before;
    }

    /**
     * @param  array<string, int|string|null>  $source
     */
    private function import(string $email, string $origin, ?string $name, ?User $user, array $source, User|ServiceRequest $record): void
    {
        $lead = Lead::firstOrNew(['email' => Lead::normalizeEmail($email)], ['origin' => $origin, 'name' => $name] + $source);

        if (! $lead->exists) {
            $lead->created_at = $record->created_at;
            $lead->last_activity_at = $record->created_at;
        }

        $lead->user_id ??= $user?->id;
        $this->refresh($lead);
    }
}
