<?php

namespace App\Services\EmailCampaigns;

use App\Models\Product;
use Illuminate\Support\Facades\Storage;

/**
 * The campaign designer's blocks → email HTML.
 *
 * A design is a list of blocks ({type, ...fields}) edited in the admin; this class is the only
 * place that turns them into HTML, so the preview, the test email and the real send are byte
 * for byte the same. Everything is tables + inline styles (what Gmail, Outlook and phone mail
 * apps all agree on); product rows stack into one column on phones through the .em-stack rule
 * of emails/layouts/branded. The HTML goes inside that branded layout's white card (logo,
 * help strip, footer and unsubscribe line come from there).
 *
 * Text blocks take plain text with a tiny markup the admin can type without knowing HTML:
 * **bold**, [link text](https://…), and a blank line for a new paragraph. Only the "Custom
 * HTML" block passes HTML through (admin-only input).
 */
class EmailDesign
{
    public const TYPES = ['heading', 'text', 'image', 'button', 'whatsapp', 'products', 'coupon', 'divider', 'spacer', 'html'];

    /** The card's inner width (600px layout minus its 40px side padding). */
    private const WIDTH = 520;

    public function __construct(private readonly ?string $accent = null)
    {
    }

    /** Clean a design posted from the admin: known block types and fields only, sane values. */
    public static function normalize(mixed $blocks): array
    {
        if (is_string($blocks)) {
            $blocks = json_decode($blocks, true);
        }
        if (!is_array($blocks)) {
            return [];
        }

        $str = fn ($v, $max = 2000) => mb_substr(trim((string) ($v ?? '')), 0, $max);
        $url = fn ($v) => preg_match('#^(https?://|mailto:|tel:)#i', $u = trim((string) ($v ?? ''))) ? mb_substr($u, 0, 1000) : '';
        $align = fn ($v) => in_array($v, ['left', 'center', 'right'], true) ? $v : 'left';
        $color = fn ($v, $d) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) $v) ? $v : $d;

        $out = [];
        foreach (array_slice($blocks, 0, 60) as $b) {
            $type = $b['type'] ?? null;
            if (!is_array($b) || !in_array($type, self::TYPES, true)) {
                continue;
            }
            $out[] = match ($type) {
                'heading'  => ['type' => $type, 'text' => $str($b['text'] ?? '', 300), 'size' => in_array($b['size'] ?? '', ['xl', 'lg', 'md'], true) ? $b['size'] : 'lg', 'align' => $align($b['align'] ?? 'left')],
                'text'     => ['type' => $type, 'text' => $str($b['text'] ?? '', 6000), 'align' => $align($b['align'] ?? 'left')],
                'image'    => ['type' => $type, 'src' => $url($b['src'] ?? ''), 'alt' => $str($b['alt'] ?? '', 200), 'link' => $url($b['link'] ?? ''), 'rounded' => (bool) ($b['rounded'] ?? true)],
                'button'   => ['type' => $type, 'label' => $str($b['label'] ?? 'Shop now', 80), 'url' => $url($b['url'] ?? ''), 'color' => $color($b['color'] ?? null, ''), 'align' => $align($b['align'] ?? 'center'), 'full' => (bool) ($b['full'] ?? false)],
                'whatsapp' => ['type' => $type, 'label' => $str($b['label'] ?? 'Chat with us on WhatsApp', 80), 'message' => $str($b['message'] ?? '', 500), 'number' => preg_replace('/\D/', '', (string) ($b['number'] ?? '')), 'note' => $str($b['note'] ?? '', 200), 'align' => $align($b['align'] ?? 'center')],
                'products' => ['type' => $type, 'ids' => array_values(array_slice(array_unique(array_filter(array_map('intval', (array) ($b['ids'] ?? [])))), 0, 12)), 'columns' => (int) ($b['columns'] ?? 2) === 1 ? 1 : 2, 'button' => $str($b['button'] ?? 'Buy now', 40)],
                'coupon'   => ['type' => $type, 'code' => mb_strtoupper($str($b['code'] ?? '', 40)), 'title' => $str($b['title'] ?? '', 120), 'note' => $str($b['note'] ?? '', 300)],
                'divider'  => ['type' => $type],
                'spacer'   => ['type' => $type, 'height' => max(4, min(80, (int) ($b['height'] ?? 20)))],
                'html'     => ['type' => $type, 'html' => (string) ($b['html'] ?? '')],
            };
        }

        return $out;
    }

    /** The blocks as the email body (personalization tokens such as {{first_name}} are left in). */
    public function render(array $blocks): string
    {
        $products = $this->products($blocks);

        return collect($blocks)->map(fn ($b) => $this->block($b, $products))->implode("\n");
    }

    private function block(array $b, array $products): string
    {
        $accent = $this->accent ?: email_accent_color();
        $e = fn ($v) => e((string) $v);

        switch ($b['type']) {
            case 'heading':
                [$size, $gap] = ['xl' => [28, 16], 'lg' => [22, 12], 'md' => [18, 10]][$b['size']];

                return '<h2 style="margin:0 0 ' . $gap . 'px; font-size:' . $size . 'px; line-height:1.3; font-weight:800; color:#111827; letter-spacing:-.2px; text-align:' . $b['align'] . ';">' . $this->inline($b['text'], $accent) . '</h2>';

            case 'text':
                return '<div style="margin:0 0 16px; font-size:15px; line-height:1.7; color:#374151; text-align:' . $b['align'] . ';">' . $this->paragraphs($b['text'], $accent) . '</div>';

            case 'image':
                if ($b['src'] === '') {
                    return '';
                }
                $img = '<img src="' . $e($b['src']) . '" alt="' . $e($b['alt']) . '" width="' . self::WIDTH . '" style="display:block; width:100%; max-width:' . self::WIDTH . 'px; height:auto; border:0;' . ($b['rounded'] ? ' border-radius:14px;' : '') . '">';

                return '<div style="margin:0 0 18px;">' . ($b['link'] !== '' ? '<a href="' . $e($b['link']) . '" style="text-decoration:none;">' . $img . '</a>' : $img) . '</div>';

            case 'button':
                return $b['url'] === '' ? '' : $this->button($b['label'], $b['url'], $b['color'] ?: $accent, $b['align'], $b['full']);

            case 'whatsapp':
                $link = $b['number'] !== ''
                    ? 'https://wa.me/' . (str_starts_with($b['number'], '01') ? '88' . $b['number'] : $b['number']) . ($b['message'] !== '' ? '?text=' . rawurlencode($b['message']) : '')
                    : whatsapp_chat_url($b['message'] !== '' ? $b['message'] : null);
                if (!$link) {
                    return '<p style="margin:0 0 16px; padding:12px; border:1px dashed #f59e0b; color:#92400e; font-size:13px;">WhatsApp button: add your WhatsApp number in Settings → Social, or type a number in this block.</p>';
                }
                $icon = '<img src="' . e(asset('images/email/whatsapp-icon.png')) . '" width="22" height="22" alt="" style="display:inline-block; width:22px; height:22px; vertical-align:middle; border:0; margin-right:8px;">';
                $html = $this->button($b['label'], $link, '#25D366', $b['align'], false, $icon);
                if ($b['note'] !== '') {
                    $html .= '<p style="margin:-8px 0 18px; font-size:12px; color:#6b7280; text-align:' . $b['align'] . ';">' . $e($b['note']) . '</p>';
                }

                return $html;

            case 'products':
                return $this->productGrid(array_values(array_filter(array_map(fn ($id) => $products[$id] ?? null, $b['ids']))), $b['columns'], $b['button'], $accent);

            case 'coupon':
                if ($b['code'] === '') {
                    return '';
                }

                return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;"><tr>'
                    . '<td align="center" style="padding:20px 16px; border:2px dashed ' . $accent . '; border-radius:14px; background-color:#fffbeb;">'
                    . ($b['title'] !== '' ? '<div style="font-size:14px; font-weight:700; color:#111827; margin:0 0 8px;">' . $e($b['title']) . '</div>' : '')
                    . '<div style="display:inline-block; font-family:Consolas, Menlo, monospace; font-size:26px; font-weight:800; letter-spacing:3px; color:' . $accent . '; padding:6px 14px; background-color:#ffffff; border-radius:10px;">' . $e($b['code']) . '</div>'
                    . ($b['note'] !== '' ? '<div style="font-size:12px; color:#6b7280; margin:10px 0 0;">' . $e($b['note']) . '</div>' : '')
                    . '</td></tr></table>';

            case 'divider':
                return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 22px;"><tr><td style="border-top:1px solid #e5e7eb; font-size:0; line-height:0;">&nbsp;</td></tr></table>';

            case 'spacer':
                return '<div style="height:' . $b['height'] . 'px; line-height:' . $b['height'] . 'px; font-size:0;">&nbsp;</div>';

            case 'html':
                return $b['html'];
        }

        return '';
    }

    /** "Bulletproof" button: a coloured table cell, so it shows as a button even with images off. */
    private function button(string $label, string $url, string $color, string $align, bool $full, string $icon = ''): string
    {
        $width = $full ? ' width="100%"' : '';

        return '<table role="presentation"' . $width . ' cellpadding="0" cellspacing="0" border="0" align="' . $align . '" style="margin:4px ' . ($align === 'center' ? 'auto' : '0') . ' 20px;"><tr>'
            . '<td align="center" bgcolor="' . $color . '" style="border-radius:12px; background-color:' . $color . ';">'
            . '<a href="' . e($url) . '" target="_blank" style="display:' . ($full ? 'block' : 'inline-block') . '; padding:14px 28px; font-size:16px; font-weight:700; line-height:1.2; color:#ffffff; text-decoration:none; border-radius:12px;">'
            . $icon . '<span style="vertical-align:middle;">' . e($label) . '</span></a>'
            . '</td></tr></table>'
            . '<div style="clear:both; height:0; line-height:0; font-size:0;">&nbsp;</div>';
    }

    private function productGrid(array $items, int $columns, string $buttonLabel, string $accent): string
    {
        if (!$items) {
            return '';
        }
        $currency = setting('currency_symbol', '৳');
        $money = fn ($v) => e($currency . number_format((float) $v));
        $cell = function (Product $p, int $w) use ($money, $buttonLabel, $accent) {
            $url = route('products.show', $p->slug);
            $price = (float) ($p->sale_price ?: $p->price);
            $was = $p->sale_price && $p->sale_price < $p->price ? (float) $p->price : null;
            $img = $p->image && Storage::disk('public')->exists($p->image) ? image_thumb($p->image, 400) : null;

            return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #eef0f4; border-radius:14px;"><tr><td style="padding:12px;">'
                . ($img ? '<a href="' . e($url) . '" style="text-decoration:none;"><img src="' . e($img) . '" alt="' . e($p->name) . '" width="' . $w . '" style="display:block; width:100%; max-width:' . $w . 'px; height:auto; border:0; border-radius:10px; background-color:#f8fafc;"></a>' : '')
                . '<div style="margin:10px 0 4px; font-size:14px; line-height:1.4; font-weight:700; color:#111827;"><a href="' . e($url) . '" style="color:#111827; text-decoration:none;">' . e(\Illuminate\Support\Str::limit($p->name, 70)) . '</a></div>'
                . '<div style="margin:0 0 10px; font-size:16px; font-weight:800; color:' . $accent . ';">' . $money($price)
                . ($was ? ' <span style="font-size:12px; font-weight:500; color:#9ca3af; text-decoration:line-through;">' . $money($was) . '</span>' : '') . '</div>'
                . '<a href="' . e($url) . '" style="display:inline-block; padding:9px 16px; font-size:13px; font-weight:700; color:#ffffff; background-color:' . $accent . '; border-radius:10px; text-decoration:none;">' . e($buttonLabel) . '</a>'
                . '</td></tr></table>';
        };

        if ($columns === 1) {
            return collect($items)->map(fn ($p) => '<div style="margin:0 0 14px;">' . $cell($p, self::WIDTH - 26) . '</div>')->implode('');
        }

        $html = '';
        foreach (array_chunk($items, 2) as $pair) {
            $html .= '<table role="presentation" class="em-stack" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;"><tr>';
            foreach ($pair as $i => $p) {
                $html .= '<td width="50%" valign="top" style="width:50%; ' . ($i === 0 ? 'padding-right:7px;' : 'padding-left:7px;') . '">' . $cell($p, 230) . '</td>';
            }
            if (count($pair) === 1) {
                $html .= '<td width="50%" class="em-hide-sm" style="width:50%; padding-left:7px;">&nbsp;</td>';
            }
            $html .= '</tr></table>';
        }

        return $html;
    }

    /** @return array<int, Product> the active products the blocks show, keyed by id (one query). */
    private function products(array $blocks): array
    {
        $ids = collect($blocks)->where('type', 'products')->pluck('ids')->flatten()->unique()->values();

        return $ids->isEmpty() ? [] : Product::whereIn('id', $ids)->where('is_active', true)->get()->keyBy('id')->all();
    }

    /** Escaped text with **bold** and [text](url) — one line. */
    private function inline(string $text, string $accent): string
    {
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#111827;">$1</strong>', $html);

        return preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|mailto:|tel:)[^\s)]+)\)/i',
            fn ($m) => '<a href="' . $m[2] . '" style="color:' . $accent . '; font-weight:600; text-decoration:underline;">' . $m[1] . '</a>', $html);
    }

    /** Blank line = new paragraph, single line break = <br>. */
    private function paragraphs(string $text, string $accent): string
    {
        $paras = preg_split("/\R{2,}/", trim(str_replace("\r", '', $text)));

        return collect($paras)->filter(fn ($p) => trim($p) !== '')
            ->map(fn ($p) => '<p style="margin:0 0 12px;">' . nl2br($this->inline(trim($p), $accent), false) . '</p>')
            ->implode('');
    }

    /** Starting points offered on a new campaign. */
    public static function templates(): array
    {
        $site = setting('site_name', 'our shop');
        $shop = url('/shop');

        return [
            'promo' => ['name' => 'Product offer (বাংলা)', 'subject' => 'আপনার জন্য বিশেষ অফার 🎁', 'preheader' => 'সীমিত সময়ের জন্য — আজই দেখে নিন', 'blocks' => [
                ['type' => 'heading', 'text' => 'প্রিয় {{first_name}}, আপনার জন্য বিশেষ অফার!', 'size' => 'xl', 'align' => 'left'],
                ['type' => 'text', 'text' => "আমাদের সবচেয়ে জনপ্রিয় পণ্যগুলো এখন **বিশেষ ছাড়ে** পাচ্ছেন। ১০০% অরিজিনাল, ক্যাশ অন ডেলিভারি এবং দ্রুত ডেলিভারি।\n\nঅফার সীমিত সময়ের জন্য — আজই অর্ডার করুন।", 'align' => 'left'],
                ['type' => 'products', 'ids' => [], 'columns' => 2, 'button' => 'এখনই কিনুন'],
                ['type' => 'button', 'label' => 'সব অফার দেখুন', 'url' => $shop, 'color' => '', 'align' => 'center', 'full' => false],
                ['type' => 'divider'],
                ['type' => 'whatsapp', 'label' => 'WhatsApp-এ কথা বলুন', 'message' => 'হ্যালো ' . $site . ', আমি অফারটি সম্পর্কে জানতে চাই।', 'number' => '', 'note' => 'যেকোনো প্রশ্নে আমরা দ্রুত উত্তর দিই', 'align' => 'center'],
            ]],
            'sale' => ['name' => 'Flash sale + coupon', 'subject' => 'Flash sale: extra 10% off today only ⚡', 'preheader' => 'Use the code at checkout — ends tonight', 'blocks' => [
                ['type' => 'heading', 'text' => 'Hi {{first_name}}, our flash sale is live ⚡', 'size' => 'xl', 'align' => 'center'],
                ['type' => 'text', 'text' => 'For the next 24 hours, take an **extra 10% off** your order with the code below.', 'align' => 'center'],
                ['type' => 'coupon', 'code' => 'FLASH10', 'title' => 'Your code', 'note' => 'Valid today only · one use per customer'],
                ['type' => 'products', 'ids' => [], 'columns' => 2, 'button' => 'Buy now'],
                ['type' => 'button', 'label' => 'Shop the sale', 'url' => $shop, 'color' => '', 'align' => 'center', 'full' => true],
                ['type' => 'whatsapp', 'label' => 'Order on WhatsApp', 'message' => 'Hi, I want to order from the flash sale.', 'number' => '', 'note' => '', 'align' => 'center'],
            ]],
            'newsletter' => ['name' => 'Newsletter / news', 'subject' => 'What\'s new at ' . $site, 'preheader' => 'New arrivals, tips and offers', 'blocks' => [
                ['type' => 'image', 'src' => '', 'alt' => 'Banner', 'link' => $shop, 'rounded' => true],
                ['type' => 'heading', 'text' => 'Hello {{first_name}} 👋', 'size' => 'lg', 'align' => 'left'],
                ['type' => 'text', 'text' => "Here's what's new this month.\n\nWrite your news here — new arrivals, a skin-care tip, or a thank-you to your customers.", 'align' => 'left'],
                ['type' => 'heading', 'text' => 'New arrivals', 'size' => 'md', 'align' => 'left'],
                ['type' => 'products', 'ids' => [], 'columns' => 2, 'button' => 'View'],
                ['type' => 'divider'],
                ['type' => 'whatsapp', 'label' => 'Questions? Chat on WhatsApp', 'message' => '', 'number' => '', 'note' => '', 'align' => 'center'],
            ]],
            'blank' => ['name' => 'Blank', 'subject' => '', 'preheader' => '', 'blocks' => [
                ['type' => 'heading', 'text' => 'Hi {{first_name}},', 'size' => 'lg', 'align' => 'left'],
                ['type' => 'text', 'text' => 'Write your message here.', 'align' => 'left'],
            ]],
        ];
    }
}
