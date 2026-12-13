@extends('layouts.admin')
@section('title', 'Bulk Product Upload')

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('admin.products.index') }}" class="text-indigo-600 hover:text-indigo-700 text-sm flex items-center space-x-2 mb-6">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        <span>Back to Products</span>
    </a>

    @if(session('success'))<div class="mb-4 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">{{ session('success') }}</div>@endif
    @if(session('warning'))
    <div class="mb-4 bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-xl text-sm">
        <p class="font-medium">{{ session('warning') }}</p>
        @if(session('import_errors'))
        <ul class="mt-2 space-y-1 text-xs">
            @foreach(session('import_errors') as $err)<li>• {{ $err }}</li>@endforeach
        </ul>
        @endif
    </div>
    @endif

    {{-- Instructions --}}
    <div class="bg-blue-50 border border-blue-200 rounded-2xl p-6 mb-6">
        <h3 class="font-semibold text-blue-800 mb-3">How to use bulk upload</h3>
        <ol class="text-sm text-blue-700 space-y-1 list-decimal list-inside">
            <li>Download the CSV template below — columns can be in any order, matched by header name</li>
            <li>Fill in product data — one row per product</li>
            <li><strong>category_name</strong> must exactly match an existing top-level category</li>
            <li>To include images, put each product's image in the <strong>image_filename</strong> column — either a direct image URL (e.g. from another site's export), in which case no ZIP is needed at all, or the exact filename of an image inside a ZIP you upload alongside the CSV (any folder structure is fine)</li>
            <li>Leave any optional column blank to skip it</li>
            <li>Upload the CSV alone if every image is a URL, or the CSV plus the images ZIP otherwise</li>
        </ol>

        <div class="mt-4 flex flex-wrap gap-3">
            <a href="{{ route('admin.products.bulk-upload.template') }}"
                class="inline-flex items-center space-x-2 px-4 py-2 bg-blue-600 text-white rounded-xl text-sm font-medium hover:bg-blue-700 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span>Download CSV Template</span>
            </a>
        </div>
    </div>

    {{-- CSV columns reference --}}
    <div class="bg-white rounded-2xl shadow-sm p-6 mb-6">
        <h3 class="font-semibold text-gray-800 mb-3">Column Reference</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-xs text-gray-500 uppercase border-b border-gray-100">
                        <th class="pb-2 text-left font-medium">Column</th>
                        <th class="pb-2 text-left font-medium">Required</th>
                        <th class="pb-2 text-left font-medium">Notes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach([
                        ['name', 'Yes', 'Product name'],
                        ['sku', 'No', 'Stock keeping unit'],
                        ['category_name', 'Yes', 'Must match an existing top-level category exactly'],
                        ['subcategory_name', 'No', 'Must be a subcategory of category_name'],
                        ['brand_name', 'No', 'Must match an existing brand exactly'],
                        ['price', 'Yes', 'Base price (numeric)'],
                        ['sale_price', 'No', 'Leave blank for no discount'],
                        ['stock', 'No', 'Default 0 if blank'],
                        ['weight', 'No', 'In kg, for shipping calculations'],
                        ['barcode', 'No', 'EAN/UPC/etc.'],
                        ['low_stock_threshold', 'No', 'Default 5 if blank'],
                        ['image_filename', 'No', 'A direct image URL (no ZIP needed), or the exact filename of an image inside the uploaded ZIP'],
                        ['short_description', 'No', 'Brief summary'],
                        ['description', 'No', 'Full description'],
                        ['meta_title', 'No', 'SEO page title'],
                        ['meta_description', 'No', 'SEO meta description'],
                        ['is_active', 'No', '1 = active, 0 = inactive (default 1)'],
                        ['is_featured', 'No', '1 = featured (default 0)'],
                    ] as [$col, $req, $note])
                    <tr>
                        <td class="py-2 font-mono text-indigo-600 text-xs">{{ $col }}</td>
                        <td class="py-2">
                            @if($req === 'Yes')
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-red-100 text-red-700">Required</span>
                            @else
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-500">Optional</span>
                            @endif
                        </td>
                        <td class="py-2 text-xs text-gray-500">{{ $note }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            <p class="text-xs text-gray-500 font-medium mb-2">Available Categories:</p>
            <div class="flex flex-wrap gap-2">
                @foreach($categories as $cat)
                    <span class="px-2.5 py-1 bg-gray-100 text-gray-700 rounded-lg text-xs font-mono">{{ $cat->name }}</span>
                    @foreach($cat->children as $child)
                        <span class="px-2.5 py-1 bg-gray-50 text-gray-500 rounded-lg text-xs font-mono">↳ {{ $child->name }}</span>
                    @endforeach
                @endforeach
            </div>
        </div>
        @if($brands->count())
        <div class="mt-4">
            <p class="text-xs text-gray-500 font-medium mb-2">Available Brands:</p>
            <div class="flex flex-wrap gap-2">
                @foreach($brands as $brand)
                    <span class="px-2.5 py-1 bg-gray-100 text-gray-700 rounded-lg text-xs font-mono">{{ $brand->name }}</span>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    {{-- Upload form --}}
    <div class="bg-white rounded-2xl shadow-sm p-8">
        <h3 class="font-semibold text-gray-800 mb-4">Upload Files</h3>
        @if($errors->any())
        <div class="mb-5 bg-red-50 border border-red-200 rounded-xl p-4">
            <ul class="text-sm text-red-600 space-y-1">@foreach($errors->all() as $e)<li>• {{ $e }}</li>@endforeach</ul>
        </div>
        @endif
        <form action="{{ route('admin.products.bulk-upload.import') }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <div class="border-2 border-dashed border-gray-200 rounded-xl p-8 text-center hover:border-indigo-300 transition">
                <svg class="w-10 h-10 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                <p class="text-sm text-gray-500 mb-3">Select a CSV file to import products</p>
                <input type="file" name="csv_file" accept=".csv,.txt" required
                    class="block mx-auto text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-indigo-50 dark:file:bg-indigo-500/10 file:text-indigo-700 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-500/20 cursor-pointer">
                <p class="text-xs text-gray-400 mt-2">Max file size: 500MB. CSV format only.</p>
            </div>

            <div class="border-2 border-dashed border-gray-200 rounded-xl p-8 text-center hover:border-indigo-300 transition">
                <svg class="w-10 h-10 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <p class="text-sm text-gray-500 mb-3">Optional: ZIP file of product images</p>
                <input type="file" name="images_zip" accept=".zip"
                    class="block mx-auto text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-medium file:bg-indigo-50 dark:file:bg-indigo-500/10 file:text-indigo-700 dark:file:text-indigo-300 hover:file:bg-indigo-100 dark:hover:file:bg-indigo-500/20 cursor-pointer">
                <p class="text-xs text-gray-400 mt-2">Only needed if image_filename holds ZIP filenames rather than URLs. Max file size: 500MB.</p>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-6 py-2.5 bg-indigo-600 text-white rounded-xl text-sm font-medium hover:bg-indigo-700 transition flex items-center space-x-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>Import Products</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
