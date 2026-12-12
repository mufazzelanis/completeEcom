{{-- Tick boxes for what was recorded about one order / visitor / attempt. $options: BlockTargets::options().
     Needs an Alpine parent with { targets: [] }. --}}
@php
    $icons = ['device' => '📱', 'phone' => '☎️', 'ip' => '🌐'];
    $names = ['device' => 'Device', 'phone' => 'Phone number', 'ip' => 'IP address'];
@endphp
<div class="space-y-2">
    @foreach($options as $type => $o)
        @php $s = $o['stats']; @endphp
        <label class="flex items-start gap-3 rounded-xl border p-3 cursor-pointer transition"
               :class="targets.includes('{{ $type }}') ? 'border-orange-400 bg-orange-50 dark:bg-orange-950/30' : 'border-gray-200 dark:border-gray-700'">
            <input type="checkbox" name="targets[]" value="{{ $type }}" x-model="targets" class="mt-0.5 rounded text-orange-600 focus:ring-orange-500">
            <span class="min-w-0 flex-1">
                <span class="flex flex-wrap items-center gap-x-2 text-xs text-gray-500 dark:text-gray-400">{{ $icons[$type] }} {{ $names[$type] }}
                    @if($o['blocked'])<span class="rounded-full px-1.5 py-0.5 font-bold text-white" style="background:#dc2626;font-size:10px">BLOCKED</span>@endif
                </span>
                <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100 break-words {{ $type === 'device' ? '' : 'font-mono' }}">{{ $o['label'] }}</span>
                <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ $o['hint'] }}</span>
                @if($s['orders'])
                    <span class="block text-xs mt-1 {{ $o['shared'] ? 'font-semibold' : 'text-gray-500 dark:text-gray-400' }}" @if($o['shared']) style="color:#d97706" @endif>
                        {{ $o['shared'] ? '⚠️ ' : '' }}90 days: {{ $s['orders'] }} {{ Str::plural('order', $s['orders']) }}, {{ $s['delivered'] }} delivered{{ $type !== 'phone' ? ', ' . $s['phones'] . ' phone ' . Str::plural('number', $s['phones']) : '' }}{{ $o['shared'] ? ' — real customers may share it' : '' }}
                    </span>
                @endif
            </span>
        </label>
    @endforeach
    @if(! empty($options['device']) && $hasFingerprint)
        <label x-show="targets.includes('device')" class="flex items-start gap-2 px-1 text-xs text-gray-600 dark:text-gray-400 cursor-pointer">
            <input type="checkbox" name="strict" value="1" class="mt-0.5 rounded text-orange-600 focus:ring-orange-500">
            <span><b>Strict:</b> also refuse orders from any phone with the same model and settings, on any network. Catches a cleared browser, but can also stop a real customer with the same phone.</span>
        </label>
    @endif
</div>
