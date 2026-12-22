<?php

namespace App\Services;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignLog;
use App\Models\EmailSuppression;
use App\Services\EmailCampaigns\CampaignMailer;
use App\Services\EmailCampaigns\CampaignMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends a campaign in small batches (the scheduler runs processBatch every minute), so a
 * thousand-address campaign goes out at the campaign's speed instead of one burst that SMTP
 * limits and spam filters punish. Every address gets its own row: waiting → sent, or "not
 * delivered" with the exact reason (bad address, a domain that takes no mail, the mail server's
 * own error, suppressed…).
 */
class EmailCampaignSender
{
    /** Make one waiting row per recipient and mark the campaign as sending. */
    public static function startSending(EmailCampaign $campaign): void
    {
        $recipients = $campaign->resolveRecipients();
        $now = now();

        $recipients->chunk(500, true)->each(function ($chunk) use ($campaign, $now) {
            $rows = $chunk->map(fn ($r, $email) => [
                'campaign_id' => $campaign->id, 'user_id' => $r['user_id'], 'email' => $email,
                'name' => $r['name'] ? Str::limit($r['name'], 250, '') : null, 'token' => Str::random(32),
                'status' => 'pending', 'sent_at' => null, 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all();
            // the (campaign, email) unique key makes a second start harmless: nobody is queued twice
            EmailCampaignLog::insertOrIgnore($rows);
        });

        $campaign->update([
            'status' => 'sending',
            'recipient_count' => $campaign->logs()->count(),
            'scheduled_at' => $campaign->scheduled_at ?? $now,
        ]);
    }

    public static function processBatch(EmailCampaign $campaign, ?int $batchSize = null): void
    {
        if ($campaign->status !== 'sending') {
            return; // paused (or finished) since the scheduler picked it up
        }
        // A batch killed half-way (the database went away, a timeout) leaves its claimed rows on
        // "sending" for ever, and the campaign would never finish: put them back in the queue.
        $campaign->logs()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'pending', 'updated_at' => now()]);

        $pace = self::pace($campaign);
        // an explicit batch size replaces the speed, never the account's hourly / daily limit
        $batchSize = $batchSize === null ? $pace['allowed'] : min($batchSize, $pace['room'] ?? PHP_INT_MAX);

        // Claimed atomically (pending -> sending) before any email actually goes out, so a
        // manual re-run or a slow batch spilling into the next tick never re-sends a row.
        $ids = $batchSize > 0 ? $campaign->logs()->where('status', 'pending')->orderBy('id')->take($batchSize)->pluck('id') : collect();
        if ($ids->isNotEmpty()) {
            EmailCampaignLog::whereIn('id', $ids)->where('status', 'pending')->update(['status' => 'sending']);
            $logs = EmailCampaignLog::whereIn('id', $ids)->where('status', 'sending')->get();

            $message = new CampaignMessage($campaign);
            $suppressed = EmailSuppression::whereIn('email', $logs->pluck('email'))->pluck('reason', 'email');
            [$sent, $failed] = [0, 0];

            foreach ($logs as $log) {
                $problem = isset($suppressed[$log->email])
                    ? 'Skipped — on the do-not-email list (' . (EmailSuppression::REASONS[$suppressed[$log->email]] ?? $suppressed[$log->email]) . ')'
                    : self::addressProblem($log->email);
                if ($problem) {
                    $log->update(['status' => 'failed', 'error' => $problem, 'sent_at' => now()]);
                    $failed++;
                    continue;
                }

                try {
                    self::deliver($campaign, $message, $log->email, $log->name ?? $log->user?->name, $log->token);
                    $log->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                    $sent++;
                } catch (\Throwable $e) {
                    $log->update(['status' => 'failed', 'error' => self::readableError($e), 'sent_at' => now()]);
                    $failed++;
                }
            }

            $campaign->increment('sent_count', $sent);
            $campaign->increment('failed_count', $failed);
        }

        if (!$campaign->logs()->whereIn('status', ['pending', 'sending'])->exists()) {
            $campaign->update(['status' => 'sent', 'sent_at' => $campaign->sent_at ?? now()]);
        }
    }

    /**
     * How fast this campaign may go right now, and when the next email and the last one go out.
     *
     * Hourly and daily caps belong to the sending account (the host's 50 an hour, Brevo's 300 a
     * day), so they count every campaign's mail together: two campaigns at once still stay under.
     *
     * @return array{allowed: int, room: ?int, per_minute: int, hour_used: int, hour_cap: ?int, day_used: int, day_cap: ?int,
     *               waiting_for: ?string, next_at: ?\Carbon\CarbonInterface, finish_at: ?\Carbon\CarbonInterface, remaining: int}
     */
    public static function pace(EmailCampaign $campaign): array
    {
        $now = now();
        $perMinute = max(1, min(200, (int) ($campaign->per_minute ?: 30)));
        $hourCap = collect([$campaign->per_hour, CampaignMailer::hourlyCap()])->filter()->min();
        $dayCap = CampaignMailer::dailyCap();
        $sent = fn ($since) => EmailCampaignLog::where('status', 'sent')->where('sent_at', '>=', $since);
        $hourUsed = $hourCap ? $sent($now->copy()->subHour())->count() : 0;
        $dayUsed = $dayCap ? $sent($now->copy()->subDay())->count() : 0;

        $room = null; // what the caps still allow (null = no cap)
        $waitingFor = null;
        $freeAt = null;
        if ($hourCap && $hourUsed >= $hourCap) {
            $room = 0;
            $waitingFor = 'hour';
            // a slot frees when the oldest email of the last hour turns an hour old
            $freeAt = $sent($now->copy()->subHour())->orderBy('sent_at')->value('sent_at')?->copy()->addHour();
        } elseif ($hourCap) {
            $room = $hourCap - $hourUsed;
        }
        if ($dayCap && $dayUsed >= $dayCap) {
            $room = 0;
            $waitingFor = 'day';
            $freeAt = $sent($now->copy()->subDay())->orderBy('sent_at')->value('sent_at')?->copy()->addDay();
        } elseif ($dayCap) {
            $room = min($room ?? PHP_INT_MAX, $dayCap - $dayUsed);
        }
        $allowed = min($perMinute, $room ?? PHP_INT_MAX);

        $remaining = $campaign->exists ? $campaign->logs()->whereIn('status', ['pending', 'sending'])->count() : 0;
        $nextAt = null;
        $finishAt = null;
        if ($campaign->status === 'sending' && $remaining > 0) {
            // the scheduler runs on every minute, so nothing goes before the next one
            $tick = $now->copy()->addMinute()->startOfMinute();
            $nextAt = $freeAt && $freeAt->gt($tick) ? $freeAt->copy()->addMinute()->startOfMinute() : $tick;

            $perHour = min($perMinute * 60, $hourCap ?? PHP_INT_MAX);
            $minutes = $remaining / max(1, $perHour) * 60;
            if ($dayCap && $remaining > $dayCap - $dayUsed) {
                $minutes = max($minutes, ceil(($remaining - max(0, $dayCap - $dayUsed)) / $dayCap) * 1440);
            }
            $finishAt = $nextAt->copy()->addMinutes((int) ceil(max(0, $minutes - 1)));
        }

        return [
            'allowed' => max(0, $allowed), 'room' => $room === null ? null : max(0, $room), 'per_minute' => $perMinute,
            'hour_used' => $hourUsed, 'hour_cap' => $hourCap, 'day_used' => $dayUsed, 'day_cap' => $dayCap,
            'waiting_for' => $waitingFor, 'next_at' => $nextAt, 'finish_at' => $finishAt, 'remaining' => $remaining,
        ];
    }

    /** Put every "not delivered" row (except suppressed / bad addresses) back in the queue. */
    public static function retryFailed(EmailCampaign $campaign): int
    {
        $rows = $campaign->logs()->where('status', 'failed')
            ->where(fn ($q) => $q->whereNull('error')->orWhere(fn ($w) => $w->where('error', 'not like', 'Skipped%')->where('error', 'not like', 'Invalid address%')->where('error', 'not like', 'The domain%')));
        $count = $rows->update(['status' => 'pending', 'error' => null, 'sent_at' => null]);
        if ($count > 0) {
            $campaign->decrement('failed_count', min($count, $campaign->failed_count));
            $campaign->update(['status' => 'sending', 'sent_at' => null]);
        }

        return $count;
    }

    /**
     * Send one campaign email. Used for the real send and for test emails ($token 'test').
     * Headers: List-Unsubscribe (+ one-click), which Gmail and Yahoo require from bulk senders
     * and which shows their own "Unsubscribe" button instead of the "Report spam" one.
     */
    public static function deliver(EmailCampaign $campaign, CampaignMessage $message, string $email, ?string $name, string $token, ?string $subjectPrefix = null): void
    {
        $built = $message->build($email, $name, $token, $token !== 'test');
        $fromEmail = $campaign->from_email ?: config('mail.from.address');
        $fromName = $campaign->from_name ?: config('mail.from.name');
        $replyTo = $campaign->reply_to ?: setting('mail_reply_to') ?: null;
        $subject = ($subjectPrefix ?? '') . $message->subject($email, $name);

        CampaignMailer::mailer()->html($built['html'], function ($m) use ($email, $name, $fromEmail, $fromName, $replyTo, $subject, $built, $campaign) {
            $m->to($email, $name ?: null)->subject($subject)->from($fromEmail, $fromName);
            $m->getSymfonyMessage()->html(self::embedOwnImages($m, $built['html']));
            if ($replyTo) {
                $m->replyTo($replyTo);
            }
            $symfony = $m->getSymfonyMessage();
            $symfony->text($built['text']);
            $headers = $symfony->getHeaders();
            $headers->addTextHeader('List-Unsubscribe', '<' . $built['unsubscribe'] . '>, <mailto:' . $fromEmail . '?subject=unsubscribe>');
            $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            $headers->addTextHeader('X-Campaign-ID', (string) ($campaign->id ?? 'test'));
        });
    }

    /**
     * Put the shop's own pictures (logo, WhatsApp icon, product photos) inside the email instead
     * of linking them. The live host answers anything that isn't a browser with a "One moment,
     * please…" bot check, so Outlook, Yahoo and Apple Mail got a broken image; embedded, every
     * mail app shows them with nothing to download. Big files stay linked to keep mail small.
     */
    public static function embedOwnImages($message, string $html): string
    {
        $base = preg_quote(\App\Services\EmailCampaigns\SiteUrl::base(), '~');
        $budget = 1_500_000; // bytes of pictures per email, at most
        $done = [];

        return preg_replace_callback('~(<img\b[^>]*?\bsrc=")(' . $base . '/([^"?#]+))(")~i', function ($m) use ($message, &$budget, &$done) {
            $url = html_entity_decode($m[2]);
            if (isset($done[$url])) {
                return $m[1] . $done[$url] . $m[4];
            }
            $rel = rawurldecode($m[3]);
            $file = str_starts_with($rel, 'storage/') ? storage_path('app/public/' . substr($rel, 8)) : public_path($rel);
            $real = realpath($file);
            $roots = array_filter([realpath(storage_path('app/public')), realpath(public_path())]);
            $inside = $real && collect($roots)->contains(fn ($r) => str_starts_with($real, $r . DIRECTORY_SEPARATOR));
            if (!$inside || !preg_match('~\.(png|jpe?g|gif|webp)$~i', $real) || ($size = filesize($real)) > 400_000 || $size > $budget) {
                return $m[0]; // not ours, not a picture, or too big: leave the link
            }
            $budget -= $size;

            return $m[1] . ($done[$url] = $message->embed($real)) . $m[4];
        }, $html) ?? $html;
    }

    /** Why an address can't take mail — checked before sending, so it never costs a bounce. */
    public static function addressProblem(string $email): ?string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Invalid address';
        }
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        $accepts = Cache::remember('mx-ok:' . $domain, now()->addDay(), function () use ($domain) {
            if (str_ends_with($domain, '.invalid')) {
                return false; // reserved never-real domain (RFC 2606)
            }
            if (app()->runningUnitTests()) {
                return true; // tests never touch real DNS
            }

            return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A');
        });

        return $accepts ? null : 'The domain "' . $domain . '" does not receive email (no mail server) — address probably mistyped';
    }

    /** The mail server's error, shortened, with the usual suspects explained. */
    public static function readableError(\Throwable $e): string
    {
        $msg = trim(preg_replace('/\s+/', ' ', $e->getMessage()));
        $hint = match (true) {
            (bool) preg_match('/\b5\.1\.1\b|user unknown|no such user|does not exist|mailbox unavailable|recipient (address )?rejected/i', $msg) => 'The mailbox does not exist. ',
            (bool) preg_match('/\b5\.2\.2\b|quota|mailbox full/i', $msg) => 'The mailbox is full. ',
            (bool) preg_match('/authenticat|535|username and password/i', $msg) => 'Your mail server rejected the login — check Settings → Email (SMTP). ',
            (bool) preg_match('/rate|too many|limit|421|4\.7\.0|451/i', $msg) => 'Your mail server is limiting how fast you send — choose a slower speed and use "Retry". ',
            (bool) preg_match('/spam|blocked|blacklist|policy|5\.7\.1/i', $msg) => 'Rejected as spam/policy — check the Deliverability panel (SPF, DKIM, DMARC). ',
            (bool) preg_match('/connection|timed out|could not be established|getaddrinfo/i', $msg) => 'Could not reach your mail server — check Settings → Email (SMTP). ',
            default => '',
        };

        return Str::limit($hint . $msg, 490);
    }
}
