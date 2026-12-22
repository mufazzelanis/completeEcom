<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class EmailCampaign extends Model
{
    /** Recipient groups offered in the admin. */
    public const RECIPIENT_TYPES = [
        'all'           => 'All users',
        'customers'     => 'Customers (placed an order)',
        'new_30d'       => 'New users (last 30 days)',
        'never_ordered' => 'Users who never ordered',
        'subscribers'   => 'Newsletter subscribers',
        'everyone'      => 'All users + newsletter subscribers',
        'custom'        => 'My own list (paste emails)',
    ];

    /**
     * Sending speeds. 'h…' = emails an hour, counted across all campaigns together (for hosts with
     * an hourly cap — that cap also covers order and OTP emails, so leave room); 'm…' = a minute.
     */
    public const SPEEDS = [
        'h20'  => 'Very safe — 20 / hour (shared hosting, busy shop)',
        'h40'  => 'Shared hosting — 40 / hour (Namecheap Stellar: limit 50)',
        'h150' => 'Shared hosting — 150 / hour (Stellar Plus: limit 200)',
        'h400' => 'Shared hosting — 400 / hour (limit 500)',
        'm10'  => 'Fast — 10 / minute (600 / hour)',
        'm30'  => 'Faster — 30 / minute (dedicated email service)',
        'm60'  => 'Very fast — 60 / minute (dedicated email service)',
        'm120' => 'Fastest — 120 / minute (dedicated email service)',
    ];

    /** The speed for new campaigns: safe on this shop's host (Namecheap Stellar, 50 an hour). */
    public const DEFAULT_SPEED = 'h40';

    protected $fillable = [
        'name', 'subject', 'preheader', 'content', 'design',
        'from_name', 'from_email', 'reply_to', 'recipient_type', 'custom_emails', 'per_minute', 'per_hour',
        'status', 'recipient_count', 'sent_count', 'failed_count',
        'opened_count', 'clicked_count', 'unsubscribed_count',
        'scheduled_at', 'sent_at',
    ];

    protected $casts = [
        'design'       => 'array',
        'scheduled_at' => 'datetime',
        'sent_at'      => 'datetime',
    ];

    public function logs()
    {
        return $this->hasMany(EmailCampaignLog::class, 'campaign_id');
    }

    public function clicks()
    {
        return $this->hasMany(EmailCampaignClick::class, 'campaign_id');
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'sent'      => 'bg-green-100 text-green-700',
            'sending'   => 'bg-blue-100 text-blue-700',
            'paused'    => 'bg-amber-100 text-amber-700',
            'scheduled' => 'bg-purple-100 text-purple-700',
            'failed'    => 'bg-red-100 text-red-700',
            default     => 'bg-gray-100 text-gray-600',
        };
    }

    public function recipientLabel(): string
    {
        return self::RECIPIENT_TYPES[$this->recipient_type] ?? self::RECIPIENT_TYPES['all'];
    }

    public function speedKey(): string
    {
        return $this->per_hour ? 'h' . $this->per_hour : 'm' . ($this->per_minute ?: 30);
    }

    /** [per_minute, per_hour] columns for a SPEEDS key. */
    public static function speedColumns(string $key): array
    {
        $n = (int) substr($key, 1);

        return $key[0] === 'h' ? ['per_minute' => max(1, (int) ceil($n / 60)), 'per_hour' => $n] : ['per_minute' => $n, 'per_hour' => null];
    }

    public function speedLabel(): string
    {
        return $this->per_hour ? $this->per_hour . ' / hour' : ($this->per_minute ?: 30) . ' / minute';
    }

    /** Roughly how long sending $count emails takes, e.g. "about 3 h 20 min". */
    public function sendingTime(?int $count = null): string
    {
        $count ??= (int) $this->recipient_count;
        $perHour = $this->per_hour ?: ($this->per_minute ?: 30) * 60;
        $minutes = max(1, (int) ceil($count / $perHour * 60));

        return 'about ' . ($minutes >= 60 ? intdiv($minutes, 60) . ' h' . ($minutes % 60 ? ' ' . ($minutes % 60) . ' min' : '') : $minutes . ' min');
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'scheduled'], true);
    }

    /** Percent of delivered emails, for the stats cards. */
    public function rate(int $count): float
    {
        return $this->sent_count > 0 ? round($count / $this->sent_count * 100, 1) : 0.0;
    }

    /** The addresses in "My own list": one per line / comma, lower-cased, valid, no duplicates. */
    public static function parseEmailList(?string $raw): Collection
    {
        return collect(preg_split('/[\s,;]+/', (string) $raw))
            ->map(fn ($e) => strtolower(trim($e, " \t\n\r\0\x0B<>\"'")))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()->values();
    }

    /**
     * Who gets this campaign: [email => ['user_id' => ?int, 'name' => ?string]], already without
     * users who switched promotional emails off and without anything on the suppression list.
     */
    public function resolveRecipients(): Collection
    {
        $optedOut = NotificationPreference::where('email_promo', false)->pluck('user_id');
        $users = fn ($q) => $q->where('is_active', true)->whereNotIn('id', $optedOut)
            ->whereNotNull('email')->where('email', '!=', '') // phone-only accounts have no address
            ->get(['id', 'name', 'email'])
            ->map(fn ($u) => ['email' => strtolower($u->email), 'user_id' => $u->id, 'name' => $u->name]);
        $subscribers = fn () => NewsletterSubscriber::where('is_active', true)->where('is_spam', false)
            ->pluck('email')->map(fn ($e) => ['email' => strtolower($e), 'user_id' => null, 'name' => null]);

        $list = match ($this->recipient_type) {
            'customers'     => $users(User::whereHas('orders')),
            'new_30d'       => $users(User::where('created_at', '>=', now()->subDays(30))),
            'never_ordered' => $users(User::doesntHave('orders')),
            'subscribers'   => $subscribers(),
            'everyone'      => $users(User::query())->concat($subscribers()),
            'custom'        => $this->customRecipients(),
            default         => $users(User::query()),
        };

        $suppressed = EmailSuppression::pluck('email')->map(fn ($e) => strtolower($e))->flip();

        // users first in 'everyone', so a subscriber who also has an account keeps their name
        return $list->filter(fn ($r) => $r['email'] !== '' && !isset($suppressed[$r['email']]))
            ->unique('email')->keyBy('email')->map(fn ($r) => ['user_id' => $r['user_id'], 'name' => $r['name']]);
    }

    /** A pasted list: an address that belongs to an account keeps that person's name (and their opt-out). */
    private function customRecipients(): Collection
    {
        $emails = self::parseEmailList($this->custom_emails);
        if ($emails->isEmpty()) {
            return collect();
        }
        $accounts = User::whereIn('email', $emails)->get(['id', 'name', 'email'])->keyBy(fn ($u) => strtolower($u->email));
        $optedOut = NotificationPreference::where('email_promo', false)->whereIn('user_id', $accounts->pluck('id'))->pluck('user_id')->flip();

        return $emails->reject(fn ($e) => isset($accounts[$e]) && isset($optedOut[$accounts[$e]->id]))
            ->map(fn ($e) => ['email' => $e, 'user_id' => $accounts[$e]->id ?? null, 'name' => $accounts[$e]->name ?? null]);
    }
}
