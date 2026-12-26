<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\ProductVariantCombination;
use App\Models\PromoCode;
use App\Models\ReferralCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Facebook\ConversionsApi;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\ShippingCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function buyNow(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
            'variant_combination_id' => 'nullable|exists:product_variant_combinations,id',
        ]);

        // only what the shop sells: a switched-off, unapproved or suspended-vendor product could
        // still be bought by posting its id
        $product = Product::active()->findOrFail($request->product_id);
        $combination = null;

        if ($product->isVariable()) {
            $combination = ProductVariantCombination::where('id', $request->variant_combination_id)
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->first();

            if (! $combination) {
                return back()->with('error', 'Please select a valid option.');
            }
        }

        $availableQty = $product->marked_out_of_stock ? 0 : ($combination ? $combination->stock : $product->available_stock);

        if ($availableQty < $request->quantity) {
            return back()->with('error', 'Insufficient stock.');
        }
        if ($limitError = $product->flashLimitError((int) $request->quantity)) {
            return back()->with('error', $limitError);
        }

        session(['buy_now' => [
            'product_id' => $product->id,
            'variant_combination_id' => $combination?->id,
            'quantity' => (int) $request->quantity,
        ]]);

        return redirect()->route('checkout.index');
    }

    /**
     * POST /preorder — "Pre-order" on an out-of-stock product page. Same one-product checkout as
     * Buy Now, flagged as a pre-order: the checkout then offers only bKash / Nagad and asks for
     * just the delivery charge up front; the rest is paid on delivery.
     */
    public function preorder(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1|max:10',
            'zone' => 'nullable|in:dhaka,outside_dhaka',
        ]);
        $product = Product::findOrFail($request->product_id);
        if (! $product->canPreorder()) {
            return back()->with('error', $product->available_stock > 0 ? 'Good news — this is in stock, you can order it normally.' : 'Pre-orders aren\'t available for this product.');
        }

        session(['buy_now' => ['product_id' => $product->id, 'variant_combination_id' => null, 'quantity' => (int) $request->quantity, 'preorder' => true, 'zone' => $request->input('zone')]]);

        return redirect()->route('checkout.index');
    }

    /**
     * The product page's pre-order sheet (products/_preorder.blade.php): details + bKash/Nagad
     * advance in one form. Sets up the pre-order exactly like preorder() and then places it
     * through store(), so every rule (phone check, fraud guard, emails, stock) is the same as
     * at checkout. A problem sends the customer back to the product page, where the sheet
     * reopens (old input `_po_sheet`) showing what to fix.
     */
    public function placePreorder(Request $request)
    {
        $request->validate([
            'product_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1|max:10',
            'zone' => 'nullable|in:dhaka,outside_dhaka',
        ]);
        $product = Product::findOrFail($request->product_id);
        if (! $product->canPreorder()) {
            return back()->with('error', $product->available_stock > 0 ? 'Good news — this is in stock, you can order it normally.' : 'Pre-orders aren\'t available for this product.');
        }

        $zone = ShippingCalculator::usesZones() ? ($request->input('zone') ?: ShippingCalculator::estimateZone()) : $request->input('zone');
        session(['buy_now' => ['product_id' => $product->id, 'variant_combination_id' => null, 'quantity' => (int) $request->quantity, 'preorder' => true, 'zone' => $zone]]);
        $request->merge(['shipping_zone' => $zone]);

        try {
            $response = $this->store($request);
        } finally {
            // placed → store() already cleared it; not placed → don't leave a pre-order
            // waiting in the session to hijack the customer's next normal checkout
            session()->forget('buy_now');
        }

        return $response;
    }

    /** A pre-order's advance: the area's delivery charge from Settings → Shipping (free-delivery threshold ignored). */
    public static function preorderAdvanceBase(?string $zone): float
    {
        if (! ShippingCalculator::usesZones()) {
            return (float) setting('flat_rate_amount', 60);
        }

        return $zone === ShippingCalculator::ZONE_OUTSIDE_DHAKA
            ? (float) setting('outside_dhaka_charge', 120)
            : (float) setting('dhaka_charge', 60);
    }

    private function isPreorder(): bool
    {
        return (bool) data_get(session('buy_now'), 'preorder');
    }

    private function resolveCheckoutItems()
    {
        if ($buyNow = session('buy_now')) {
            $product = Product::find($buyNow['product_id']);
            $combination = !empty($buyNow['variant_combination_id'])
                ? ProductVariantCombination::with(['color', 'size'])->find($buyNow['variant_combination_id'])
                : null;

            $availableQty = $product?->marked_out_of_stock ? 0 : ($combination ? $combination->stock : $product?->available_stock);
            if (! empty($buyNow['preorder'])) {
                // a pre-order needs no stock — only that the product can still be pre-ordered
                $availableQty = $product?->canPreorder() ? PHP_INT_MAX : 0;
            }

            if (! $product || $availableQty === null || $availableQty < $buyNow['quantity']) {
                session()->forget('buy_now');

                return collect();
            }

            $item = new Cart([
                'product_id' => $product->id,
                'product_variant_combination_id' => $combination?->id,
                'quantity' => $buyNow['quantity'],
            ]);
            $item->setRelation('product', $product);
            if ($combination) {
                $item->setRelation('combination', $combination);
            }

            return collect([$item]);
        }

        if (auth()->check()) {
            return Cart::where('user_id', auth()->id())->with(['product', 'combination.color', 'combination.size'])->get();
        }

        return Cart::where('session_id', session()->getId())->with(['product', 'combination.color', 'combination.size'])->get();
    }

    private function resolveCartCount()
    {
        if (auth()->check()) {
            return Cart::where('user_id', auth()->id())->count();
        }
        return Cart::where('session_id', session()->getId())->count();
    }

    /**
     * Defaults preserve the exact behavior/text this app had before these fields became
     * admin-configurable: name/address/city/phone were hardcoded required, state/zip/email/notes
     * were hardcoded optional. Country has no "mode" of its own (always shown filled-in — see
     * below) and Name's mode can't be changed (an order always needs a name to ship to).
     */
    private const CHECKOUT_FIELD_DEFAULTS = [
        'name'    => ['label' => 'Full Name', 'placeholder' => '', 'mode' => 'required'],
        'phone'   => ['label' => 'Phone', 'placeholder' => '01XXXXXXXXX', 'mode' => 'required'],
        'address' => ['label' => 'Address', 'placeholder' => 'Street address, house number, area...', 'mode' => 'required'],
        'city'    => ['label' => 'City', 'placeholder' => 'Dhaka', 'mode' => 'required'],
        'state'   => ['label' => 'District', 'placeholder' => 'Dhaka', 'mode' => 'optional'],
        'zip'     => ['label' => 'ZIP Code', 'placeholder' => '1207', 'mode' => 'optional'],
        'country' => ['label' => 'Country', 'placeholder' => '', 'mode' => 'optional'],
        'email'   => ['label' => 'Email', 'placeholder' => '', 'mode' => 'optional'],
        'notes'   => ['label' => 'Order Notes', 'placeholder' => 'Any special instructions...', 'mode' => 'optional'],
    ];

    private function resolveCheckoutFields(): array
    {
        $fields = [];

        foreach (self::CHECKOUT_FIELD_DEFAULTS as $key => $default) {
            $fields[$key] = [
                'label' => Setting::get("checkout_label_{$key}", $default['label']),
                'placeholder' => Setting::get("checkout_placeholder_{$key}", $default['placeholder']),
                'mode' => Setting::get("checkout_field_{$key}", $default['mode']),
            ];
        }

        return $fields;
    }

    public function index()
    {
        $cartItems = $this->resolveCheckoutItems();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }
        // switched off / unapproved after it went into the cart, or a price below zero (a seller's
        // variant price was never checked) — never sell those
        if ($bad = $cartItems->first(fn ($item) => ! $item->product || ! $item->product->is_active
                || $item->product->approval_status !== 'approved' || (float) $item->unit_price < 0)) {
            return redirect()->route('cart.index')->with('error', '"' . ($bad->product?->name ?? 'An item') . '" is no longer available — please remove it from your cart to continue.');
        }
        // flash deal per-order cap — the cart checked it when items were added, but not Buy Now or a cart built up over time
        foreach ($cartItems->groupBy('product_id') as $lines) {
            if ($limitError = $lines->first()->product->flashLimitError((int) $lines->sum('quantity'))) {
                return redirect()->route('cart.index')->with('error', '"' . $lines->first()->product->name . '": ' . $limitError);
            }
        }
        // the admin switched one of these to "out of stock" after it went into the cart
        // (a pre-order is exactly how a switched-off product is still sold — never blocked here)
        if (! $this->isPreorder() && $blocked = $cartItems->first(fn ($item) => $item->product?->marked_out_of_stock)) {
            return redirect()->route('cart.index')->with('error', '"' . $blocked->product->name . '" is currently out of stock — please remove it from your cart to continue.');
        }

        $subtotal = $cartItems->sum('subtotal');
        $coupon = session('coupon');
        $promoCode = session('promo_code');
        $discount = $this->computeDiscount($subtotal, $coupon, $promoCode);

        $pointsBalance = auth()->check() ? auth()->user()->points_balance : 0;
        $pointsRedeemed = 0;
        $pointsDiscount = 0;
        if (auth()->check() && session('points_redeemed')) {
            $rate = (float) Setting::get('points.redeem_rate', 1);
            $remaining = max(0, $subtotal - $discount);
            $pointsRedeemed = min((int) session('points_redeemed'), $pointsBalance, (int) floor($remaining / max($rate, 0.01)));
            $pointsDiscount = $pointsRedeemed * $rate;
            $discount += $pointsDiscount;
        }

        $usesZones = ShippingCalculator::usesZones();
        $shippingByZone = [
            'dhaka'         => ShippingCalculator::calculate($subtotal, ShippingCalculator::ZONE_DHAKA),
            'outside_dhaka' => ShippingCalculator::calculate($subtotal, ShippingCalculator::ZONE_OUTSIDE_DHAKA),
        ];
        // a pre-order arrives with the delivery area already picked on the product page
        // Outside Dhaka is pre-selected (most customers are outside Dhaka; it's also the higher
        // charge, so nobody is surprised by the total going up after picking their area)
        // Settings → Shipping → Default Delivery Area; '' = the customer picks (nothing preselected)
        $defaultZone = old('shipping_zone', data_get(session('buy_now'), 'zone') ?: (ShippingCalculator::defaultZone() ?? ''));
        $defaultZone = in_array($defaultZone, [ShippingCalculator::ZONE_DHAKA, ShippingCalculator::ZONE_OUTSIDE_DHAKA], true) ? $defaultZone : '';
        $shipping = $usesZones ? ($shippingByZone[$defaultZone] ?? 0) : ShippingCalculator::calculate($subtotal);

        // Pre-order: only bKash / Nagad, and their fee is on the advance (the delivery charge) — that's all that's paid now
        $isPreorder = $this->isPreorder();
        $paymentMethods = $isPreorder
            ? Product::preorderPaymentMethods()
            : PaymentMethod::where('is_active', true)->orderBy('sort_order')->get();
        $addresses = auth()->check() ? auth()->user()->addresses : collect();
        // pre-order advance = the area's normal delivery rate (even when the order itself ships free)
        $advanceByZone = [
            'dhaka' => self::preorderAdvanceBase(ShippingCalculator::ZONE_DHAKA),
            'outside_dhaka' => self::preorderAdvanceBase(ShippingCalculator::ZONE_OUTSIDE_DHAKA),
        ];
        $flatAdvance = self::preorderAdvanceBase(null);
        $chargeBase = fn ($zoneShipping, $zone = null) => $isPreorder ? ($usesZones ? ($advanceByZone[$zone ?? $defaultZone] ?? 0) : $flatAdvance) : $subtotal - $discount + $zoneShipping;

        $methodCharges = $paymentMethods->mapWithKeys(fn ($m) => [
            $m->slug => $m->calculateCharge($chargeBase($shipping)),
        ]);
        $methodChargesByZone = $usesZones ? [
            'dhaka'         => $paymentMethods->mapWithKeys(fn ($m) => [$m->slug => $m->calculateCharge($chargeBase($shippingByZone['dhaka'], 'dhaka'))]),
            'outside_dhaka' => $paymentMethods->mapWithKeys(fn ($m) => [$m->slug => $m->calculateCharge($chargeBase($shippingByZone['outside_dhaka'], 'outside_dhaka'))]),
        ] : null;

        $base = $subtotal - $discount + $shipping;
        $total = $base;

        $checkoutFields = $this->resolveCheckoutFields();

        // Shared with the client-side fbq('track', 'InitiateCheckout', ..., {eventID}) call in
        // checkout/index.blade.php so Meta dedupes this pixel+CAPI pair into one event.
        $fbInitiateCheckoutEventId = (string) Str::uuid();
        $user = auth()->user();
        ConversionsApi::track(
            eventName: 'InitiateCheckout',
            eventId: $fbInitiateCheckoutEventId,
            customData: [
                'content_ids'  => $cartItems->pluck('product_id')->map(fn ($id) => (string) $id)->values()->all(),
                'content_type' => 'product',
                'num_items'    => (int) $cartItems->sum('quantity'),
                'value'        => (float) $subtotal,
                'currency'     => setting('currency_code', 'BDT'),
            ],
            rawUserFields: $user ? ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone] : [],
        );

        // no-store: this page carries a per-session CSRF token and live cart/pricing state — if
        // a CDN/proxy in front of the site ever cached it (e.g. an overly broad Cloudflare page
        // rule), a later visitor could be served someone else's stale checkout page, which
        // reads to them as a broken "page expired" (419) error on submit.
        return response(view('checkout.index', compact(
            'cartItems', 'subtotal', 'discount', 'shipping', 'total',
            'coupon', 'promoCode', 'addresses', 'paymentMethods', 'methodCharges', 'base',
            'usesZones', 'shippingByZone', 'defaultZone', 'methodChargesByZone',
            'pointsBalance', 'pointsRedeemed', 'pointsDiscount', 'checkoutFields', 'fbInitiateCheckoutEventId', 'isPreorder', 'advanceByZone', 'flatAdvance'
        )))->header('Cache-Control', 'no-store, private, max-age=0');
    }

    /**
     * POST /checkout/lead — the checkout page sends what's typed so far once the phone number is
     * a valid Bangladeshi mobile (debounced, and again on changes). Kept as one row per browser
     * session with a snapshot of the cart, so Admin → Incomplete Checkouts can call them if no
     * order follows. Bots, an empty cart and invalid numbers are quietly ignored.
     */
    public function lead(Request $request)
    {
        if (\App\Models\ActivityLog::automationSignal($request)) {
            return response()->noContent();
        }
        $phone = \App\Support\PhoneValidator::normalize(is_string($request->input('phone')) ? $request->input('phone') : '');
        if (! $phone || \App\Support\PhoneValidator::problem($phone)) {
            return response()->noContent();
        }
        if (\App\Services\AccessGuard::wouldRefuse($request, $phone)) {
            return response()->noContent(); // a blocked person's number isn't a lead to call back
        }
        $items = $this->resolveCheckoutItems();
        if ($items->isEmpty()) {
            return response()->noContent();
        }

        $clean = fn ($key, $max) => is_string($v = $request->input($key)) ? (mb_substr(trim(strip_tags($v)), 0, $max) ?: null) : null;
        $lead = \App\Models\CheckoutLead::where('session_id', session()->getId())
            ->whereIn('status', ['open', 'contacted'])
            ->latest('id')
            ->first() ?? new \App\Models\CheckoutLead(['session_id' => session()->getId(), 'status' => 'open']);

        $lead->fill([
            'user_id' => auth()->id(),
            'name' => $clean('name', 255),
            'phone' => $phone,
            'address' => $clean('address', 500),
            'city' => $clean('city', 100),
            'zone' => in_array($request->input('zone'), ['dhaka', 'outside_dhaka'], true) ? $request->input('zone') : null,
            'items' => $items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'name' => $i->product?->name,
                'variant' => $i->combination?->label,
                'qty' => (int) $i->quantity,
                'price' => (float) $i->unit_price,
                'image' => $i->product?->image,
                'slug' => $i->product?->slug,
            ])->values()->all(),
            'subtotal' => (float) $items->sum('subtotal'),
            'ip_address' => $request->ip(),
            'last_activity_at' => now(),
        ])->save();

        return response()->noContent();
    }

    public function store(Request $request)
    {
        $leadSessionId = session()->getId(); // before any auto-login below changes it
        $guestIdentifier = auth()->check() ? 'checkout:'.auth()->id() : 'checkout:'.session()->getId();
        if (RateLimiter::tooManyAttempts($guestIdentifier, 10)) {
            return back()->withErrors(['error' => 'Too many requests. Please wait a moment.']);
        }
        RateLimiter::hit($guestIdentifier, 60);

        $activeMethodSlugs = PaymentMethod::where('is_active', true)->pluck('slug')->implode(',');

        $checkoutFields = $this->resolveCheckoutFields();
        $fieldRule = fn (string $mode) => $mode === 'required' ? 'required' : 'nullable';
        // Guests are identified/created by phone number at checkout (users.phone is unique),
        // so phone can never actually be optional/hidden for a guest regardless of the setting —
        // the admin setting only takes effect for already-authenticated customers.
        $phoneMode = auth()->check() ? $checkoutFields['phone']['mode'] : 'required';

        $validationRules = [
            'shipping_name' => 'required|string|max:255',
            'shipping_phone' => $fieldRule($phoneMode) . '|string|max:20',
            'shipping_address' => $fieldRule($checkoutFields['address']['mode']) . '|string|max:500',
            'shipping_city' => $fieldRule($checkoutFields['city']['mode']) . '|string|max:100',
            'shipping_state' => $fieldRule($checkoutFields['state']['mode']) . '|string|max:100',
            'shipping_zip' => $fieldRule($checkoutFields['zip']['mode']) . '|string|max:20',
            'shipping_country' => $fieldRule($checkoutFields['country']['mode']) . '|string|max:100',
            'shipping_email' => $fieldRule($checkoutFields['email']['mode']) . '|email|max:255',
            'notes' => $fieldRule($checkoutFields['notes']['mode']) . '|string|max:1000',
            'shipping_zone' => ShippingCalculator::usesZones() ? 'required|in:dhaka,outside_dhaka' : 'nullable|in:dhaka,outside_dhaka',
            'payment_method' => 'required|exists:payment_methods,slug',
            'transaction_id' => 'nullable|string|max:100',
            'sender_number' => 'nullable|string|max:20',
        ];

        $request->validate($validationRules);
        $request->merge(['shipping_phone' => normalize_digits($request->shipping_phone)]);

        // Fake-order guard (Settings → Orders → Phone check): reject non-Bangladeshi/keyboard-mash
        // numbers, and in "otp" mode require the SMS code to have been confirmed for this number.
        if (filled($request->shipping_phone) && \App\Support\PhoneValidator::mode() !== 'off') {
            if ($problem = \App\Support\PhoneValidator::problem($request->shipping_phone)) {
                return back()->withInput()->withErrors(['shipping_phone' => $problem]);
            }
            $request->merge(['shipping_phone' => \App\Support\PhoneValidator::normalize($request->shipping_phone)]);
            if (\App\Http\Controllers\CheckoutPhoneController::required()
                && ! \App\Http\Controllers\CheckoutPhoneController::isVerified($request->shipping_phone)) {
                return back()->withInput()->withErrors(['shipping_phone' => 'Please verify this phone number with the code we send by SMS before placing your order.']);
            }
        }

        // Admin → Block Center: a blocked phone number, device or IP can't order
        if (\App\Services\AccessGuard::refuseOrder($request, $request->shipping_phone)) {
            return back()->withInput()->withErrors(['error' => \App\Services\AccessGuard::message()]);
        }

        // Defense in depth: never persist a value for a field the admin has hidden,
        // regardless of what a crafted request might submit.
        foreach ([
            'state' => 'shipping_state', 'zip' => 'shipping_zip', 'email' => 'shipping_email', 'notes' => 'notes',
            'city' => 'shipping_city', 'address' => 'shipping_address', 'country' => 'shipping_country',
        ] as $field => $inputKey) {
            if ($checkoutFields[$field]['mode'] === 'hidden') {
                $request->merge([$inputKey => null]);
            }
        }

        $paymentMethod = PaymentMethod::where('slug', $request->payment_method)
            ->where('is_active', true)
            ->firstOrFail();

        $isPreorder = $this->isPreorder();
        if ($isPreorder && $paymentMethod->type !== 'mobile_banking') {
            return back()->withInput()->withErrors(['payment_method' => 'For a pre-order, please pay the delivery charge by bKash or Nagad.']);
        }

        if ($paymentMethod->requiresVerification()) {
            $request->validate([
                'transaction_id' => 'required|string|min:6|max:100',
                'sender_number' => 'required|string|max:20',
            ]);
        }

        $isBuyNow = session()->has('buy_now');
        $cartItems = $this->resolveCheckoutItems();

        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }
        // switched off / unapproved after it went into the cart, or a price below zero (a seller's
        // variant price was never checked) — never sell those
        if ($bad = $cartItems->first(fn ($item) => ! $item->product || ! $item->product->is_active
                || $item->product->approval_status !== 'approved' || (float) $item->unit_price < 0)) {
            return redirect()->route('cart.index')->with('error', '"' . ($bad->product?->name ?? 'An item') . '" is no longer available — please remove it from your cart to continue.');
        }
        // flash deal per-order cap — the cart checked it when items were added, but not Buy Now or a cart built up over time
        foreach ($cartItems->groupBy('product_id') as $lines) {
            if ($limitError = $lines->first()->product->flashLimitError((int) $lines->sum('quantity'))) {
                return redirect()->route('cart.index')->with('error', '"' . $lines->first()->product->name . '": ' . $limitError);
            }
        }
        // the admin switched one of these to "out of stock" after it went into the cart
        // (a pre-order is exactly how a switched-off product is still sold — never blocked here)
        if (! $this->isPreorder() && $blocked = $cartItems->first(fn ($item) => $item->product?->marked_out_of_stock)) {
            return redirect()->route('cart.index')->with('error', '"' . $blocked->product->name . '" is currently out of stock — please remove it from your cart to continue.');
        }

        $subtotal = $cartItems->sum('subtotal');
        $coupon = session('coupon');
        $promoCode = session('promo_code');
        $discount = 0;
        $couponCode = null;

        $couponId = null;
        $promoCodeId = null;
        if ($coupon) {
            $couponModel = Coupon::where('code', $coupon)->first();
            if ($couponModel && $couponModel->isValid()) {
                $discount = $couponModel->calculateDiscount($subtotal);
                $couponCode = $couponModel->code;
                $couponId = $couponModel->id;
            }
        } elseif ($promoCode) {
            $promoModel = PromoCode::where('code', $promoCode)->first();
            if ($promoModel && $promoModel->isValid()) {
                $discount = $promoModel->batch->calculateDiscount($subtotal);
                $couponCode = $promoModel->code;
                $promoCodeId = $promoModel->id;
            }
        }

        $pointsRedeemed = 0;
        $pointsDiscountValue = 0;
        if (auth()->check() && session('points_redeemed')) {
            $rate = (float) Setting::get('points.redeem_rate', 1);
            $remaining = max(0, $subtotal - $discount);
            $pointsRedeemed = min((int) session('points_redeemed'), auth()->user()->points_balance, (int) floor($remaining / max($rate, 0.01)));
            $pointsDiscountValue = $pointsRedeemed * $rate;
            $discount += $pointsDiscountValue;
        }

        $shippingZone = ShippingCalculator::usesZones() ? $request->shipping_zone : null;
        $shipping = ShippingCalculator::calculate($subtotal, $shippingZone);
        $base = $subtotal - $discount + $shipping;
        // pre-order: the method's fee applies to what's paid now (the delivery charge), not the whole order
        $advanceBase = $isPreorder ? self::preorderAdvanceBase($shippingZone) : 0;
        $paymentCharge = $paymentMethod->calculateCharge($isPreorder ? $advanceBase : $base);
        $total = $base + $paymentCharge;
        $advance = $isPreorder ? round($advanceBase + $paymentCharge, 2) : 0;

        if ($paymentMethod->min_amount && $total < $paymentMethod->min_amount) {
            return back()->withInput()->withErrors(['payment_method' => "Minimum order amount for {$paymentMethod->name} is ৳{$paymentMethod->min_amount}."]);
        }
        if ($paymentMethod->max_amount && $total > $paymentMethod->max_amount) {
            return back()->withInput()->withErrors(['payment_method' => "Maximum order amount for {$paymentMethod->name} is ৳{$paymentMethod->max_amount}."]);
        }

        // ── Auto-create / find account by phone ──────────────────────────────
        // The order belongs to $orderUser. A phone that already has an account gets the order on
        // that account but the visitor is NOT signed in: typing someone's phone number must never
        // open their account (it used to — any account, admins included). Only a brand-new account,
        // made right here for this visitor, signs in.
        $accountCreated = false;
        $orderUser = auth()->user();
        if (! auth()->check()) {
            $phone = preg_replace('/[^0-9]/', '', normalize_digits($request->shipping_phone));
            // Numbers are now stored in 01XXXXXXXXX form, but older accounts may hold 8801… / +8801… — match all so nobody gets a duplicate account.
            $existingUser = User::whereIn('phone', array_unique([$phone, '88' . $phone, '+88' . $phone, ltrim($phone, '0')]))->first();

            if ($existingUser) {
                $orderUser = $existingUser;
                // Proved the number is theirs with the SMS code in this browser → open their own
                // customer account. Never a staff account, and never on a typed number alone.
                if ($existingUser->role === 'customer' && ($existingUser->is_active ?? true)
                    && CheckoutPhoneController::isVerified($request->shipping_phone)) {
                    Auth::login($existingUser);
                }
            } else {
                $user = User::create([
                    'name' => $request->shipping_name,
                    'phone' => $phone,
                    'email' => $request->shipping_email ?: null,
                    'password' => Hash::make(Str::random(32)),
                    'role' => 'customer',
                    'is_active' => true,
                ]);

                if ($refCode = session('ref_code')) {
                    $referralCode = ReferralCode::where('code', $refCode)->where('user_id', '!=', $user->id)->first();
                    if ($referralCode) {
                        $user->update(['referred_by' => $referralCode->user_id]);
                        $referralCode->increment('total_uses');
                    }
                    session()->forget('ref_code');
                }

                Auth::login($user, true); // remembered: back later on this phone without a password
                $orderUser = $user;
                $accountCreated = true;
                // its password is random — the success page offers to set a real one (SetPasswordController)
                session(['can_set_password' => $user->id]);
            }
        }

        $guestToken = null;
        $stockError = null;
        $discountError = null;

        $placedId = null;
        try {
            $order = DB::transaction(function () use (&$placedId, 
                $request, $cartItems, $subtotal, $discount, $shipping, $shippingZone,
                $paymentCharge, $total, $couponCode, $couponId, $promoCodeId, $pointsRedeemed, $pointsDiscountValue, $paymentMethod, $isBuyNow,
                $guestToken, $isPreorder, $advance, &$stockError, &$discountError, $orderUser
            ) {
            // Row-lock + re-check every cart item's stock before writing anything — without
            // this, two customers checking out the same last unit at the same moment could
            // both pass the earlier (unlocked) check and both succeed, silently overselling
            // it. Mirrors LandingPageController::order()'s identical guard. A pre-order
            // deliberately skips this: that's exactly how a switched-off/zero-stock product
            // is still sold, waiting for the restock.
            if (! $isPreorder) {
                foreach ($cartItems as $item) {
                    // A product already sitting in someone's cart before its vendor got
                    // suspended/rejected must not still be purchasable at checkout — the
                    // storefront listings and the product page both already hide it
                    // (Product::scopeActive(), ProductController::show()), but neither
                    // of those re-runs once an item is already in the cart.
                    if ($item->product->seller_id && $item->product->seller && in_array($item->product->seller->status, ['suspended', 'rejected'], true)) {
                        $stockError = $item->product->name;
                        return null;
                    }

                    if ($item->product->isBundle()) {
                        foreach ($item->product->bundleItems as $bundleItem) {
                            $locked = Product::whereKey($bundleItem->item_product_id)->lockForUpdate()->first();
                            if (! $locked || $bundleItem->quantity * $item->quantity > $locked->stock) {
                                $stockError = $item->product->name;
                                return null;
                            }
                        }
                    } elseif ($item->combination) {
                        $locked = ProductVariantCombination::whereKey($item->product_variant_combination_id)->lockForUpdate()->first();
                        if (! $locked || $item->quantity > $locked->stock) {
                            $stockError = $item->product->name;
                            return null;
                        }
                    } else {
                        $locked = Product::whereKey($item->product_id)->lockForUpdate()->first();
                        if (! $locked || $item->quantity > $locked->available_stock) {
                            $stockError = $item->product->name;
                            return null;
                        }
                    }
                }
            }

            // Atomic, but the affected-row count must actually be checked — otherwise a
            // coupon at its cap still gets its discount applied to every concurrent
            // checkout that raced here, even though the counter itself correctly stops
            // incrementing past max_uses. Two tabs/scripted requests firing the same
            // "first 100 only" code near its limit used to all succeed with the discount.
            if ($couponId) {
                $affected = Coupon::where('id', $couponId)
                    ->where(fn($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
                    ->increment('used_count');
                if (! $affected) {
                    $discountError = 'This coupon has just reached its usage limit. Please remove it and try again.';
                    return null;
                }
            }

            // whereNull('used_at') is the atomic claim — a plain unconditional update here
            // let two concurrent checkouts both pass isValid() and both stamp the same
            // single-use promo code as used (the second write just overwrote the first's
            // order_id), so a single-use code could be redeemed more than once.
            if ($promoCodeId) {
                $claimed = PromoCode::where('id', $promoCodeId)
                    ->whereNull('used_at')
                    ->update(['user_id' => $orderUser?->id, 'used_at' => now()]);
                if (! $claimed) {
                    $discountError = 'This promo code has already been used. Please remove it and try again.';
                    return null;
                }
            }

            // Locked and re-verified against the balance right before spending it — the
            // pre-transaction $pointsRedeemed was computed from an unlocked read, so two
            // tabs/a replayed request could each decrement the same points past zero
            // (points_balance has no DB-level floor), double-discounting off one balance.
            if ($pointsRedeemed > 0) {
                $lockedUser = User::whereKey(auth()->id())->lockForUpdate()->first();
                if (! $lockedUser || $lockedUser->points_balance < $pointsRedeemed) {
                    $discountError = 'Your points balance has changed. Please review your order and try again.';
                    return null;
                }
                $lockedUser->decrement('points_balance', $pointsRedeemed);
            }

            $paymentStatus = 'pending';

            $order = Order::create([
                'user_id' => $orderUser?->id,
                'guest_email' => null,
                'guest_token' => $guestToken,
                'order_number' => Order::generateOrderNumber(),
                'status' => 'pending',
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shipping' => $shipping,
                'tax' => 0,
                'total' => $total,
                'points_redeemed' => $pointsRedeemed,
                'points_discount_value' => $pointsDiscountValue,
                'coupon_code' => $couponCode,
                'payment_method' => $paymentMethod->slug,
                'payment_charge' => $paymentCharge,
                'payment_status' => $paymentStatus,
                'shipping_name' => $request->shipping_name,
                'shipping_phone' => $request->shipping_phone,
                'shipping_address' => $request->shipping_address,
                'shipping_city' => $request->shipping_city,
                'shipping_zone' => $shippingZone,
                'shipping_state' => $request->shipping_state,
                'shipping_zip' => $request->shipping_zip,
                'shipping_country' => $request->shipping_country ?? 'Bangladesh',
                'notes' => $request->notes,
                'is_preorder' => $isPreorder,
                'advance_amount' => $advance,
            ]);

            // No longer rewarded here at placement — Order::boot()'s updated() hook now
            // calls ReferralService::maybeReward() only once payment_status actually
            // reaches "paid" (see that hook's comment for why).

            if ($pointsRedeemed > 0) {
                PointTransaction::create([
                    'user_id' => auth()->id(),
                    'type' => 'redeemed',
                    'points' => -$pointsRedeemed,
                    'order_id' => $order->id,
                    'description' => "Redeemed {$pointsRedeemed} pts on order {$order->order_number}",
                ]);
            }

            if ($promoCodeId) {
                // user_id/used_at were already claimed atomically above — this row is
                // exclusively ours now, just attach the order it was actually used on.
                $promoCode = PromoCode::find($promoCodeId);
                $promoCode->update(['order_id' => $order->id]);
                $promoCode->batch->increment('used_count');
            }

            foreach ($cartItems as $item) {
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product_id,
                    'product_variant_combination_id' => $item->product_variant_combination_id,
                    'variant_label' => $item->combination?->label,
                    'product_name' => $item->product->name,
                    'price' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                    'download_expires_at' => ($item->product->isDigital() && $item->product->download_expiry_days)
                        ? now()->addDays($item->product->download_expiry_days) : null,
                ]);
                if ($isPreorder) {
                    // nothing in stock to take — the order waits for the restock
                } elseif ($item->product->isBundle()) {
                    foreach ($item->product->bundleItems as $bundleItem) {
                        $before = $bundleItem->itemProduct->stock;
                        $bundleItem->itemProduct->decrement('stock', $bundleItem->quantity * $item->quantity);
                        $this->maybeNotifyLowStock($bundleItem->itemProduct, $before);
                    }
                    $item->product->refreshBundleStock();
                } elseif ($item->combination) {
                    // Keep the combination's own stock and the product's denormalized
                    // total (used everywhere else — filters, reports, low-stock) in lockstep.
                    $before = $item->product->stock;
                    $item->combination->decrement('stock', $item->quantity);
                    $item->product->decrement('stock', $item->quantity);
                    $this->maybeNotifyLowStock($item->product, $before);
                } else {
                    $before = $item->product->stock;
                    $item->product->decrement('stock', $item->quantity);
                    $this->maybeNotifyLowStock($item->product, $before);
                }

                $flashProduct = $item->product->activeFlashSaleProduct;
                if ($flashProduct && $flashProduct->isAvailable()) {
                    // remembered on the line so a cancel gives exactly these units back
                    $units = $flashProduct->recordSale($item->quantity);
                    if ($units > 0) {
                        $orderItem->forceFill(['flash_sale_product_id' => $flashProduct->id, 'flash_units' => $units])->saveQuietly();
                    }
                }
            }

            $initialStatus = $paymentMethod->requiresVerification()
                ? 'pending_verification'
                : 'pending';

            $payment = Payment::create([
                'order_id' => $order->id,
                'payment_method_id' => $paymentMethod->id,
                'payment_method_slug' => $paymentMethod->slug,
                'payment_method_name' => $paymentMethod->name,
                'amount' => $isPreorder ? $advance : $total, // pre-order: only the advance is paid now
                'charge' => $paymentCharge,
                'status' => $initialStatus,
                'transaction_id' => $request->transaction_id,
                'sender_number' => $request->sender_number,
                'ip_address' => request()->ip(),
                'user_agent' => substr(request()->userAgent() ?? '', 0, 255),
            ]);

            $order->update(['payment_id' => $payment->id]);

            if ($isBuyNow) {
                session()->forget('buy_now');
            } elseif (auth()->check()) {
                Cart::where('user_id', auth()->id())->delete();
            } else {
                Cart::where('session_id', session()->getId())->delete();
            }

            $placedId = $order->id;

            return $order;
            });
        } catch (\Throwable $e) {
            // A DB deadlock, a lost connection, or any other failure mid-transaction must
            // never reach the customer as a bare/unbranded error page with their typed
            // details gone — report it for us to investigate, and let them simply try again.
            report($e);

            // An after-commit observer (Telegram, CRM, alerts…) failing must not tell the
            // customer their order failed when it was in fact saved — they'd order again.
            $order = ($placedId && DB::transactionLevel() === 0) ? \App\Models\Order::find($placedId) : null;
            if (! $order) {
                return back()->withInput()->withErrors(['error' => 'Something went wrong while placing your order. Please try again — nothing was charged.']);
            }
        }

        if (! $order) {
            if ($discountError) {
                return redirect()->route('cart.index')->with('error', $discountError);
            }

            return redirect()->route('cart.index')->with(
                'error',
                ($stockError ? '"' . $stockError . '"' : 'One or more items in your cart') . ' just went out of stock — please update your cart and try again.'
            );
        }

        session()->forget(['coupon', 'promo_code', 'points_redeemed']);

        // The order log entries the previous ActivityLogger calls produced were all
        // "viewed order #X" — nothing recorded the order actually being placed. Phone
        // goes in properties (not just the description text) so the activity log table
        // can show it as its own column instead of admins having to parse the sentence.
        ActivityLogger::log(
            'order.place',
            "Placed order #{$order->order_number} — {$order->shipping_name}, {$order->shipping_phone}",
            $order,
            ['phone' => $order->shipping_phone, 'name' => $order->shipping_name, 'total' => $order->total]
        );

        // the incomplete-checkout row for this shopper (if any) becomes "Ordered"
        try {
            \App\Models\CheckoutLead::markRecovered($order, $leadSessionId);
        } catch (\Throwable $e) {
            report($e);
        }

        $user = $orderUser;
        NotificationDispatcher::customer('order_placed', $user, [
            'order_number' => $order->order_number,
            'total' => '৳'.number_format($order->total, 2),
            '_order' => $order,
        ]);

        NotificationDispatcher::admin('new_order', [
            'order_number' => $order->order_number,
            'customer' => $request->shipping_name,
            'total' => '৳'.number_format($order->total, 2),
            '_order' => $order,
        ]);

        // this browser placed it — lets a visitor who was not signed in (order on an existing
        // account, see above) see its confirmation page, and nobody else
        session()->push('placed_orders', $order->id);

        LiveVisitorController::markOrdered(); // Admin → Live Visitors funnel

        return redirect()->route('checkout.success', $order->id)
            ->with('account_created', $accountCreated);
    }

    public function success(Order $order)
    {
        // Explicit auth()->check() first — if $order->user_id were ever null
        // (e.g. a legacy or future true-guest order), an unauthenticated visitor's
        // auth()->id() is also null, and `null !== null` would wrongly pass.
        $own = auth()->check() && $order->user_id === auth()->id();
        if (! $own && ! in_array($order->id, (array) session('placed_orders', []), true)) {
            abort(403);
        }
        $order->load('payment', 'items.product');

        $accountCreated = session('account_created') ?? false;

        // Fire the Purchase/conversion event only the first time this order's success
        // page is viewed — a session flag stops a page refresh or revisit from
        // reporting the same sale to GA/Meta multiple times.
        $trackedKey = 'purchase_tracked_' . $order->id;
        $shouldTrackPurchase = !session($trackedKey, false);
        if ($shouldTrackPurchase) {
            session([$trackedKey => true]);
        }

        // Shared with the client-side fbq('track', 'Purchase', ..., {eventID}) call in
        // checkout/success.blade.php so Meta dedupes this pixel+CAPI pair into one event —
        // deterministic (not a fresh uuid) so it's identical if this method somehow runs
        // again for the same order despite the $shouldTrackPurchase guard above.
        $fbPurchaseEventId = 'purchase_' . $order->id;
        if ($shouldTrackPurchase) {
            ConversionsApi::track(
                eventName: 'Purchase',
                eventId: $fbPurchaseEventId,
                customData: [
                    'content_ids'  => $order->items->map(fn ($item) => (string) $item->product_id)->values()->all(), // product ID, same as the pixel/catalog
                    'content_type' => 'product',
                    'value'        => (float) $order->total,
                    'currency'     => setting('currency_code', 'BDT'),
                ],
                rawUserFields: [
                    'name'    => $order->shipping_name,
                    'email'   => $order->user?->email,
                    'phone'   => $order->shipping_phone,
                    'city'    => $order->shipping_city,
                    'state'   => $order->shipping_state,
                    'zip'     => $order->shipping_zip,
                    'country' => $order->shipping_country,
                ],
            );
        }

        return view('checkout.success', compact('order', 'accountCreated', 'shouldTrackPurchase', 'fbPurchaseEventId'));
    }

    public function guestTrack(string $order_number, string $token)
    {
        // Bug fix: order_number/token are route segments, not query/body input, so validating
        // them via $request->validate() (which checks $request->all() = query + body only)
        // always failed with "required" and silently bounced every visitor here to the
        // homepage — this link has never actually worked. Route parameters arrive as plain
        // strings already, so no separate validation step is needed before the lookup below.
        $order = Order::where('order_number', $order_number)
            ->where('guest_token', $token)
            ->firstOrFail();

        $order->load('items.product', 'payment');

        return view('orders.guest-track', compact('order'));
    }

    public function guestTrackForm()
    {
        return view('orders.guest-track-form');
    }

    public function guestTrackLookup(Request $request)
    {
        // Order number AND the phone (or email) used for it — the order number alone is not
        // enough, so nobody can open an order by guessing/seeing its number. Phone works too
        // because most customers order with only a phone number and have no email.
        $request->validate([
            'order_number' => 'required|string|max:40',
            'contact' => 'nullable|string|max:120',
            'shipping_email' => 'nullable|string|max:120', // older form / links
        ]);

        $contact = trim((string) ($request->input('contact') ?: $request->input('shipping_email')));
        $order = $contact === '' ? null : Order::where('order_number', trim($request->order_number))->first();
        $fail = fn () => back()->withInput()->withErrors(['order_number' => 'No order found matching that order number and phone number / email.']);

        if (! $order) {
            return $fail();
        }

        if (str_contains($contact, '@')) {
            $matches = strcasecmp((string) $order->guest_email, $contact) === 0
                || ($order->user && strcasecmp((string) $order->user->email, $contact) === 0);
        } else {
            $typed = \App\Support\PhoneValidator::normalize($contact);
            $matches = $typed !== null && $typed === \App\Support\PhoneValidator::normalize($order->shipping_phone);
        }

        if (! $matches) {
            return $fail();
        }

        if (auth()->check() && auth()->id() === $order->user_id) {
            return redirect()->route('orders.show', $order);
        }

        // Shown straight away — the order may sit in an account this browser isn't signed into
        // (orders.show would just ask for a login). Delivered orders show the review button.
        $order->load('items.product', 'payment');

        return view('orders.guest-track', compact('order'));
    }

    private function computeDiscount(float $subtotal, ?string $coupon, ?string $promoCode = null): float
    {
        if ($coupon) {
            $model = Coupon::where('code', $coupon)->first();
            if ($model && $model->isValid()) {
                return $model->calculateDiscount($subtotal);
            }
        }

        if ($promoCode) {
            $model = PromoCode::where('code', $promoCode)->first();
            if ($model && $model->isValid()) {
                return $model->batch->calculateDiscount($subtotal);
            }
        }

        return 0;
    }

    private function maybeNotifyLowStock(Product $product, float $before): void
    {
        $threshold = $product->low_stock_threshold;
        $after = $product->stock;

        if ($before > $threshold && $after <= $threshold) {
            NotificationDispatcher::admin('low_stock', [
                'product_name' => $product->name,
                'sku' => $product->sku,
                'stock' => $after,
            ]);
        }
    }
}
