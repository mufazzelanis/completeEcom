<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeletedOrder;
use App\Models\Order;
use App\Services\OrderTrash;
use Illuminate\Http\Request;
use RuntimeException;

/** Deleting orders, and the trash they go to. */
class OrderTrashController extends Controller
{
    public function index(Request $request)
    {
        $query = DeletedOrder::with('deletedBy:id,name');
        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $tail = substr(preg_replace('/\D/', '', $s), -10);
            $query->where(function ($q) use ($s, $tail) {
                $q->where('order_number', 'like', "%{$s}%")->orWhere('customer_name', 'like', "%{$s}%");
                if (strlen($tail) >= 6) {
                    $q->orWhere('customer_phone', 'like', "%{$tail}%");
                }
            });
        }
        $orders = $query->latest('id')->paginate(25)->withQueryString();
        $stats = DeletedOrder::selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as total')->first();

        return view('admin.orders.trash', compact('orders', 'stats'));
    }

    /** One or many orders → trash. JSON for the list and the quick view, a redirect for the order page. */
    public function destroy(Request $request, ?Order $order = null)
    {
        $data = $request->validate([
            'ids' => ($order?->exists ? 'nullable' : 'required') . '|array|max:200',
            'ids.*' => 'integer',
            'reason' => 'nullable|string|max:255',
            'return_stock' => 'nullable|boolean',
        ]);
        app()->runningInConsole() || @set_time_limit(300);

        $orders = $order?->exists ? collect([$order]) : Order::whereIn('id', $data['ids'])->get();
        $done = $skipped = [];
        foreach ($orders as $o) {
            try {
                OrderTrash::delete($o, $data['reason'] ?? null, $request->boolean('return_stock'));
                $done[] = $o->id;
            } catch (RuntimeException $e) {
                $skipped[] = "{$o->order_number} {$e->getMessage()}";
            }
        }

        $message = $done ? (count($done) === 1 ? 'Order moved to the trash.' : count($done) . ' orders moved to the trash.') : 'Nothing was deleted.';
        if ($skipped) {
            $message .= ' Not deleted: ' . implode('; ', array_slice($skipped, 0, 3)) . (count($skipped) > 3 ? ' and ' . (count($skipped) - 3) . ' more' : '') . '.';
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'deleted' => $done, 'skipped' => $skipped], $done || ! $skipped ? 200 : 422);
        }

        return $done
            ? redirect()->route('admin.orders.index')->with('success', $message)
            : back()->with('error', $message);
    }

    public function restore(Request $request)
    {
        return $this->each($request, fn (DeletedOrder $d) => OrderTrash::restore($d), 'restored');
    }

    public function purge(Request $request)
    {
        $request->validate(['confirm' => 'required|in:DELETE'], ['confirm.*' => 'Type DELETE to delete permanently.']);

        return $this->each($request, fn (DeletedOrder $d) => OrderTrash::purge($d), 'permanently deleted');
    }

    private function each(Request $request, callable $do, string $word)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer']);
        app()->runningInConsole() || @set_time_limit(300);

        $done = 0;
        $failed = [];
        foreach (DeletedOrder::whereIn('id', $data['ids'])->get() as $entry) {
            try {
                $do($entry);
                $done++;
            } catch (RuntimeException $e) {
                $failed[] = "{$entry->order_number} {$e->getMessage()}";
            }
        }
        $back = back();
        if ($done) {
            $back->with('success', $done . ' order' . ($done === 1 ? '' : 's') . " {$word}.");
        }
        if ($failed) {
            $back->with('error', implode('; ', array_slice($failed, 0, 3)) . (count($failed) > 3 ? ' and ' . (count($failed) - 3) . ' more' : '') . '.');
        }

        return $back;
    }
}
