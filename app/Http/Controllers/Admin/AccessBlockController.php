<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessBlock;
use App\Models\AccessBlockHit;
use App\Models\LiveVisitor;
use App\Models\Order;
use App\Models\Setting;
use App\Services\AccessGuard;
use App\Services\AuditLogger;
use App\Services\BlockTargets;
use App\Support\IpMatcher;
use App\Support\PhoneValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Admin → Block Center: every block is added by hand here, on an order, or from Live Visitors. */
class AccessBlockController extends Controller
{
    /** How long, in days; 0 = until removed. */
    public const DURATIONS = [1 => '1 day', 7 => '7 days', 30 => '30 days', 90 => '90 days', 0 => 'Permanent'];

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['ip', 'device', 'phone', 'attempts'], true) ? $request->query('tab') : 'all';
        $show = in_array($request->query('show'), ['orders', 'site', 'expired'], true) ? $request->query('show') : '';
        $search = trim((string) $request->string('q'));
        $like = '%' . addcslashes($search, '%_\\') . '%';

        $blocks = $hits = null;
        if ($tab === 'attempts') {
            $hits = AccessBlockHit::with('block')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('ip_address', 'like', $like)->orWhere('phone', 'like', $like)))
                ->latest('id')->paginate(30)->withQueryString();
        } else {
            $blocks = AccessBlock::with('creator:id,name', 'order:id,order_number')
                ->when($tab !== 'all', fn ($q) => $q->where('type', $tab))
                ->when($show === 'expired', fn ($q) => $q->expired(), fn ($q) => $q->active())
                ->when(in_array($show, ['orders', 'site'], true), fn ($q) => $q->where('scope', $show))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('value', 'like', $like)->orWhere('label', 'like', $like)
                    ->orWhere('reason', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', $like))))
                ->latest('id')->paginate(25)->withQueryString();
        }

        [$source, $sourceName] = $this->source($request);
        $who = $source ? BlockTargets::who($source) : null;

        return view('admin.blocks.index', [
            'tab' => $tab, 'show' => $show, 'search' => $search, 'blocks' => $blocks, 'hits' => $hits,
            'counts' => AccessBlock::active()->selectRaw('type, COUNT(*) AS n')->groupBy('type')->pluck('n', 'type'),
            'stats' => [
                'active' => AccessBlock::active()->count(),
                'site' => AccessBlock::active()->where('scope', 'site')->count(),
                'orders' => AccessBlockHit::where('kind', 'order')->where('created_at', '>=', now()->subDays(30))->count(),
                'visits' => AccessBlockHit::where('kind', 'site')->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'expired' => AccessBlock::expired()->count(),
            'ranges' => in_array($tab, ['all', 'ip'], true) ? $this->rangeSuggestions() : collect(),
            'who' => $who,
            'options' => $who ? BlockTargets::options($who) : [],
            'sourceName' => $sourceName,
            'sourceField' => $source ? [$this->sourceKey($request), $source->getKey()] : null,
            'myIp' => $request->ip(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'targets' => 'required_without:type|array',
            'targets.*' => 'in:device,phone,ip',
            'type' => 'required_without:targets|in:ip,phone',
            'value' => 'required_with:type|nullable|string|max:64',
            'scope' => 'required|in:orders,site',
            'days' => 'required|in:' . implode(',', array_keys(self::DURATIONS)),
            'reason' => 'nullable|string|max:255',
            'strict' => 'nullable|boolean',
        ], ['targets.required_without' => 'Tick what to block: the device, the phone number or the IP.']);

        [$source] = $this->source($request);
        $who = $source ? BlockTargets::who($source) : ['ip' => null, 'visitor_id' => null, 'device_key' => null, 'device_fp' => null, 'phone' => null, 'label' => null, 'order_id' => null];
        $targets = $source ? ($data['targets'] ?? []) : [$data['type'] ?? null];
        if (! $source) {
            $who[$data['type'] ?? 'ip'] = $data['value'] ?? null;
        }

        $rows = [];
        foreach (array_filter($targets) as $type) {
            $row = $this->row($type, $who, $request);
            if (is_string($row)) {
                return back()->withInput()->with('error', $row);
            }
            $rows[] = $row;
        }
        if (! $rows) {
            return back()->withInput()->with('error', 'Tick what to block: the device, the phone number or the IP.');
        }

        $days = (int) $data['days'];
        DB::transaction(function () use ($rows, $data, $days, $who, $request) {
            foreach ($rows as $row) {
                $block = AccessBlock::updateOrCreate(
                    ['type' => $row['type'], 'value' => $row['value']],
                    $row + [
                        'scope' => $row['type'] === 'phone' ? 'orders' : $data['scope'],
                        'strict' => $row['type'] === 'device' && $request->boolean('strict'),
                        'reason' => $data['reason'] ?? null,
                        'order_id' => $who['order_id'],
                        'created_by' => $request->user()->id,
                        'expires_at' => $days ? now()->addDays($days) : null,
                    ],
                );
                AuditLogger::log('block.created', 'Blocked ' . strtolower(AccessBlock::TYPES[$block->type]) . " {$block->title()} — "
                    . ($block->scope === 'site' ? 'whole site' : 'orders only') . ', ' . strtolower(self::DURATIONS[$days]), $block);
            }
        });

        $names = collect($rows)->map(fn ($r) => strtolower(AccessBlock::TYPES[$r['type']]))->join(', ', ' and ');
        $message = ucfirst($names) . ' blocked' . ($days ? ' for ' . self::DURATIONS[$days] : ' permanently') . '.';

        return $source instanceof Order && $request->boolean('stay')
            ? back()->with('success', $message)
            : redirect()->route('admin.blocks.index')->with('success', $message);
    }

    /** The columns identifying one block, or a sentence saying why it can't be added. */
    private function row(string $type, array $who, Request $request): array|string
    {
        $me = AccessGuard::identify($request);

        if ($type === 'ip') {
            $ip = BlockTargets::normalizeIp($who['ip']);
            if (! $ip) {
                return 'Enter a valid IP (103.88.12.40) or a range no wider than /20 (103.88.12.0/24).';
            }
            if (IpMatcher::matchesAny($me['ip'], $ip)) {
                return "{$ip} is the address you are using right now, so it was not blocked.";
            }

            return ['type' => 'ip', 'value' => $ip];
        }

        if ($type === 'phone') {
            $phone = PhoneValidator::normalize($who['phone']);

            return $phone ? ['type' => 'phone', 'value' => $phone] : 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).';
        }

        $ids = array_filter([$who['visitor_id'], $who['device_key']]);
        if (! $ids) {
            return 'No device was recorded here, so only the phone number or IP can be blocked.';
        }
        if (array_intersect($ids, array_filter([$me['visitor_id'], $me['device_key']]))) {
            return 'That is the browser you are using right now, so it was not blocked.';
        }
        // a block added earlier from the same browser's other id is the same block
        $existing = AccessBlock::where('type', 'device')->where(fn ($q) => $q->whereIn('value', $ids)->orWhereIn('device_key', $ids))->value('value');

        return [
            'type' => 'device', 'value' => $existing ?? reset($ids), 'device_key' => $who['device_key'],
            'device_fp' => $who['device_fp'], 'seen_ip' => $who['ip'], 'label' => $who['label'],
        ];
    }

    public function update(Request $request, AccessBlock $block)
    {
        $data = $request->validate([
            'scope' => 'nullable|in:orders,site',
            'days' => 'nullable|in:' . implode(',', array_keys(self::DURATIONS)),
        ]);
        if (! empty($data['scope']) && $block->type !== 'phone') {
            $block->scope = $data['scope'];
        }
        if (isset($data['days'])) {
            $block->expires_at = (int) $data['days'] ? now()->addDays((int) $data['days']) : null;
        }
        $block->save();
        AuditLogger::log('block.updated', "Changed block on {$block->title()} — " . ($block->scope === 'site' ? 'whole site' : 'orders only')
            . ', ' . ($block->expires_at ? 'until ' . site_time($block->expires_at)->format('d M Y') : 'permanent'), $block);

        return back()->with('success', 'Block updated.');
    }

    public function destroy(AccessBlock $block)
    {
        AuditLogger::log('block.deleted', "Unblocked {$block->title()}", $block);
        $block->delete();

        return back()->with('success', $block->title() . ' is unblocked.');
    }

    /** Unblock the ticked ones, or clear everything that has run out. */
    public function bulk(Request $request)
    {
        $data = $request->validate(['action' => 'required|in:unblock,clear-expired', 'ids' => 'required_if:action,unblock|array|max:200', 'ids.*' => 'integer']);

        $query = $data['action'] === 'clear-expired' ? AccessBlock::expired() : AccessBlock::whereIn('id', $data['ids']);
        $n = $query->delete();
        AccessGuard::forget(); // a query delete fires no model event
        AuditLogger::log('block.deleted', $data['action'] === 'clear-expired' ? "Cleared {$n} expired block(s)" : "Unblocked {$n} item(s)");

        return back()->with('success', $data['action'] === 'clear-expired' ? "{$n} expired block(s) cleared." : "{$n} unblocked.");
    }

    /** Several blocked IPs next to each other → one /24 block. */
    public function merge(Request $request)
    {
        $range = BlockTargets::normalizeIp($request->validate(['range' => 'required|string|max:64'])['range']);
        $suggestion = $range ? $this->rangeSuggestions()->get($range) : null;
        if (! $suggestion) {
            return back()->with('error', 'Those IPs are no longer blocked one by one.');
        }
        if (IpMatcher::matchesAny($request->ip(), $range)) {
            return back()->with('error', "Your own address is inside {$range}, so it was not blocked.");
        }

        DB::transaction(function () use ($suggestion, $range, $request) {
            $old = $suggestion['blocks'];
            AccessBlock::updateOrCreate(['type' => 'ip', 'value' => $range], [
                // the milder of what they had: a whole range should never end up stricter by itself
                'scope' => $old->every(fn ($b) => $b->scope === 'site') ? 'site' : 'orders',
                'reason' => "Combined from {$old->count()} blocked IPs",
                'created_by' => $request->user()->id,
                'expires_at' => $old->contains(fn ($b) => ! $b->expires_at) ? null : $old->max('expires_at'),
            ]);
            $old->each->delete();
        });
        AuditLogger::log('block.created', "Combined {$suggestion['blocks']->count()} blocked IPs into {$range}");

        return back()->with('success', "{$range} is now blocked as one range.");
    }

    public function message(Request $request)
    {
        $data = $request->validate(['block_order_message' => 'nullable|string|max:300']);
        Setting::set('block_order_message', trim(strip_tags((string) ($data['block_order_message'] ?? ''))));

        return back()->with('success', 'Message saved.');
    }

    /** @return Collection<string, array{blocks: Collection}> keyed by range */
    private function rangeSuggestions(): Collection
    {
        return AccessBlock::active()->where('type', 'ip')->where('value', 'not like', '%/%')->where('value', 'not like', '%:%')->get()
            ->groupBy(fn ($b) => substr($b->value, 0, strrpos($b->value, '.')) . '.0/24')
            ->filter(fn ($g) => $g->count() >= 3)
            ->map(fn ($g) => ['blocks' => $g]);
    }

    private function sourceKey(Request $request): ?string
    {
        return collect(['order', 'live', 'hit'])->first(fn ($k) => $request->filled($k));
    }

    /** The order / live visitor / refused attempt the admin pressed "Block" on. */
    private function source(Request $request): array
    {
        $key = $this->sourceKey($request);
        $id = $key ? (int) $request->input($key) : 0;

        return match ($key) {
            'order' => ($o = Order::find($id)) ? [$o, 'order #' . $o->order_number] : [null, null],
            'live' => ($v = LiveVisitor::with('user')->find($id)) ? [$v, 'a visitor on the site'] : [null, null],
            'hit' => ($h = AccessBlockHit::find($id)) ? [$h, 'a refused attempt'] : [null, null],
            default => [null, null],
        };
    }
}
