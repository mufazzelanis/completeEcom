@extends('layouts.admin')
@section('title', 'Do-not-email list')

@section('content')
@php $reasons = \App\Models\EmailSuppression::REASONS; @endphp
<div class="flex flex-wrap items-center gap-4 mb-5">
    <a href="{{ route('admin.email-campaigns.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center gap-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg> Campaigns
    </a>
    <div>
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">Do-not-email list</h1>
        <p class="text-xs text-gray-500">Campaigns always skip these addresses. Mailing people who unsubscribed or whose address bounces is the fastest way to land in spam.</p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-[360px_minmax(0,1fr)] gap-5 items-start">
    <form action="{{ route('admin.email-campaigns.suppressions.store') }}" method="POST" class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm p-5 space-y-3">
        @csrf
        <h2 class="font-semibold text-gray-800 dark:text-gray-100">Add addresses</h2>
        <p class="text-xs text-gray-500">Got "Undelivered Mail Returned to Sender" emails after a campaign? Paste those addresses here as <b>Bounced</b>. One per line, or separated by commas.</p>
        <textarea name="emails" rows="7" required placeholder="someone@example.com&#10;other@example.com" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm font-mono">{{ old('emails') }}</textarea>
        @error('emails')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
        <select name="reason" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-2 text-sm">
            @foreach($reasons as $key => $label)
                <option value="{{ $key }}" @selected(old('reason', 'bounced') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold py-2.5">Add to the list</button>
    </form>

    <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-5 pt-5 pb-3 flex flex-wrap items-center gap-3">
            <h2 class="font-semibold text-gray-800 dark:text-gray-100">{{ number_format($rows->total()) }} {{ Str::plural('address', $rows->total()) }}</h2>
            <form method="GET" class="ml-auto"><input type="search" name="q" value="{{ $q }}" placeholder="Search email" class="rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-3 py-1.5 text-sm"></form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800/60 text-xs text-gray-500 uppercase tracking-wider">
                    <tr><th class="px-5 py-2 text-left">Email</th><th class="px-5 py-2 text-left">Reason</th><th class="px-5 py-2 text-left">Added</th><th class="px-5 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-gray-50 dark:divide-gray-800">
                    @forelse($rows as $row)
                        <tr>
                            <td class="px-5 py-2.5"><p class="font-medium text-gray-800 dark:text-gray-100 break-all">{{ $row->email }}</p>@if($row->note)<p class="text-xs text-gray-400">{{ $row->note }}</p>@endif</td>
                            <td class="px-5 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ ['unsubscribed' => 'bg-gray-100 text-gray-600', 'bounced' => 'bg-red-100 text-red-600', 'complained' => 'bg-orange-100 text-orange-700', 'manual' => 'bg-slate-100 text-slate-600 dark:bg-gray-800 dark:text-gray-300'][$row->reason] ?? 'bg-gray-100 text-gray-600' }}">{{ $reasons[$row->reason] ?? ucfirst($row->reason) }}</span></td>
                            <td class="px-5 py-2.5 text-xs text-gray-500">{{ site_time($row->created_at)->format('M d, Y') }}</td>
                            <td class="px-5 py-2.5 text-right">
                                <form action="{{ route('admin.email-campaigns.suppressions.destroy', $row) }}" method="POST" onsubmit="return uiConfirm(event, @js('Allow ' . $row->email . ' to receive campaigns again?' . ($row->reason === 'unsubscribed' ? ' They unsubscribed themselves — only do this if they asked.' : '')))">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-medium text-red-500 hover:text-red-700">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-12 text-center text-gray-400">The list is empty — nobody has unsubscribed or bounced yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div class="px-5 py-3 border-t border-gray-100 dark:border-gray-800">{{ $rows->links() }}</div>@endif
    </section>
</div>
@endsection
