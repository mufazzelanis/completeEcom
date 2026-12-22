@extends('layouts.app')
@section('title', $done ? 'Unsubscribed' : 'Unsubscribe')

@section('content')
<div class="max-w-lg mx-auto px-4 py-20 text-center">
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-10">
        <div class="w-14 h-14 bg-gray-100 dark:bg-gray-800 rounded-full flex items-center justify-center mx-auto mb-4">
            <svg class="w-7 h-7 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $done ? 'M5 13l4 4L19 7' : 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z' }}"/></svg>
        </div>
        @if($done)
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100 mb-2">You've been unsubscribed</h1>
            <p class="text-gray-500 text-sm">{{ $email ? $email . ' won\'t' : 'You won\'t' }} receive promotional emails from us anymore. You'll still get order, delivery and support emails.</p>
            <p class="text-gray-500 text-sm mt-2">আপনাকে আর প্রোমোশনাল ইমেইল পাঠানো হবে না। অর্ডার ও ডেলিভারির ইমেইল আগের মতোই পাবেন।</p>
        @else
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100 mb-2">Stop promotional emails?</h1>
            <p class="text-gray-500 text-sm">{{ $email ? 'For ' . $email . '. ' : '' }}You'll still get order, delivery and support emails.</p>
            <form method="POST" action="{{ route('email.campaign.unsubscribe.confirm', $token) }}" class="mt-6">
                @csrf
                <button type="submit" class="bg-gray-900 dark:bg-white dark:text-gray-900 text-white px-6 py-2.5 rounded-xl text-sm font-semibold hover:opacity-90 transition">Unsubscribe / আনসাবস্ক্রাইব</button>
            </form>
        @endif
        <a href="{{ route('home') }}" class="inline-block mt-6 text-sm font-semibold text-indigo-600 hover:underline">Back to the shop</a>
    </div>
</div>
@endsection
