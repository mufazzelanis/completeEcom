<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Addresses no campaign may email again: they unsubscribed, the address bounced, they
 * reported spam, or the admin blocked it. Mailing these anyway is what gets a domain onto
 * spam lists, so every campaign skips them.
 */
class EmailSuppression extends Model
{
    public const REASONS = ['unsubscribed' => 'Unsubscribed', 'bounced' => 'Bounced', 'complained' => 'Reported spam', 'manual' => 'Blocked by admin'];

    protected $fillable = ['email', 'reason', 'note', 'campaign_id'];

    public static function add(string $email, string $reason, ?string $note = null, ?int $campaignId = null): self
    {
        return static::updateOrCreate(['email' => strtolower(trim($email))], ['reason' => $reason, 'note' => $note, 'campaign_id' => $campaignId]);
    }

    public static function has(string $email): bool
    {
        return static::where('email', strtolower(trim($email)))->exists();
    }
}
