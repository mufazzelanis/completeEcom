@extends('layouts.app')
@section('title', 'Order Details')

@section('content')
<div class="max-w-4xl mx-auto px-4 py-8">
    <div class="flex items-center space-x-4 mb-8">
        <a href="{{ route('orders.index') }}" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-gray-900 break-all">{{ $order->order_number }}</h1>
            <p class="text-sm text-gray-500">Placed on {{ $order->created_at->format('M d, Y h:i A') }}</p>
        </div>
        <span class="px-3 py-1 rounded-full text-sm font-semibold {{ $order->status_badge }} capitalize ml-auto">
            {{ $order->status }}
        </span>
    </div>

    @if(! in_array($order->status, ['delivered', 'cancelled', 'refunded'], true))@include('partials.push.opt-in', ['class' => 'mb-6'])@endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="md:col-span-2 space-y-6">
            <!-- Order Items -->
            <div class="bg-white rounded-2xl shadow-sm p-6">
                <h2 class="font-semibold text-gray-800 mb-4">Order Items</h2>
                <div class="space-y-4">
                    @foreach($order->items as $item)
                        <div class="flex items-center space-x-4">
                            <div class="w-16 h-16 bg-gray-100 rounded-xl overflow-hidden flex-shrink-0 p-1.5">
                                @if($item->product && $item->product->image)
                                    <img src="{{ image_thumb($item->product->image, 200) }}" alt="" loading="lazy" class="w-full h-full object-contain">
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-gray-800 text-sm break-words">{{ $item->product_name }}</p>
                                @if($item->variant_label)
                                    <p class="text-gray-500 text-xs">{{ $item->variant_label }}</p>
                                @endif
                                <p class="text-gray-400 text-xs">৳{{ number_format($item->price) }} × {{ $item->quantity }}</p>
                                @if($item->product?->isDigital())
                                    <a href="{{ route('orders.download', [$order, $item]) }}" data-turbo="false" class="inline-flex items-center gap-1 text-orange-600 hover:text-orange-800 text-xs font-semibold mt-1">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-8-3V4m0 12l-4-4m4 4l4-4"/></svg>
                                        Download
                                    </a>
                                    @if($item->download_expires_at)
                                        <span class="text-gray-400 text-[11px] ml-1">(until {{ $item->download_expires_at->format('M d, Y') }})</span>
                                    @endif
                                    @if($item->download_count > 0)
                                        <span class="text-gray-400 text-[11px] ml-1">· downloaded {{ $item->download_count }}×</span>
                                    @endif
                                @endif
                            </div>
                            <p class="font-bold text-gray-900">৳{{ number_format($item->subtotal) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Shipping Info -->
            <div class="bg-white rounded-2xl shadow-sm p-6">
                <h2 class="font-semibold text-gray-800 mb-4">Shipping Address</h2>
                <div class="text-sm text-gray-600 space-y-1">
                    <p class="font-semibold text-gray-800">{{ $order->shipping_name }}</p>
                    <p>{{ $order->shipping_phone }}</p>
                    <p>{{ $order->shipping_address }}</p>
                    <p>{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_zip }}</p>
                    <p>{{ $order->shipping_country }}</p>
                </div>
            </div>
        </div>

        <!-- Summary -->
        <div class="space-y-6">
            <div class="bg-white rounded-2xl shadow-sm p-6">
                <h2 class="font-semibold text-gray-800 mb-4">Payment Summary</h2>
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between text-gray-600"><span>Subtotal</span><span>৳{{ number_format($order->subtotal) }}</span></div>
                    @if(($order->discount - $order->points_discount_value) > 0)
                        <div class="flex justify-between text-green-600"><span>Discount</span><span>-৳{{ number_format($order->discount - $order->points_discount_value) }}</span></div>
                    @endif
                    @if($order->points_discount_value > 0)
                        <div class="flex justify-between text-green-600"><span>Points Redeemed ({{ number_format($order->points_redeemed) }} pts)</span><span>-৳{{ number_format($order->points_discount_value) }}</span></div>
                    @endif
                    <div class="flex justify-between text-gray-600"><span>Shipping</span><span>৳{{ number_format($order->shipping) }}</span></div>
                    <div class="border-t border-gray-100 pt-2 flex justify-between font-bold text-gray-900">
                        <span>Total</span><span>৳{{ number_format($order->total) }}</span>
                    </div>
                </div>
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Payment</span>
                        <span class="font-medium capitalize">{{ $order->payment_method === 'cod' ? 'Cash on Delivery' : strtoupper($order->payment_method) }}</span>
                    </div>
                    <div class="flex justify-between text-sm mt-2">
                        <span class="text-gray-500">Payment Status</span>
                        <span class="capitalize font-medium {{ $order->payment_status === 'paid' ? 'text-green-600' : 'text-yellow-600' }}">{{ $order->payment_status }}</span>
                    </div>
                </div>
            </div>

            {{-- Pending only — once it's Processing, packing has likely already started, so
                 self-cancel stops here and it becomes a support conversation instead. --}}
            @if($order->status === 'pending')
                <form action="{{ route('orders.cancel', $order->id) }}" method="POST">
                    @csrf
                    <button type="submit" onclick="return uiConfirm(event, 'Cancel this order?')"
                        class="w-full border border-red-300 text-red-600 py-2.5 rounded-xl text-sm font-medium hover:bg-red-50 transition">
                        Cancel Order
                    </button>
                </form>
            @endif

            @if(in_array($order->status, ['delivered', 'completed']))
                {{-- Same no-login review page the post-delivery SMS/email links to --}}
                <a href="{{ $order->reviewUrl() }}"
                    class="flex items-center justify-center w-full bg-orange-700 text-white py-2.5 rounded-xl text-sm font-semibold hover:brightness-110 transition mb-3">
                    ⭐ Rate your products
                </a>
                @if($existingReturn)
                    <a href="{{ route('account.returns.show', $existingReturn) }}" class="block bg-gray-50 hover:bg-gray-100 transition rounded-xl p-4 text-center">
                        <p class="text-xs text-gray-500 mb-1">Return Request</p>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $existingReturn->statusBadge() }}">
                            {{ $existingReturn->statusLabel() }}
                        </span>
                        <p class="text-xs text-gray-400 mt-1">{{ $existingReturn->return_number }}</p>
                    </a>
                @else
                    <a href="{{ route('orders.return.create', $order) }}"
                        class="flex items-center justify-center w-full border border-gray-300 text-gray-700 py-2.5 rounded-xl text-sm font-medium hover:bg-gray-50 transition">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                        Request Return
                    </a>
                @endif
            @endif

            {{-- one tap to buy the same things again (in-stock items go to the cart) --}}
            @if($order->status !== 'pending')
                <form action="{{ route('orders.reorder', $order) }}" method="POST" class="mt-3" data-show-loader data-loader-message="Adding to your cart&hellip;">
                    @csrf
                    <button type="submit" class="flex items-center justify-center gap-2 w-full py-2.5 rounded-xl text-sm font-semibold text-white transition hover:brightness-110" style="background: linear-gradient(135deg, #4f46e5, #7c3aed);">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Order again
                    </button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
