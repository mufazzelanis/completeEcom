<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ShippingCalculator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use XMLWriter;

/**
 * Google Merchant Center product feed (RSS 2.0 + g: namespace), fetched daily by Merchant
 * Center's "scheduled fetch" so prices/stock stay in sync automatically.
 *
 * Every value deliberately mirrors the product page's own Product JSON-LD
 * (products/show.blade.php) — Merchant Center crawls the landing page and disapproves items
 * whose feed price/availability don't match what the page says, so both read the same
 * columns the same way: price + sale_price, schema_availability falling back to stock.
 */
class GoogleFeedController extends Controller
{
    private const AVAILABILITY = [
        'InStock' => 'in_stock', 'OutOfStock' => 'out_of_stock', 'SoldOut' => 'out_of_stock',
        'Discontinued' => 'out_of_stock', 'PreOrder' => 'preorder', 'BackOrder' => 'backorder',
    ];

    public function index()
    {
        // built at most every 30 min (and again after any product change, via the storefront
        // cache version): the full feed took ~3 s and 70+ queries, and the URL is public
        $version = (int) \Illuminate\Support\Facades\Cache::get(\App\Support\StorefrontCache::VERSION_KEY, 0);
        $body = \Illuminate\Support\Facades\Cache::remember('google_feed:' . $version, 1800, fn () => $this->buildXml());

        return response($body, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    private function buildXml(): string
    {
        $currency = setting('currency_code', 'BDT');
        $shippingRate = ShippingCalculator::calculate(0, ShippingCalculator::ZONE_DHAKA);

        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $xml->startElement('channel');
        $xml->writeElement('title', setting('site_name', config('app.name')));
        $xml->writeElement('link', route('home'));
        $xml->writeElement('description', setting('site_name', config('app.name')) . ' product feed');

        Product::active()
            ->with(['brand', 'category', 'subcategory', 'images', 'activeFlashSaleProduct.flashSale'])
            ->where('type', '!=', 'digital') // Shopping ads don't accept digital goods
            ->whereNotNull('image')
            ->where('price', '>', 0)
            ->orderBy('id')
            ->chunk(200, function ($products) use ($xml, $currency, $shippingRate) {
                foreach ($products as $product) {
                    $this->writeItem($xml, $product, $currency, $shippingRate);
                }
            });

        $xml->endElement(); // channel
        $xml->endElement(); // rss

        return $xml->outputMemory();
    }

    private function writeItem(XMLWriter $xml, Product $product, string $currency, float $shippingRate): void
    {
        $price = (float) $product->price;
        $salePrice = $product->sale_price !== null ? (float) $product->sale_price : null;
        // a stored "InStock" (everyone's default) follows the real stock — same rule as the product page
        $explicit = $product->schema_availability !== 'InStock' ? (self::AVAILABILITY[$product->schema_availability] ?? null) : null;
        $availability = $product->marked_out_of_stock ? 'out_of_stock' : $explicit
            ?? ($product->available_stock > 0 ? 'in_stock' : 'out_of_stock');
        // out of stock but taking pre-orders (same as the product page's schema). Google requires
        // an availability_date with "preorder": the far end of the pre-order delivery window.
        $availableOn = null;
        if ($availability === 'out_of_stock' && $product->canPreorder()) {
            $availability = 'preorder';
            preg_match_all('/\d+/', setting('preorder_days', '7-15'), $days);
            $availableOn = now()->addDays(max(array_map('intval', $days[0]) ?: [15]))->startOfDay()->toIso8601String();
        }
        // plain text for Merchant Center: a space where a line/paragraph/list item ended (strip_tags
        // alone ran them together — "scentsWith soothing") and entities decoded (&nbsp; went out as
        // the literal text "&amp;nbsp;")
        $html = preg_replace('#<(?:br|/?p|/?div|/?li|/?ul|/?ol|/?h[1-6]|/?tr|/?td)\b[^>]*>#i', ' $0 ', (string) ($product->description ?: $product->short_description));
        $description = trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', html_entity_decode(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_HTML5, 'UTF-8') /* twice: some pasted descriptions hold "&amp;nbsp;" */)))
            ?: $product->name;

        $xml->startElement('item');
        // The numeric id never changes (SKUs can be edited or left blank) — Merchant Center
        // treats a changed id as a brand-new product and drops its history.
        $xml->writeElement('g:id', (string) $product->id);
        $xml->writeElement('g:title', Str::limit($product->name, 150, ''));
        $xml->writeElement('g:description', Str::limit($description, 5000, ''));
        $xml->writeElement('g:link', $product->canonical_url ?: route('products.show', $product));
        // Absolute, and the clean photo: Merchant Center disapproves watermarked images.
        $xml->writeElement('g:image_link', \App\Support\Watermark::cleanUrl($product->image));
        foreach ($product->images->take(10) as $image) {
            $xml->writeElement('g:additional_image_link', \App\Support\Watermark::cleanUrl($image->image));
        }
        $xml->writeElement('g:availability', $availability);
        if ($availableOn) {
            $xml->writeElement('g:availability_date', $availableOn);
        }
        // A live flash deal is what the product page charges right now; the effective date tells
        // Google when to drop back to the regular price even if it doesn't re-fetch in time.
        $flash = ! $product->isVariable() && $product->activeFlashSaleProduct?->isAvailable() ? $product->activeFlashSaleProduct : null;
        if ($flash) {
            $salePrice = (float) $flash->sale_price;
        }
        $xml->writeElement('g:price', number_format($price, 2, '.', '') . " {$currency}");
        if ($salePrice !== null && $salePrice < $price) {
            $xml->writeElement('g:sale_price', number_format($salePrice, 2, '.', '') . " {$currency}");
            if ($flash) {
                $xml->writeElement('g:sale_price_effective_date', $flash->flashSale->starts_at->toIso8601String() . '/' . $flash->flashSale->ends_at->toIso8601String());
            }
        }
        $xml->writeElement('g:condition', strtolower(str_replace('Condition', '', $product->schema_condition ?: 'NewCondition')));

        if ($product->brand) {
            $xml->writeElement('g:brand', $product->brand->name);
        }
        // identifier_exists=no only when Google truly has nothing to match on — claiming
        // "no identifiers" for a product that has a GTIN gets it disapproved.
        $gtin = $product->globalGtin();
        if ($gtin) {
            $xml->writeElement('g:gtin', $gtin);
        }
        if ($product->mpn) {
            $xml->writeElement('g:mpn', $product->mpn);
        }
        if (!$gtin && !($product->mpn && $product->brand)) {
            $xml->writeElement('g:identifier_exists', 'no');
        }

        $productType = collect([$product->category?->name, $product->subcategory?->name])->filter()->implode(' > ');
        if ($productType) {
            $xml->writeElement('g:product_type', $productType);
        }

        $xml->startElement('g:shipping');
        $xml->writeElement('g:country', 'BD');
        $xml->writeElement('g:price', number_format($shippingRate, 2, '.', '') . " {$currency}");
        $xml->endElement();

        $xml->endElement(); // item
    }
}
