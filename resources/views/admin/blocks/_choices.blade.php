{{-- Scope + duration + reason: shared by the Block Center form and the order page's Device box.
     Needs an Alpine parent with { scope, days }. $showScope: Alpine expression, false = phone only. --}}
@php $showScope ??= 'true'; @endphp
<fieldset x-show="{{ $showScope }}">
    <legend class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1.5">What to block</legend>
    <div class="grid grid-cols-2 gap-2">
        @foreach(['orders' => ['Orders only', 'Can look around, but every order is refused', '#d97706'], 'site' => ['Whole site', 'Every page says "not available"', '#dc2626']] as $val => [$title, $text, $hex])
            <label class="relative cursor-pointer rounded-xl border-2 p-3 transition focus-within:ring-2 focus-within:ring-orange-500/40"
                   :style="scope === '{{ $val }}' ? 'border-color:{{ $hex }};background:{{ $hex }}12' : 'border-color:rgba(148,163,184,.3)'">
                <input type="radio" name="scope" value="{{ $val }}" x-model="scope" class="sr-only">
                <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $title }}</span>
                <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5 leading-snug">{{ $text }}</span>
            </label>
        @endforeach
    </div>
</fieldset>
<fieldset>
    <legend class="text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1.5">For how long</legend>
    <div class="flex flex-wrap gap-1.5">
        @foreach(\App\Http\Controllers\Admin\AccessBlockController::DURATIONS as $d => $name)
            <label class="relative cursor-pointer rounded-full px-3 py-1.5 text-xs font-semibold transition focus-within:ring-2 focus-within:ring-orange-500/40"
                   :class="days == {{ $d }} ? 'bg-orange-600 text-white' : 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300'">
                <input type="radio" name="days" value="{{ $d }}" x-model="days" class="sr-only">{{ $name }}
            </label>
        @endforeach
    </div>
</fieldset>
<div>
    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-300">Reason <span class="font-normal text-gray-400">(only you see it)</span>
        <input type="text" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="e.g. fake orders, competitor"
               class="mt-1.5 w-full font-normal border border-gray-200 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
    </label>
</div>
