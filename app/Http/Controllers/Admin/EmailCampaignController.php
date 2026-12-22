<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailCampaign;
use App\Models\EmailCampaignClick;
use App\Models\EmailCampaignLog;
use App\Models\EmailSuppression;
use App\Services\AuditLogger;
use App\Services\EmailCampaignSender;
use App\Services\EmailCampaigns\CampaignMailer;
use App\Services\EmailCampaigns\CampaignMessage;
use App\Services\EmailCampaigns\Deliverability;
use App\Services\EmailCampaigns\EmailDesign;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailCampaignController extends Controller
{
    public function index()
    {
        $campaigns = EmailCampaign::latest()->paginate(15);

        $stats = [
            'total'       => EmailCampaign::count(),
            'sent'        => EmailCampaign::where('status', 'sent')->count(),
            'draft'       => EmailCampaign::where('status', 'draft')->count(),
            'scheduled'   => EmailCampaign::where('status', 'scheduled')->count(),
            'emails_sent' => EmailCampaignLog::where('status', 'sent')->count(),
            'opened'      => EmailCampaignLog::where('status', 'sent')->whereNotNull('opened_at')->count(),
            'clicked'     => EmailCampaignLog::where('status', 'sent')->whereNotNull('clicked_at')->count(),
            'suppressed'  => EmailSuppression::count(),
        ];

        return view('admin.email-campaigns.index', compact('campaigns', 'stats'));
    }

    public function create(Request $request)
    {
        $templates = EmailDesign::templates();
        $start = $templates[$request->query('template', '')] ?? null;
        $campaign = new EmailCampaign([
            'recipient_type' => 'customers', ...EmailCampaign::speedColumns(EmailCampaign::DEFAULT_SPEED),
            'from_name' => config('mail.from.name'), 'from_email' => config('mail.from.address'),
            'subject' => $start['subject'] ?? '', 'preheader' => $start['preheader'] ?? '',
        ]);
        $campaign->design = $start ? EmailDesign::normalize($start['blocks']) : null;

        $counts = $this->recipientCounts();

        return view('admin.email-campaigns.create', compact('campaign', 'templates', 'counts'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['status'] = $data['scheduled_at'] ? 'scheduled' : 'draft';
        $data['recipient_count'] = (new EmailCampaign($data))->resolveRecipients()->count();

        $campaign = EmailCampaign::create($data);
        AuditLogger::log('email_campaign.created', "Email campaign \"{$campaign->name}\" created", $campaign);

        return redirect()->route('admin.email-campaigns.show', $campaign)->with('success', 'Campaign saved.');
    }

    public function show(Request $request, EmailCampaign $emailCampaign)
    {
        $filter = (string) $request->query('filter', 'all');
        $q = trim((string) $request->query('q', ''));
        $logs = $emailCampaign->logs()
            ->when($filter === 'sent', fn ($w) => $w->where('status', 'sent'))
            ->when($filter === 'failed', fn ($w) => $w->where('status', 'failed'))
            ->when($filter === 'waiting', fn ($w) => $w->whereIn('status', ['pending', 'sending']))
            ->when($filter === 'opened', fn ($w) => $w->whereNotNull('opened_at'))
            ->when($filter === 'clicked', fn ($w) => $w->whereNotNull('clicked_at'))
            ->when($filter === 'unsubscribed', fn ($w) => $w->whereNotNull('unsubscribed_at'))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))
            ->orderByRaw("FIELD(status, 'failed', 'sending', 'pending', 'sent')")->latest('id')
            ->paginate(50)->withQueryString();

        $counts = [
            'all'          => $emailCampaign->logs()->count(),
            'sent'         => $emailCampaign->logs()->where('status', 'sent')->count(),
            'failed'       => $emailCampaign->logs()->where('status', 'failed')->count(),
            'waiting'      => $emailCampaign->logs()->whereIn('status', ['pending', 'sending'])->count(),
            'opened'       => $emailCampaign->logs()->whereNotNull('opened_at')->count(),
            'clicked'      => $emailCampaign->logs()->whereNotNull('clicked_at')->count(),
            'unsubscribed' => $emailCampaign->logs()->whereNotNull('unsubscribed_at')->count(),
        ];

        // which links were clicked (and by how many people), WhatsApp first
        $links = EmailCampaignClick::where('campaign_id', $emailCampaign->id)
            ->selectRaw('url, label, COUNT(*) as clicks, COUNT(DISTINCT log_id) as people')
            ->groupBy('url', 'label')->orderByRaw("label = 'whatsapp' desc")->orderByDesc('clicks')->limit(20)->get();
        $failedCount = $counts['failed'];
        $reasons = $emailCampaign->logs()->where('status', 'failed')->selectRaw('error, COUNT(*) as n')->groupBy('error')->orderByDesc('n')->limit(6)->get();

        $live = $this->statsPayload($emailCampaign);
        $safety = Deliverability::check($emailCampaign->from_email);

        return view('admin.email-campaigns.show', compact('emailCampaign', 'logs', 'counts', 'filter', 'q', 'links', 'failedCount', 'reasons', 'live', 'safety'));
    }

    /** Live numbers for the show page while it is sending. */
    public function stats(EmailCampaign $emailCampaign)
    {
        return response()->json($this->statsPayload($emailCampaign->fresh()));
    }

    /** Everything the live sending panel shows; also printed into the page so it starts filled. */
    private function statsPayload(EmailCampaign $c): array
    {
        $pace = EmailCampaignSender::pace($c);
        $ms = fn ($t) => $t ? $t->getTimestampMs() : null;
        $now = now();

        $recent = $c->logs()->whereNotNull('sent_at')->orderByDesc('sent_at')->orderByDesc('id')->limit(8)
            ->get(['id', 'email', 'name', 'status', 'error', 'sent_at', 'opened_at', 'clicked_at'])
            ->map(fn ($l) => [
                'id' => $l->id, 'email' => $l->email, 'name' => $l->name, 'status' => $l->status,
                'error' => $l->error ? Str::limit($l->error, 90) : null, 'opened' => $l->opened_at !== null, 'clicked' => $l->clicked_at !== null,
                'at' => site_time($l->sent_at)->format('H:i:s'), 'ts' => $ms($l->sent_at),
            ]);

        // the last hour in 5-minute steps, oldest first
        $buckets = $c->logs()->where('status', 'sent')->where('sent_at', '>=', $now->copy()->subHour())
            ->selectRaw('FLOOR(TIMESTAMPDIFF(SECOND, sent_at, ?) / 300) as b, COUNT(*) as n', [$now->toDateTimeString()])
            ->groupBy('b')->pluck('n', 'b');
        $timeline = collect(range(11, 0))->map(fn ($b) => (int) ($buckets[$b] ?? 0))->values();

        $domains = $c->logs()->selectRaw("LOWER(SUBSTRING_INDEX(email, '@', -1)) as domain, COUNT(*) as total,
                SUM(status = 'sent') as sent, SUM(status = 'failed') as failed, SUM(opened_at IS NOT NULL) as opened")
            ->groupBy('domain')->orderByDesc('total')->limit(6)->get()
            ->map(fn ($d) => ['domain' => $d->domain, 'total' => (int) $d->total, 'sent' => (int) $d->sent, 'failed' => (int) $d->failed, 'opened' => (int) $d->opened]);

        $finishLabel = null;
        if ($pace['finish_at']) {
            $f = site_time($pace['finish_at']);
            $today = site_time($now);
            $finishLabel = ($f->isSameDay($today) ? 'today ' : ($f->isSameDay($today->copy()->addDay()) ? 'tomorrow ' : $f->format('M d') . ', ')) . $f->format('H:i');
        }

        return [
            'status' => $c->status, 'recipients' => $c->recipient_count, 'sent' => $c->sent_count, 'failed' => $c->failed_count,
            'waiting' => $pace['remaining'], 'opened' => $c->opened_count, 'clicked' => $c->clicked_count, 'unsubscribed' => $c->unsubscribed_count,
            'now' => $now->getTimestampMs(), 'start_at' => $c->status === 'scheduled' ? $ms($c->scheduled_at) : null,
            'next_at' => $ms($pace['next_at']), 'finish_at' => $ms($pace['finish_at']), 'finish_label' => $finishLabel,
            'hour_used' => $pace['hour_used'], 'hour_cap' => $pace['hour_cap'], 'day_used' => $pace['day_used'], 'day_cap' => $pace['day_cap'],
            'waiting_for' => $pace['waiting_for'], 'speed' => $c->speedLabel(), 'account' => CampaignMailer::label(),
            'recent' => $recent, 'timeline' => $timeline, 'domains' => $domains,
        ];
    }

    /** The email exactly as recipients get it (for a sent campaign too). */
    public function view(EmailCampaign $emailCampaign)
    {
        $me = auth()->user();
        $built = (new CampaignMessage($emailCampaign))->build($me->email ?: 'customer@example.com', $me->name, 'preview', false);

        return response($built['html'])->header('Content-Security-Policy', "script-src 'none'");
    }

    public function edit(EmailCampaign $emailCampaign)
    {
        abort_unless($emailCampaign->editable(), 403, 'Cannot edit a sent campaign.');
        $templates = EmailDesign::templates();

        return view('admin.email-campaigns.edit', ['campaign' => $emailCampaign, 'emailCampaign' => $emailCampaign, 'templates' => $templates, 'counts' => $this->recipientCounts()]);
    }

    public function update(Request $request, EmailCampaign $emailCampaign)
    {
        abort_unless($emailCampaign->editable(), 403);

        $data = $this->validated($request);
        $data['status'] = $data['scheduled_at'] ? 'scheduled' : 'draft';
        $data['recipient_count'] = (new EmailCampaign($data))->resolveRecipients()->count();
        $emailCampaign->update($data);

        return redirect()->route('admin.email-campaigns.show', $emailCampaign)->with('success', 'Campaign updated.');
    }

    /** Rendered email for the designer's live preview (unsaved form data). */
    public function preview(Request $request)
    {
        $campaign = $this->draftFrom($request);
        $me = auth()->user();
        $built = (new CampaignMessage($campaign))->build($me->email ?: 'customer@example.com', $request->input('preview_name') ?: $me->name, 'preview', false);

        return response()->json([
            'html' => $built['html'],
            'subject' => (new CampaignMessage($campaign))->subject($me->email ?: '', $me->name),
            'text_length' => mb_strlen($built['text']),
            'warnings' => $this->contentWarnings($campaign, $built['html']),
        ]);
    }

    /** Send the current (unsaved) design to up to 5 addresses, marked [TEST]. */
    public function sendTest(Request $request)
    {
        $request->validate(['test_emails' => 'required|string|max:500']);
        $emails = EmailCampaign::parseEmailList($request->input('test_emails'))->take(5);
        if ($emails->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Type at least one valid email address.'], 422);
        }
        $campaign = $this->draftFrom($request);
        $message = new CampaignMessage($campaign);
        $sent = [];
        $errors = [];
        foreach ($emails as $email) {
            try {
                EmailCampaignSender::deliver($campaign, $message, $email, auth()->user()->name, 'test', '[TEST] ');
                $sent[] = $email;
            } catch (\Throwable $e) {
                $errors[] = $email . ': ' . EmailCampaignSender::readableError($e);
            }
        }
        $warn = in_array(config('mail.default'), ['log', 'array'], true) ? ' (Mail driver is "' . config('mail.default') . '" — nothing really leaves the server. Set SMTP in Settings → Email.)' : '';

        return response()->json([
            'ok' => $errors === [],
            'message' => ($sent ? 'Test sent to ' . implode(', ', $sent) . '.' . $warn : '') . ($errors ? ' Failed: ' . implode(' · ', $errors) : ''),
        ], $errors && !$sent ? 422 : 200);
    }

    public function uploadImage(Request $request)
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,gif,webp|max:4096']);
        $path = $request->file('image')->store('email-images', 'public');

        return response()->json(['url' => Storage::disk('public')->url($path)]);
    }

    public function send(Request $request, EmailCampaign $emailCampaign)
    {
        abort_unless($emailCampaign->editable(), 403, 'Campaign already sent.');

        EmailCampaignSender::startSending($emailCampaign);
        $emailCampaign->refresh();
        if ($emailCampaign->recipient_count === 0) {
            $emailCampaign->update(['status' => 'draft']);

            return back()->with('error', 'Nobody to send to — the recipient group is empty (or everyone in it unsubscribed).');
        }
        EmailCampaignSender::processBatch($emailCampaign);
        $emailCampaign->refresh();

        AuditLogger::log('email_campaign.sent', "Campaign \"{$emailCampaign->name}\" started sending to {$emailCampaign->recipient_count} recipients", $emailCampaign);

        if ($emailCampaign->status === 'sent') {
            return back()->with('success', "Campaign sent! {$emailCampaign->sent_count} delivered, {$emailCampaign->failed_count} not delivered.");
        }

        return back()->with('success', "Sending started — {$emailCampaign->sent_count} of {$emailCampaign->recipient_count} sent so far. The rest go out automatically at {$emailCampaign->speedLabel()} ({$emailCampaign->sendingTime()} in all); you can close this page.");
    }

    public function pause(EmailCampaign $emailCampaign)
    {
        abort_unless($emailCampaign->status === 'sending', 403);
        $emailCampaign->update(['status' => 'paused']);
        // rows claimed by a batch that was cut short go back in the queue
        $emailCampaign->logs()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(5))->update(['status' => 'pending']);

        return back()->with('success', 'Paused. Nothing more is sent until you press Resume.');
    }

    public function resume(EmailCampaign $emailCampaign)
    {
        abort_unless($emailCampaign->status === 'paused', 403);
        $emailCampaign->update(['status' => 'sending']);

        return back()->with('success', 'Resumed — sending continues within a minute.');
    }

    public function retry(EmailCampaign $emailCampaign)
    {
        abort_unless(in_array($emailCampaign->status, ['sent', 'sending', 'paused'], true), 403);
        $n = EmailCampaignSender::retryFailed($emailCampaign);

        return back()->with($n ? 'success' : 'error', $n
            ? "{$n} address(es) put back in the queue — they are tried again within a minute."
            : 'Nothing to retry: the remaining failures are bad addresses or people who must not be emailed.');
    }

    public function duplicate(EmailCampaign $emailCampaign)
    {
        $copy = $emailCampaign->replicate(['status', 'recipient_count', 'sent_count', 'failed_count', 'opened_count', 'clicked_count', 'unsubscribed_count', 'scheduled_at', 'sent_at']);
        $copy->name = $emailCampaign->name . ' (copy)';
        $copy->status = 'draft';
        $copy->save();

        return redirect()->route('admin.email-campaigns.edit', $copy)->with('success', 'Copied — change what you need and send.');
    }

    public function destroy(EmailCampaign $emailCampaign)
    {
        AuditLogger::log('email_campaign.deleted', "Email campaign \"{$emailCampaign->name}\" deleted");
        $emailCampaign->delete();

        return redirect()->route('admin.email-campaigns.index')->with('success', 'Campaign deleted.');
    }

    public function deliverability(Request $request)
    {
        $checks = Deliverability::check($request->query('from'), $request->boolean('fresh'));

        return response()->json(['score' => Deliverability::score($checks), 'checks' => $checks]);
    }

    // ── Do-not-email list ───────────────────────────────────────────────────

    public function suppressions(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $rows = EmailSuppression::when($q !== '', fn ($w) => $w->where('email', 'like', "%{$q}%"))->latest()->paginate(50)->withQueryString();

        return view('admin.email-campaigns.suppressions', compact('rows', 'q'));
    }

    /** Paste addresses that bounced (from the "Undelivered Mail" replies in your inbox) or must not be mailed. */
    public function addSuppressions(Request $request)
    {
        $data = $request->validate(['emails' => 'required|string|max:100000', 'reason' => 'required|in:' . implode(',', array_keys(EmailSuppression::REASONS))]);
        $emails = EmailCampaign::parseEmailList($data['emails']);
        foreach ($emails as $email) {
            EmailSuppression::add($email, $data['reason'], 'Added by ' . auth()->user()->name);
        }
        // a bounce pasted after a campaign: show it on that campaign's report too
        if ($data['reason'] === 'bounced' && $emails->isNotEmpty()) {
            $bounced = EmailCampaignLog::whereIn('email', $emails)->where('status', 'sent')->whereNull('opened_at');
            $campaignIds = (clone $bounced)->distinct()->pluck('campaign_id');
            $bounced->update(['status' => 'failed', 'error' => 'Skipped — on the do-not-email list (Bounced: reported after sending)']);
            foreach (EmailCampaign::whereIn('id', $campaignIds)->get() as $c) {
                $c->update(['sent_count' => $c->logs()->where('status', 'sent')->count(), 'failed_count' => $c->logs()->where('status', 'failed')->count()]);
            }
        }

        return back()->with('success', $emails->count() . ' address(es) added to the do-not-email list.');
    }

    public function removeSuppression(EmailSuppression $suppression)
    {
        $suppression->delete();

        return back()->with('success', $suppression->email . ' can receive campaigns again.');
    }

    // ── campaign sending account ────────────────────────────────────────────

    public function account()
    {
        $s = fn ($k, $d = null) => setting('campaign_smtp_' . $k, $d);
        $cfg = [
            'enabled' => $s('enabled') === '1', 'provider' => CampaignMailer::provider(),
            'host' => (string) $s('host', ''), 'port' => (int) $s('port', 587), 'encryption' => (string) $s('encryption', 'tls'),
            'username' => (string) $s('username', ''), 'has_password' => (string) $s('password', '') !== '',
            'hourly' => (string) $s('hourly', ''), 'daily' => (string) $s('daily', ''),
        ];

        return view('admin.email-campaigns.account', [
            'cfg' => $cfg, 'providers' => CampaignMailer::PROVIDERS,
            'mainHost' => config('mail.default') === 'smtp' ? config('mail.mailers.smtp.host') : config('mail.default'),
            'checks' => Deliverability::check(null),
        ]);
    }

    public function saveAccount(Request $request)
    {
        $data = $request->validate([
            'enabled'    => 'nullable|boolean',
            'provider'   => 'required|in:' . implode(',', array_keys(CampaignMailer::PROVIDERS)),
            'host'       => 'required_if:enabled,1|nullable|string|max:255|regex:/^[A-Za-z0-9.-]+$/',
            'port'       => 'required|integer|between:1,65535',
            'encryption' => 'required|in:tls,ssl,none',
            'username'   => 'nullable|string|max:255',
            'password'   => 'nullable|string|max:500',
            'hourly'     => 'nullable|integer|min:1|max:1000000',
            'daily'      => 'nullable|integer|min:1|max:10000000',
        ], ['host.regex' => 'The server name looks wrong — e.g. smtp-relay.brevo.com']);

        $values = [
            'campaign_smtp_enabled' => $request->boolean('enabled') ? '1' : '0',
            'campaign_smtp_provider' => $data['provider'], 'campaign_smtp_host' => trim((string) ($data['host'] ?? '')),
            'campaign_smtp_port' => (string) $data['port'], 'campaign_smtp_encryption' => $data['encryption'],
            'campaign_smtp_username' => trim((string) ($data['username'] ?? '')),
            'campaign_smtp_hourly' => (string) ($data['hourly'] ?? ''), 'campaign_smtp_daily' => (string) ($data['daily'] ?? ''),
        ];
        // an empty password box keeps the saved one
        if (trim((string) ($data['password'] ?? '')) !== '') {
            $values['campaign_smtp_password'] = trim($data['password']);
        }
        \App\Models\Setting::setMany($values, 'email');
        CampaignMailer::reset();
        AuditLogger::log('email_campaign.account', 'Campaign sending account ' . ($values['campaign_smtp_enabled'] === '1' ? 'set to ' . $values['campaign_smtp_host'] : 'turned off'));

        return back()->with('success', $values['campaign_smtp_enabled'] === '1'
            ? 'Saved — campaigns now go through ' . $values['campaign_smtp_host'] . '. Send yourself a test below.'
            : 'Saved — campaigns use your main email.');
    }

    /** A real test email through the campaign account, with the server's own error when it fails. */
    public function testAccount(Request $request)
    {
        $request->validate(['to' => 'required|email']);
        if (!CampaignMailer::enabled()) {
            return response()->json(['ok' => false, 'message' => 'Turn the account on and save it first.'], 422);
        }
        try {
            $from = setting('mail_from_address') ?: config('mail.from.address');
            CampaignMailer::mailer()->html(
                wrap_branded_email('<h2 style="margin:0 0 12px;">It works ✅</h2><p style="margin:0;">This test came through your campaign sending account (' . e(setting('campaign_smtp_host')) . '). Campaigns will be sent this way.</p>'),
                fn ($m) => $m->to($request->input('to'))->from($from, setting('mail_from_name') ?: config('mail.from.name'))->subject('[TEST] Campaign sending account works')
            );
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => EmailCampaignSender::readableError($e)], 422);
        }

        return response()->json(['ok' => true, 'message' => 'Sent to ' . $request->input('to') . ' — check the inbox (and spam folder).']);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /** How many people each group reaches right now (after opt-outs and the do-not-email list). */
    private function recipientCounts(): array
    {
        return collect(array_keys(EmailCampaign::RECIPIENT_TYPES))->reject(fn ($t) => $t === 'custom')
            ->mapWithKeys(fn ($t) => [$t => (new EmailCampaign(['recipient_type' => $t]))->resolveRecipients()->count()])->all();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'           => 'required|string|max:255',
            'subject'        => 'required|string|max:255',
            'preheader'      => 'nullable|string|max:255',
            'design'         => 'nullable|string|max:300000',
            'content'        => 'nullable|string|max:500000',
            'from_name'      => 'nullable|string|max:100',
            'from_email'     => 'nullable|email',
            'reply_to'       => 'nullable|email',
            'recipient_type' => 'required|in:' . implode(',', array_keys(EmailCampaign::RECIPIENT_TYPES)),
            'custom_emails'  => 'nullable|string|max:500000|required_if:recipient_type,custom',
            'speed'          => 'nullable|string|in:' . implode(',', array_keys(EmailCampaign::SPEEDS)),
            'per_minute'     => 'nullable|integer|min:1|max:200', // older forms / API
            'scheduled_at'   => 'nullable|date',
        ], ['custom_emails.required_if' => 'Paste at least one email address for "My own list".']);

        $design = EmailDesign::normalize($data['design'] ?? null);
        if ($design === [] && trim((string) ($data['content'] ?? '')) === '') {
            throw ValidationException::withMessages(['design' => 'The email is empty — add at least one block.']);
        }
        if ($data['recipient_type'] === 'custom' && EmailCampaign::parseEmailList($data['custom_emails'] ?? '')->isEmpty()) {
            throw ValidationException::withMessages(['custom_emails' => 'No valid email address found in the list.']);
        }
        $data['design'] = $design ?: null;
        // keep the built HTML too: older code and the campaign list read `content`
        $data['content'] = $design ? (new EmailDesign())->render($design) : (string) $data['content'];
        $speed = $data['speed'] ?? (isset($data['per_minute']) ? 'm' . $data['per_minute'] : EmailCampaign::DEFAULT_SPEED);
        $data = array_merge($data, EmailCampaign::speedColumns($speed));
        unset($data['speed']);
        $data['scheduled_at'] = $this->futureSiteTime($request->input('scheduled_at'));

        return $data;
    }

    /** An unsaved campaign from the designer form, for preview and test sends. */
    private function draftFrom(Request $request): EmailCampaign
    {
        $campaign = new EmailCampaign([
            'subject'    => (string) $request->input('subject', '') ?: '(no subject)',
            'preheader'  => (string) $request->input('preheader', ''),
            'from_name'  => $request->input('from_name') ?: null,
            'from_email' => filter_var($request->input('from_email'), FILTER_VALIDATE_EMAIL) ?: null,
            'reply_to'   => filter_var($request->input('reply_to'), FILTER_VALIDATE_EMAIL) ?: null,
            'content'    => (string) $request->input('content', ''),
        ]);
        $campaign->design = EmailDesign::normalize($request->input('design')) ?: null;

        return $campaign;
    }

    /** Things that send mail to spam or annoy people, spotted before sending. */
    private function contentWarnings(EmailCampaign $c, string $html): array
    {
        $w = [];
        $subject = (string) $c->subject;
        if ($subject === '' || $subject === '(no subject)') {
            $w[] = 'Add a subject line.';
        }
        if (mb_strlen($subject) > 70) {
            $w[] = 'The subject is long (' . mb_strlen($subject) . ' characters) — phones show about 40.';
        }
        if (preg_match('/[A-Z]{6,}/', $subject) && mb_strtoupper($subject) === $subject) {
            $w[] = 'Subject in ALL CAPS looks like spam.';
        }
        if (preg_match('/!!|\$\$\$|100% free|act now|click here/i', $subject)) {
            $w[] = 'Words like "!!", "click here" or "100% free" in the subject trigger spam filters.';
        }
        if (!$c->preheader) {
            $w[] = 'Add preheader text — otherwise inboxes show the first words of the email instead.';
        }
        $images = preg_match_all('/<img\b/i', $html) - 1; // minus the logo
        $words = str_word_count(strip_tags($html));
        if ($images > 0 && $words < 40) {
            $w[] = 'Mostly images, little text — spam filters dislike image-only emails. Add a few sentences.';
        }

        return $w;
    }

    /** The datetime-local value is shop wall-clock time: store it as UTC and insist it is still ahead of us. */
    private function futureSiteTime($raw): ?Carbon
    {
        $at = from_site_time($raw);
        if ($at && !$at->isFuture()) {
            throw ValidationException::withMessages(['scheduled_at' => 'The scheduled time must be in the future.']);
        }

        return $at;
    }
}
