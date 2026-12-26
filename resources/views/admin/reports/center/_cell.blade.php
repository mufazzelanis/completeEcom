{{-- One report table cell. $v = value, $f = format, $row = the row (for links). --}}
@php $txt = \App\Reports\Support\Fmt::value($v, $f); @endphp
@switch($f)
    @case('order')
        @if(data_get($row, 'order_id'))
            <a href="{{ route('admin.orders.show', data_get($row, 'order_id')) }}" class="font-medium text-indigo-600 hover:underline whitespace-nowrap">{{ $txt }}</a>
        @else
            {{ $txt }}
        @endif
        @break
    @case('product')
        @if(data_get($row, 'product_id'))
            <a href="{{ route('admin.products.edit', data_get($row, 'product_id')) }}" class="text-gray-800 hover:text-indigo-600 hover:underline">{{ $txt }}</a>
        @else
            {{ $txt }}
        @endif
        @break
    @case('customer')
        @if($v)
            <a href="{{ route('admin.reports.show', ['customers', 'customer-order-history']) }}?q={{ urlencode((string) $v) }}" class="text-indigo-600 hover:underline whitespace-nowrap" title="Order history">{{ $txt }}</a>
        @else
            —
        @endif
        @break
    @case('status')
        @php $c = \App\Reports\Support\Fmt::statusColor((string) $v); @endphp
        <span @class([
            'inline-flex px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap',
            'bg-green-100 text-green-700' => $c === 'green', 'bg-amber-100 text-amber-700' => $c === 'amber',
            'bg-blue-100 text-blue-700' => $c === 'blue', 'bg-indigo-100 text-indigo-700' => $c === 'indigo',
            'bg-red-100 text-red-700' => $c === 'red', 'bg-gray-100 text-gray-600' => $c === 'gray',
        ])>{{ $txt }}</span>
        @break
    @case('money')
        <span class="whitespace-nowrap tabular-nums {{ (float) $v < 0 ? 'text-red-600' : '' }}">{{ $txt }}</span>
        @break
    @default
        {{ $txt }}
@endswitch
