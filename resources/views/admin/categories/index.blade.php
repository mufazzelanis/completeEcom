@extends('layouts.admin')
@section('title', 'Categories')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <p class="text-sm text-gray-500">Manage product categories — nest as many levels deep as you need: category → subcategory → sub-subcategory → ...</p>
    <a href="{{ route('admin.categories.create') }}" class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-medium hover:bg-indigo-700 transition flex items-center space-x-2">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span>Add Category</span>
    </a>
</div>

<div class="bg-white rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full">
        <thead class="bg-gray-50 border-b border-gray-100">
            <tr class="text-xs text-gray-500 uppercase tracking-wider">
                <th class="px-6 py-3 text-left w-16">Order</th>
                <th class="px-6 py-3 text-left">Name</th>
                <th class="px-6 py-3 text-left">Path</th>
                <th class="px-6 py-3 text-center">Direct children</th>
                <th class="px-6 py-3 text-center">Products</th>
                <th class="px-6 py-3 text-center">Status</th>
                <th class="px-6 py-3 text-center">Approval</th>
                <th class="px-6 py-3 text-center">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            @forelse($categories as $category)
                {{-- depth 0 = a top-level row (plain background); every level under it is tinted
                     and indented 1.5rem further, so a 4th-level row reads at a glance as "deep"
                     without needing a vertical guideline/connector drawn in CSS. --}}
                <tr class="hover:bg-gray-50 transition {{ $category->depth > 0 ? 'bg-gray-50/50 dark:bg-gray-800/50' : '' }}">
                    <td class="px-6 py-4">
                        <div class="flex flex-col gap-1">
                            <form action="{{ route('admin.categories.move-up', $category) }}" method="POST">
                                @csrf @method('PATCH')
                                <button type="submit" class="text-gray-400 hover:text-indigo-600" title="Move up (within its own level)">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                                </button>
                            </form>
                            <form action="{{ route('admin.categories.move-down', $category) }}" method="POST">
                                @csrf @method('PATCH')
                                <button type="submit" class="text-gray-400 hover:text-indigo-600" title="Move down (within its own level)">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                            </form>
                        </div>
                    </td>
                    <td class="px-6 py-4">
                        <div class="flex items-center space-x-3" style="padding-left: {{ $category->depth * 1.5 }}rem">
                            @if($category->depth > 0)
                                <span class="text-gray-300 text-lg leading-none">└</span>
                            @endif
                            @if($category->image)
                                <img src="{{ Storage::url($category->image) }}" class="w-9 h-9 rounded-lg object-cover flex-shrink-0">
                            @else
                                <div class="w-9 h-9 {{ $category->depth > 0 ? 'bg-purple-100' : 'bg-indigo-100' }} rounded-lg flex items-center justify-center flex-shrink-0">
                                    <span class="{{ $category->depth > 0 ? 'text-purple-600' : 'text-indigo-600' }} font-bold text-sm">{{ strtoupper(substr($category->name, 0, 1)) }}</span>
                                </div>
                            @endif
                            <div>
                                <p class="font-medium text-gray-800 text-sm">{{ $category->name }}</p>
                                <p class="text-xs text-gray-400">{{ $category->slug }}</p>
                                @if($category->vendor_id)<p class="text-xs text-indigo-500 mt-0.5">Proposed by {{ $category->vendor->business_name }}</p>@endif
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-500">
                        @if($category->depth > 0)
                            {{-- the full breadcrumb, not just the immediate parent — a 3rd/4th-level
                                 row's one direct parent alone doesn't say which branch it's really in --}}
                            <div class="flex flex-wrap items-center gap-x-1 gap-y-1 max-w-xs">
                                @foreach($category->ancestorsAndSelf()->slice(0, -1) as $ancestor)
                                    <span class="bg-indigo-50 text-indigo-600 px-2 py-0.5 rounded-full text-xs whitespace-nowrap">{{ $ancestor->name }}</span>
                                    <span class="text-gray-300 text-xs">›</span>
                                @endforeach
                            </div>
                        @else
                            <span class="text-gray-500 dark:text-gray-400 text-xs">— top level —</span>
                        @endif
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="font-semibold text-gray-700 text-sm">{{ $category->children_count }}</span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="font-semibold text-gray-800">{{ $category->products_count }}</span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="px-2 py-1 rounded-full text-xs font-medium {{ $category->is_active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                            {{ $category->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        @php
                            $catApprovalColor = match($category->approval_status) {
                                'pending' => 'bg-yellow-100 text-yellow-700',
                                'rejected' => 'bg-red-100 text-red-700',
                                default => 'bg-green-100 text-green-700',
                            };
                        @endphp
                        <span class="px-2 py-1 rounded-full text-xs font-medium {{ $catApprovalColor }}">{{ ucfirst($category->approval_status) }}</span>
                        @if($category->approval_status === 'pending')
                        <div class="flex items-center justify-center gap-2 mt-2">
                            <form action="{{ route('admin.categories.approve', $category) }}" method="POST">
                                @csrf @method('PATCH')
                                <button type="submit" class="text-green-600 hover:text-green-800 text-xs font-medium">Approve</button>
                            </form>
                            <form action="{{ route('admin.categories.reject', $category) }}" method="POST"
                                  onsubmit="const r = prompt('Rejection reason:'); if (!r) return false; this.querySelector('[name=rejection_reason]').value = r; return true;">
                                @csrf @method('PATCH')
                                <input type="hidden" name="rejection_reason">
                                <button type="submit" class="text-red-500 hover:text-red-700 text-xs font-medium">Reject</button>
                            </form>
                        </div>
                        @endif
                    </td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center space-x-2">
                            <a href="{{ route('admin.categories.create', ['parent_id' => $category->id]) }}" class="text-gray-400 hover:text-indigo-600 text-sm font-medium" title="Add a category under {{ $category->name }}">+ Sub</a>
                            <a href="{{ route('admin.categories.edit', $category) }}" class="text-indigo-600 hover:text-indigo-800 text-sm font-medium">Edit</a>
                            <form action="{{ route('admin.categories.destroy', $category) }}" method="POST"
                                onsubmit="return uiConfirm(event, 'Delete \'' + {{ Js::from($category->name) }} + '\'? Products in this category may be affected.')">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-500 hover:text-red-700 text-sm font-medium">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                        No categories found. <a href="{{ route('admin.categories.create') }}" class="text-indigo-600">Create one</a>.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
    <div class="px-6 py-4 border-t border-gray-100">{{ $categories->links() }}</div>
</div>
@endsection
