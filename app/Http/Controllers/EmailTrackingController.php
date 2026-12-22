<?php

namespace App\Http\Controllers;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignClick;
use App\Models\EmailCampaignLog;
use App\Models\EmailSuppression;
use App\Models\NewsletterSubscriber;
use App\Models\NotificationPreference;
use App\Services\EmailCampaigns\CampaignMessage;
use Illuminate\Http\Request;

/**
 * The public side of campaign emails: the open pixel, the click forwarder and unsubscribe.
 * Nothing here may ever fail loudly — a broken pixel or link in someone's inbox looks like spam.
 */
class EmailTrackingController extends Controller
{
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function open(string $token)
    {
        if ($log = $this->log($token)) {
            $first = $log->opened_at === null;
            $log->forceFill(['opened_at' => $log->opened_at ?? now(), 'open_count' => min(65000, $log->open_count + 1)])->save();
            if ($first) {
                EmailCampaign::whereKey($log->campaign_id)->increment('opened_count');
            }
        }

        return response(base64_decode(self::GIF), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function click(Request $request, string $token, string $sig)
    {
        $raw = (string) $request->query('u', '');
        $url = base64_decode(strtr($raw, '-_', '+/'), true);
        if ($url === false || !preg_match('#^https?://#i', $url) || !hash_equals(CampaignMessage::sign($token, $url), $sig)) {
            return redirect()->route('home');
        }

        if ($log = $this->log($token)) {
            $first = $log->clicked_at === null;
            // a click is also proof it was opened (images may be blocked)
            $firstOpen = $log->opened_at === null;
            $log->forceFill([
                'clicked_at' => $log->clicked_at ?? now(), 'click_count' => min(65000, $log->click_count + 1),
                'opened_at' => $log->opened_at ?? now(), 'open_count' => max(1, $log->open_count),
            ])->save();
            if ($first) {
                EmailCampaign::whereKey($log->campaign_id)->increment('clicked_count');
            }
            if ($firstOpen) {
                EmailCampaign::whereKey($log->campaign_id)->increment('opened_count');
            }
            EmailCampaignClick::create(['campaign_id' => $log->campaign_id, 'log_id' => $log->id, 'url' => mb_substr($url, 0, 1000), 'label' => CampaignMessage::label($url)]);
        }

        return redirect()->away($url);
    }

    /** Confirmation page (link scanners open links: a GET must never unsubscribe by itself). */
    public function unsubscribeForm(string $token)
    {
        $log = $this->log($token);

        return view('emails.campaign-unsubscribe', ['token' => $token, 'email' => $log?->email, 'done' => $log?->unsubscribed_at !== null]);
    }

    /** The button on that page, and the mail apps' one-click unsubscribe (RFC 8058 POST). */
    public function unsubscribe(string $token)
    {
        $log = $this->log($token);
        if ($log && $log->unsubscribed_at === null) {
            $log->forceFill(['unsubscribed_at' => now()])->save();
            EmailCampaign::whereKey($log->campaign_id)->increment('unsubscribed_count');
            EmailSuppression::add($log->email, 'unsubscribed', null, $log->campaign_id);
            if ($log->user_id) {
                NotificationPreference::forUser($log->user_id)->update(['email_promo' => false]);
            }
            NewsletterSubscriber::where('email', $log->email)->update(['is_active' => false, 'unsubscribed_at' => now()]);
        }

        // Gmail / Apple Mail / Yahoo one-click: a POST whose body is "List-Unsubscribe=One-Click"
        if (request()->input('List-Unsubscribe') === 'One-Click' || request()->expectsJson()) {
            return response()->noContent();
        }

        return view('emails.campaign-unsubscribe', ['token' => $token, 'email' => $log?->email, 'done' => true]);
    }

    private function log(string $token): ?EmailCampaignLog
    {
        return strlen($token) === 32 ? EmailCampaignLog::where('token', $token)->first() : null;
    }
}
