<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\Setting;
use App\Services\Telegram\TelegramNotifier;
use App\Support\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    protected array $groups = [
        'general', 'branding', 'header', 'footer',
        'localization', 'currency', 'tax',
        'shipping', 'payment', 'orders', 'invoice',
        'email', 'sms', 'seo', 'social', 'notifications',
        'theme', 'security', 'maintenance', 'api', 'pages',
        'facebook_pixel', 'google_ads', 'ads', 'fraud_checker', 'categories_display', 'shop_ranking', 'performance',
    ];

    public function show(string $group = 'general')
    {
        if (!in_array($group, $this->groups)) {
            abort(404);
        }
        return view("admin.settings.{$group}");
    }

    public function update(Request $request, string $group)
    {
        if (!in_array($group, $this->groups)) {
            abort(404);
        }

        // Every file field this generic handler has ever received is a logo/banner/favicon
        // upload — validate each posted file is a real image (content-checked, not just
        // extension) before it's ever written to the public disk. Without this, any file
        // (e.g. a .php web shell) could be uploaded under any field name and land directly
        // in the public/storage tree, which has no PHP-execution restriction.
        $request->validate(
            collect($request->allFiles())->mapWithKeys(fn ($file, $key) => [$key => 'image|max:4096'])->all()
        );

        // These two are rendered unescaped ({!! !!}) on the storefront (announcement
        // banner, footer copyright line) — sanitize on write, same as Page::content.
        $rawHtmlKeys = ['announcement_text', 'copyright_text'];

        // Floating contact widget color — a type="color" input can never submit "empty",
        // so this explicit flag (same "Custom Button Color" toggle pattern as home
        // sections' See More button) is what actually tells the server to clear a
        // previously-saved custom color back to the widget's own default red, rather
        // than keep whatever the still-submitted (but untouched) color inputs contain.
        if ($group === 'social' && !$request->boolean('floating_widget_color_enabled')) {
            $request->merge(['floating_widget_color_from' => null, 'floating_widget_color_to' => null]);
        }

        // Storefront button colors: "Follow brand color" (the default) is stored as empty, which
        // brand_button_color() resolves to shades of Settings → Branding — so the buttons keep
        // matching the brand whenever it changes. The color pickers are disabled while it's on,
        // so the keys must be cleared explicitly here rather than just left unsubmitted.
        $followBrandGroups = [
            'order_button_follow_brand'      => ['order_button_color_from', 'order_button_color_via', 'order_button_color_to'],
            'add_to_cart_follow_brand'       => ['add_to_cart_button_color', 'add_to_cart_button_hover_color'],
            'newsletter_button_follow_brand' => ['newsletter_button_color', 'newsletter_button_hover_color'],
        ];
        foreach ($followBrandGroups as $flag => $keys) {
            if ($request->has($flag) && $request->boolean($flag)) {
                $request->merge(array_fill_keys($keys, null));
            }
        }

        // Save regular fields (skip Laravel internals, delete_ prefixed keys, and _hex companions)
        $skip = array_merge(['_token', '_method'], array_keys($followBrandGroups));
        // Model events off while saving the batch: each Setting write used to clear the
        // (database-stored) settings cache on its own — one extra query per field. Cleared once below.
        Setting::withoutEvents(function () use ($request, $skip, $rawHtmlKeys, $group) {
            foreach ($request->except($skip) as $key => $value) {
                if (str_starts_with($key, 'delete_') || str_ends_with($key, '_hex') || $request->hasFile($key)) {
                    continue;
                }
                if (in_array($key, $rawHtmlKeys, true) && $value !== null) {
                    $value = clean($value, 'inline');
                }
                Setting::set($key, $value, $group);
            }
        });
        Setting::bust();

        // Handle boolean fields that may be absent when unchecked
        // (they send hidden "0" before each checkbox in the view, so this is fine)

        // Handle logo deletions (fields named delete_<logo_key>)
        foreach ($request->input() as $inputKey => $inputVal) {
            if (str_starts_with($inputKey, 'delete_') && $inputVal) {
                $logoKey = substr($inputKey, 7); // remove 'delete_' prefix
                $old = Setting::get($logoKey);
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                Setting::set($logoKey, '', $group);
            }
        }

        // Handle file uploads
        foreach ($request->allFiles() as $key => $file) {
            if ($file->isValid()) {
                $old = Setting::get($key);
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                $path = ImageOptimizer::store($file, 'settings', 'public', 1600);
                Setting::set($key, $path, $group);
            }
        }

        Setting::bust();

        if ($group === 'performance') {
            \App\Support\PageCache::flush(); // "Save & refresh all pages"
        }

        // the homepage's title/description/brand come from these tabs — ask IndexNow engines to recrawl it
        if (in_array($group, ['seo', 'general', 'branding'], true)) {
            \App\Services\IndexNow::submit(url('/'));
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Settings saved successfully.']);
        }

        return back()->with('success', 'Settings saved successfully.');
    }

    public function testEmail(Request $request)
    {
        $request->validate(['test_email' => 'required|email']);

        try {
            \Illuminate\Support\Facades\Mail::raw(
                'This is a test email from ' . setting('site_name', config('app.name')),
                fn($msg) => $msg->to($request->test_email)->subject('Test Email – ' . setting('site_name', config('app.name')))
            );
            return back()->with('success', 'Test email sent to ' . $request->test_email);
        } catch (\Throwable $e) {
            return back()->with('error', 'Failed: ' . $e->getMessage());
        }
    }

    /** The latest order, sent the way a new order arrives (photos, copy buttons), marked as a sample. */
    public function testTelegramOrder()
    {
        if (!TelegramNotifier::isEnabled()) {
            return back()->with('error', 'Fill in the Bot Token and Chat ID and save settings first, then try again.');
        }
        $order = \App\Models\Order::latest('id')->first();
        if (!$order) {
            return back()->with('error', 'There is no order yet to send as a sample.');
        }

        (new \App\Observers\TelegramOrderObserver())->sendNewOrder($order, now: true, sample: true);

        $log = NotificationLog::where('channel', 'telegram')->latest('id')->first();
        if ($log && $log->status === 'failed') {
            return back()->with('error', 'Telegram rejected the message: ' . $log->error);
        }

        return back()->with('success', "Order {$order->order_number} sent as a sample — check your Telegram chat.");
    }

    public function testTelegram()
    {
        if (!TelegramNotifier::isEnabled()) {
            return back()->with('error', 'Fill in the Bot Token and Chat ID and save settings first, then try again.');
        }

        TelegramNotifier::send(
            '✅ <b>Test message</b> — Telegram notifications are set up correctly for ' . e(setting('site_name', config('app.name'))) . '.',
            'test',
            now: true // sent immediately so the result below can be reported
        );

        $log = NotificationLog::where('channel', 'telegram')->latest('id')->first();
        if ($log && $log->status === 'failed') {
            return back()->with('error', 'Telegram rejected the message: ' . $log->error);
        }

        return back()->with('success', 'Test message sent — check your Telegram chat.');
    }
}
