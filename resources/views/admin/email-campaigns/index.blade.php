@extends('layouts.admin')
@section('title', 'Email Campaigns')

@section('content')
@php
    $openRate = $stats['emails_sent'] ? round($stats['opened'] / $stats['emails_sent'] * 100, 1) : 0;
    $clickRate = $stats['emails_sent'] ? round($stats['clicked'] / $stats['emails_sent'] * 100, 1) : 0;
@endphp
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">Email Campaigns</h1>
        <p class="text-sm text-gray-500 mt-0.5">Design, preview and send emails to your customers — and see who opened, clicked and messaged you on WhatsApp.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.email-campaigns.account') }}" class="px-4 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200 hover:ring-indigo-400 transition">Sending account{{ \App\Services\EmailCampaigns\CampaignMailer::enabled() ? ' ✓' : '' }}</a>
        <a href="{{ route('admin.email-campaigns.suppressions') }}" class="px-4 py-2 rounded-xl text-sm font-medium bg-white dark:bg-gray-900 ring-1 ring-gray-200 dark:ring-gray-700 text-gray-700 dark:text-gray-200 hover:ring-indigo-400 transition">Do-not-email list ({{ number_format($stats['suppressed']) }})</a>
        <a href="{{ route('admin.email-campaigns.create') }}" class="flex items-center gap-2 bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-indigo-700 transition">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            New Campaign
        </a>
    </div>
</div>

<div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3 mb-6">
    @foreach([
        ['Campaigns', number_format($stats['total']), 'text-gray-800 dark:text-gray-100', $stats['draft'] . ' draft · ' . $stats['scheduled'] . ' scheduled'],
        ['Sent campaigns', number_format($stats['sent']), 'text-green-600', ''],
        ['Emails delivered', number_format($stats['emails_sent']), 'text-indigo-600', ''],
        ['Opened', $openRate . '%', 'text-sky-600', number_format($stats['opened']) . ' people'],
        ['Clicked', $clickRate . '%', 'text-emerald-600', number_format($stats['clicked']) . ' people'],
        ['Do-not-email', number_format($stats['suppressed']), 'text-gray-500', 'unsubscribed / bounced'],
    ] as [$label, $value, $color, $sub])
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-4">
        <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1">{{ $label }}</p>
        <p class="text-2xl font-bold {{ $color }}">{{ $value }}</p>
        @if($sub)<p class="text-[11px] text-gray-400 mt-0.5">{{ $sub }}</p>@endif
    </div>
    @endforeach
</div>

@if($campaigns->isEmpty())
    <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-6 mb-6">
        <h2 class="font-semibold text-gray-800 dark:text-gray-100">Start from a template</h2>
        <p class="text-sm text-gray-500 mb-4">Pick one, add your products and WhatsApp button, preview on a phone, send yourself a test.</p>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach(\App\Services\EmailCampaigns\EmailDesign::templates() as $key => $t)
                <a href="{{ route('admin.email-campaigns.create', ['template' => $key]) }}" class="rounded-xl ring-1 ring-gray-200 dark:ring-gray-700 hover:ring-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-500/10 p-4 transition">
                    <span class="block text-sm font-semibold text-gray-800 dark:text-gray-100">{{ $t['name'] }}</span>
                    <span class="block text-xs text-gray-500 mt-1 truncate">{{ $t['subject'] ?: 'Start from scratch' }}</span>
                </a>
            @endforeach
        </div>
    </div>
@endif

<div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 dark:bg-gray-800/60 border-b border-gray-100 dark:border-gray-800">
            <tr class="text-xs text-gray-500 uppercase tracking-wider">
                <th class="px-6 py-3 text-left">Campaign</th>
                <th class="px-6 py-3 text-left">Recipients</th>
                <th class="px-6 py-3 text-center">Status</th>
                <th class="px-6 py-3 text-center">Delivered</th>
                <th class="px-6 py-3 text-center">Opened</th>
                <th class="px-6 py-3 text-center">Clicked</th>
                <th class="px-6 py-3 text-left">Date</th>
                <th class="px-6 py-3 text-center">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
            @forelse($campaigns as $campaign)
            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40 transition">
                <td class="px-6 py-4">
                    <a href="{{ route('admin.email-campaigns.show', $campaign) }}" class="font-medium text-gray-800 dark:text-gray-100 hover:text-indigo-600">{{ $campaign->name }}</a>
                    <p class="text-xs text-gray-400 mt-0.5 truncate max-w-xs">{{ $campaign->subject }}</p>
                </td>
                <td class="px-6 py-4 text-sm text-gray-600 dark:text-gray-300">
                    <p>{{ $campaign->recipientLabel() }}</p>
                    <p class="text-xs text-gray-400">{{ number_format($campaign->recipient_count) }} people</p>
                </td>
                <td class="px-6 py-4 text-center">
                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $campaign->status_badge }}">{{ ucfirst($campaign->status) }}</span>
                </td>
                <td class="px-6 py-4 text-center">
                    @if($campaign->sent_count || $campaign->failed_count)
                        <p class="font-semibold text-green-600">{{ number_format($campaign->sent_count) }}</p>
                        @if($campaign->failed_count > 0)<p class="text-xs text-red-500">{{ number_format($campaign->failed_count) }} not delivered</p>@endif
                    @else <span class="text-gray-400">—</span> @endif
                </td>
                <td class="px-6 py-4 text-center">@if($campaign->sent_count)<span class="font-semibold text-sky-600">{{ $campaign->rate($campaign->opened_count) }}%</span>@else<span class="text-gray-400">—</span>@endif</td>
                <td class="px-6 py-4 text-center">@if($campaign->sent_count)<span class="font-semibold text-emerald-600">{{ $campaign->rate($campaign->clicked_count) }}%</span>@else<span class="text-gray-400">—</span>@endif</td>
                <td class="px-6 py-4 text-xs text-gray-500">
                    @if($campaign->sent_at)
                    <p>Sent {{ site_time($campaign->sent_at)->format('M d, Y') }}</p>
                    @elseif($campaign->scheduled_at)
                    <p>Scheduled {{ site_time($campaign->scheduled_at)->format('M d, Y H:i') }}</p>
                    @else
                    <p>{{ site_time($campaign->created_at)->format('M d, Y') }}</p>
                    @endif
                </td>
                <td class="px-6 py-4">
                    <div class="flex items-center justify-center gap-3">
                        <a href="{{ route('admin.email-campaigns.show', $campaign) }}" class="text-indigo-600 hover:text-indigo-800 text-xs font-medium">Report</a>
                        @if($campaign->editable())
                        <a href="{{ route('admin.email-campaigns.edit', $campaign) }}" class="text-gray-500 hover:text-gray-700 text-xs font-medium">Edit</a>
                        @endif
                        <form action="{{ route('admin.email-campaigns.duplicate', $campaign) }}" method="POST">@csrf<button class="text-gray-500 hover:text-gray-700 text-xs font-medium">Copy</button></form>
                        <form action="{{ route('admin.email-campaigns.destroy', $campaign) }}" method="POST" onsubmit="return uiConfirm(event, 'Delete this campaign and its report?')">
                            @csrf @method('DELETE')
                            <button class="text-red-500 hover:text-red-700 text-xs font-medium">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="px-6 py-14 text-center text-gray-400">No campaigns yet. <a href="{{ route('admin.email-campaigns.create') }}" class="text-indigo-600">Create your first campaign</a></td></tr>
            @endforelse
        </tbody>
    </table>
    @if($campaigns->hasPages())<div class="px-6 py-4 border-t border-gray-100 dark:border-gray-800">{{ $campaigns->links() }}</div>@endif
</div>
@endsection
