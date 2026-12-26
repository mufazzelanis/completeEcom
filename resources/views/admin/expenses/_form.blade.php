@php
    $in = 'w-full border border-gray-200 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500';
    $expense = $expense ?? null;
@endphp
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-gray-600 mb-1">Title *</label>
        <input type="text" name="title" maxlength="150" required value="{{ old('title', $expense?->title) }}" placeholder="e.g. December office rent"
            class="{{ $in }} @error('title') border-red-400 @enderror">
        @error('title')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Expense type *</label>
        <select name="expense_category_id" required class="{{ $in }} @error('expense_category_id') border-red-400 @enderror">
            <option value="">Choose…</option>
            @foreach($categories as $c)
                <option value="{{ $c->id }}" @selected((string) old('expense_category_id', $expense?->expense_category_id) === (string) $c->id)>{{ $c->name }}</option>
            @endforeach
        </select>
        @error('expense_category_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Amount (৳) *</label>
        <input type="number" name="amount" step="0.01" min="0.01" max="99999999" required inputmode="decimal"
            value="{{ old('amount', $expense ? (float) $expense->amount : '') }}"
            class="{{ $in }} @error('amount') border-red-400 @enderror">
        @error('amount')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Date *</label>
        <input type="date" name="expense_date" required
            value="{{ old('expense_date', $expense?->expense_date?->toDateString() ?? site_now()->toDateString()) }}"
            class="{{ $in }} @error('expense_date') border-red-400 @enderror">
        @error('expense_date')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Paid by</label>
        <input type="text" name="payment_method" maxlength="40" list="expense-payment-methods" value="{{ old('payment_method', $expense?->payment_method) }}"
            placeholder="Cash, bKash, bank…" class="{{ $in }} @error('payment_method') border-red-400 @enderror">
        <datalist id="expense-payment-methods">
            @foreach($paymentMethods as $m)<option value="{{ $m }}">@endforeach
        </datalist>
        @error('payment_method')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Reference</label>
        <input type="text" name="reference" maxlength="80" value="{{ old('reference', $expense?->reference) }}" placeholder="Bill / voucher no."
            class="{{ $in }} @error('reference') border-red-400 @enderror">
        @error('reference')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Note</label>
        <input type="text" name="note" maxlength="2000" value="{{ old('note', $expense?->note) }}" placeholder="Optional"
            class="{{ $in }} @error('note') border-red-400 @enderror">
        @error('note')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
    </div>
</div>
