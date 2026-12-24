<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductReturn;
use App\Models\StockAdjustment;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturnController extends Controller
{
    // Moves the generic status dropdown may make, matching markInProgress()/complete().
    public const STATUS_TRANSITIONS = [
        'approved'    => ['in_progress', 'completed'],
        'in_progress' => ['completed'],
    ];

    public function index(Request $request)
    {
        $query = ProductReturn::with(['order', 'user', 'items'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $q = $request->search;
            $query->where(function ($qr) use ($q) {
                $qr->where('return_number', 'like', "%$q%")
                   ->orWhereHas('order', fn($o) => $o->where('order_number', 'like', "%$q%"))
                   ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%$q%"));
            });
        }

        $returns = $query->paginate(20);

        $stats = [
            'pending'     => ProductReturn::where('status', 'pending')->count(),
            'approved'    => ProductReturn::where('status', 'approved')->count(),
            'in_progress' => ProductReturn::where('status', 'in_progress')->count(),
            'completed'   => ProductReturn::where('status', 'completed')->count(),
            'total'       => ProductReturn::count(),
        ];

        return view('admin.returns.index', compact('returns', 'stats'));
    }

    public function show(int $id)
    {
        $return = ProductReturn::with(['order.items', 'user', 'items.product', 'processedBy'])
            ->findOrFail($id);
        $statusOptions = self::STATUS_TRANSITIONS[$return->status] ?? [];
        return view('admin.returns.show', compact('return', 'statusOptions'));
    }

    public function approve(Request $request, int $id)
    {
        $return = ProductReturn::with('items.product')->findOrFail($id);

        if ($return->status !== 'pending') {
            return back()->with('error', 'Return is not in pending state.');
        }

        $request->validate([
            'admin_note'     => 'nullable|string|max:1000',
            'approved_qty'   => 'required|array',
            'approved_qty.*' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($return, $request) {
            foreach ($return->items as $item) {
                $approvedQty = min((int) ($request->approved_qty[$item->id] ?? 0), $item->quantity_requested);
                $item->update(['quantity_approved' => $approvedQty]);

                if ($approvedQty > 0 && $item->product) {
                    $product = $item->product;
                    $before  = $product->stock;
                    $after   = $before + $approvedQty;
                    $product->increment('stock', $approvedQty);

                    StockAdjustment::create([
                        'product_id'   => $product->id,
                        'order_id'     => $return->order_id,
                        'type'         => 'return_in',
                        'quantity'     => $approvedQty,
                        'stock_before' => $before,
                        'stock_after'  => $after,
                        'reference'    => $return->return_number,
                        'reason'       => 'Customer return approved',
                        'adjusted_by'  => auth()->id(),
                    ]);
                }
            }

            $return->update([
                'status'       => 'approved',
                'admin_note'   => $request->admin_note,
                'processed_by' => auth()->id(),
                'processed_at' => now(),
            ]);
        });

        $this->notifyReturnStatus($return);

        return back()->with('success', 'Return approved and stock updated.');
    }

    public function reject(Request $request, int $id)
    {
        $return = ProductReturn::findOrFail($id);

        if ($return->status !== 'pending') {
            return back()->with('error', 'Return is not in pending state.');
        }

        $request->validate([
            'admin_note' => 'required|string|max:1000',
        ]);

        $return->update([
            'status'       => 'rejected',
            'admin_note'   => $request->admin_note,
            'processed_by' => auth()->id(),
            'processed_at' => now(),
        ]);

        $this->notifyReturnStatus($return);

        return back()->with('success', 'Return request rejected.');
    }

    public function markInProgress(Request $request, int $id)
    {
        $return = ProductReturn::findOrFail($id);

        if ($return->status !== 'approved') {
            return back()->with('error', 'Only an approved return can be marked in progress.');
        }

        $request->validate([
            'admin_note' => 'nullable|string|max:1000',
        ]);

        $return->update([
            'status'       => 'in_progress',
            'admin_note'   => $request->filled('admin_note') ? $request->admin_note : $return->admin_note,
            'processed_by' => auth()->id(),
            'processed_at' => now(),
        ]);

        $this->notifyReturnStatus($return);

        return back()->with('success', 'Return marked as in progress.');
    }

    public function complete(Request $request, int $id)
    {
        $return = ProductReturn::findOrFail($id);

        // Reachable from 'approved' directly (refund/exchange handled right away) or from
        // 'in_progress' (it was being tracked and is now actually done) — either way this
        // means the refund/exchange/store-credit has been handled outside this system
        // (there's no payment-gateway refund API wired up here), not a second review step.
        if (! in_array($return->status, ['approved', 'in_progress'])) {
            return back()->with('error', 'Only an approved or in-progress return can be marked completed.');
        }

        $request->validate([
            'admin_note' => 'nullable|string|max:1000',
        ]);

        $return->update([
            'status'       => 'completed',
            'admin_note'   => $request->filled('admin_note') ? $request->admin_note : $return->admin_note,
            'processed_by' => auth()->id(),
            'processed_at' => now(),
        ]);

        $this->notifyReturnStatus($return);

        return back()->with('success', 'Return marked as completed.');
    }

    /**
     * The "Change Status" dropdown: only the forward moves in STATUS_TRANSITIONS. Doesn't touch
     * stock; approving (restock) and rejecting (reason required) go through approve()/reject().
     */
    public function updateStatus(Request $request, int $id)
    {
        $return = ProductReturn::findOrFail($id);

        // 'pending' and 'approved' are deliberately not selectable here (unlike the comment
        // above once implied) — approve()'s own pending-only guard is what stops a return
        // being restocked twice, but this endpoint could set status back to 'pending' with
        // no stock change at all, then approve() would see 'pending' again and restock the
        // same items a second time. Reaching 'approved' must always go through approve()
        // itself, which is the only path that actually moves stock.
        if ($request->input('status') === 'rejected') {
            $msg = 'Use the Reject form to reject a return, a reason is required.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $request->validate([
            'status'     => 'required|in:in_progress,completed',
            'admin_note' => 'nullable|string|max:1000',
        ]);

        if (! in_array($request->status, self::STATUS_TRANSITIONS[$return->status] ?? [], true)) {
            $msg = 'A return in "' . $return->statusLabel() . '" status can\'t be moved to that status.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $return->update([
            'status'       => $request->status,
            'admin_note'   => $request->filled('admin_note') ? $request->admin_note : $return->admin_note,
            'processed_by' => auth()->id(),
            'processed_at' => now(),
        ]);

        $this->notifyReturnStatus($return);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Return status updated.', 'status' => $return->status]);
        }

        return back()->with('success', 'Return status updated.');
    }

    private function notifyReturnStatus(ProductReturn $return): void
    {
        if (! $return->user) {
            return;
        }

        NotificationDispatcher::customer('return_status_changed', $return->user, [
            'customer' => $return->user->name,
            'return_number' => $return->return_number,
            'order_number' => $return->order?->order_number,
            'status' => $return->status,
        ]);
    }
}
