<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One click on a link in a campaign email (for "which link worked": WhatsApp, a product, a button…). */
class EmailCampaignClick extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['campaign_id', 'log_id', 'url', 'label'];
}
