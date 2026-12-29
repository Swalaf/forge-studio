<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message to one person. The site never sends it: once approved, the admin
 * opens it in their own email and sends it from there.
 */
class OutreachMessage extends Model
{
    protected $fillable = ['kind', 'subject', 'body'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(OutreachContact::class, 'outreach_contact_id');
    }

    public function mailtoUrl(): string
    {
        return 'mailto:'.rawurlencode((string) $this->contact->email).'?subject='.rawurlencode($this->subject).'&body='.rawurlencode($this->plainBody());
    }

    public function gmailUrl(): string
    {
        return 'https://mail.google.com/mail/?'.http_build_query(['view' => 'cm', 'fs' => 1, 'to' => $this->contact->email, 'su' => $this->subject, 'body' => $this->plainBody()], encoding_type: PHP_QUERY_RFC3986);
    }

    private function plainBody(): string
    {
        return preg_replace('/\R/', "\r\n", $this->body);
    }
}
