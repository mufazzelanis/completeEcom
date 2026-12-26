{{-- What one history row changed. $c = decoded changes, $catalog = PermissionCatalog::all() --}}
@php
    $nice = function ($v) use ($catalog) {
        $name = strtok((string) $v, ' ');
        return isset($catalog[$name]) ? $catalog[$name]['module_label'] . ' › ' . $catalog[$name]['label'] . mb_substr((string) $v, mb_strlen($name)) : (string) $v;
    };
    $val = fn ($v) => is_bool($v) ? ($v ? 'yes' : 'no') : (($v === null || $v === '') ? 'none' : (string) $v);
    $groups = ['added' => ['Allowed', 'green'], 'granted' => ['Given', 'green'], 'roles_added' => ['Extra role', 'green'], 'removed' => ['Removed', 'red'], 'denied' => ['Taken away', 'red'], 'roles_removed' => ['Extra role removed', 'red'], 'back_to_role' => ['Back to role default', 'gray']];
@endphp
<div class="space-y-1.5 text-xs">
    @foreach($c['fields'] ?? [] as $k => [$a, $b])
        <p class="text-gray-600"><span class="font-medium text-gray-700">{{ ['display_name' => 'Name', 'parent_id' => 'Inherits from', 'can_access_admin' => 'Admin panel', 'role' => 'Main role'][$k] ?? ucfirst(str_replace('_', ' ', $k)) }}:</span> {{ $val($a) }} → {{ $val($b) }}</p>
    @endforeach
    @if(!empty($c['from']))<p class="text-gray-600">Copied from {{ $c['from'] }}</p>@endif
    @if(!empty($c['parent']))<p class="text-gray-600">Inherits from {{ $c['parent'] }}</p>@endif
    @if(!empty($c['users_moved_to_customer']))<p class="text-gray-600">{{ $c['users_moved_to_customer'] }} user(s) moved to Customer</p>@endif
    @foreach($groups as $g => [$label, $color])
        @if(!empty($c[$g]))
            <details @if(count($c[$g]) <= 4) open @endif>
                <summary @class(['cursor-pointer font-medium', 'text-green-700' => $color === 'green', 'text-red-700' => $color === 'red', 'text-gray-600' => $color === 'gray'])>{{ $label }}: {{ count($c[$g]) }}</summary>
                <p class="text-gray-600 mt-1 leading-relaxed">{{ implode(', ', array_map($nice, $c[$g])) }}</p>
            </details>
        @endif
    @endforeach
</div>
