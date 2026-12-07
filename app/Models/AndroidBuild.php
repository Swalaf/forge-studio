<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Android app built for one buyer's installation by a GitHub Actions
 * workflow. Only the finished APK is kept (for a few days); the buyer's
 * Firebase file is passed straight to the workflow and never stored.
 */
class AndroidBuild extends Model
{
    use HasUuids;

    public const QUEUED = 'queued';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    protected $fillable = [
        'license_id', 'license_activation_id', 'product_id', 'domain', 'server_url', 'app_name',
        'status', 'failure_reason', 'apk_path', 'apk_bytes', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'apk_bytes' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function activation(): BelongsTo
    {
        return $this->belongsTo(LicenseActivation::class, 'license_activation_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isQueued(): bool
    {
        return $this->status === self::QUEUED;
    }

    /**
     * A queued build the workflow never reported back on within the timeout.
     */
    public function hasTimedOut(): bool
    {
        return $this->isQueued()
            && $this->created_at->lt(now()->subMinutes((int) config('android_builds.timeout_minutes', 45)));
    }

    public function markFailed(string $reason): void
    {
        $this->update(['status' => self::FAILED, 'failure_reason' => mb_substr($reason, 0, 250), 'completed_at' => now()]);
    }

    /**
     * Bearer token the build workflow sends back with the finished APK.
     */
    public function callbackToken(): string
    {
        return hash_hmac('sha256', $this->id, (string) config('android_builds.callback_secret'));
    }
}
