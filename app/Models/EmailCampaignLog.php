<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One recipient of one campaign: delivery status, and what they did with the email. */
class EmailCampaignLog extends Model
{
    protected $fillable = [
        'campaign_id', 'user_id', 'email', 'name', 'token', 'status', 'error', 'sent_at',
        'opened_at', 'open_count', 'clicked_at', 'click_count', 'unsubscribed_at',
    ];

    protected $casts = [
        'sent_at'         => 'datetime',
        'opened_at'       => 'datetime',
        'clicked_at'      => 'datetime',
        'unsubscribed_at' => 'datetime',
    ];

    public function campaign()
    {
        return $this->belongsTo(EmailCampaign::class, 'campaign_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** What the admin sees in the recipients table. */
    public function stage(): array
    {
        return match (true) {
            $this->unsubscribed_at !== null => ['Unsubscribed', 'bg-gray-200 text-gray-700'],
            $this->status === 'failed'      => ['Not delivered', 'bg-red-100 text-red-700'],
            $this->clicked_at !== null      => ['Clicked', 'bg-emerald-100 text-emerald-700'],
            $this->opened_at !== null       => ['Opened', 'bg-sky-100 text-sky-700'],
            $this->status === 'sent'        => ['Delivered', 'bg-green-100 text-green-700'],
            default                         => ['Waiting', 'bg-amber-100 text-amber-700'],
        };
    }
}
