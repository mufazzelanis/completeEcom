<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\DashboardData;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $data = DashboardData::fromRequest($request);

        return view('admin.dashboard', [
            'data' => $data,
            'kpis' => $data->kpis(),
            'series' => $data->series(),
            'pipeline' => $data->pipeline(),
            'top' => ['units' => $data->topProducts('units'), 'revenue' => $data->topProducts('revenue')],
            'period' => $data->money(),
            'traffic' => $data->traffic(),
            'categories' => $data->categories(),
            'store' => $data->store(),
            'todo' => $data->todo($request->user()),
            'recentOrders' => $this->recentOrders('all', $data),
            'orderTabCounts' => $this->orderTabCounts($data),
        ]);
    }

    /** Dashboard "Recent orders" tabs. */
    public const ORDER_TABS = ['all' => 'All', 'pending' => 'To confirm', 'processing' => 'To ship', 'shipped' => 'On the way'];

    private function recentOrders(string $tab, DashboardData $data)
    {
        $q = Order::with(['user:id,name,avatar,avatar_url', 'items:id,order_id,product_id,product_name,quantity', 'items.product:id,image', 'latestRemark.user:id,name'])
            ->withCount(['items', 'remarks']);
        if ($tab !== 'all') {
            $q->where('status', $tab);
        }

        return $data->apply($q)->latest()->take(8)->get();
    }

    private function orderTabCounts(DashboardData $data): array
    {
        $by = $data->apply(Order::whereIn('status', ['pending', 'processing', 'shipped']))->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');

        return [
            'all' => null,
            'pending' => (int) ($by['pending'] ?? 0),
            'processing' => (int) ($by['processing'] ?? 0),
            'shipped' => (int) ($by['shipped'] ?? 0),
        ];
    }

    /** Tab switch + the 45-second live refresh of the dashboard's recent orders. */
    public function orders(Request $request)
    {
        $data = DashboardData::fromRequest($request);
        $tab = array_key_exists($request->tab, self::ORDER_TABS) ? $request->tab : 'all';
        $orders = $this->recentOrders($tab, $data);

        return response()->json([
            'html' => view('admin.dashboard._orders', ['orders' => $orders, 'newSince' => (int) $request->since])->render(),
            'ids' => $orders->pluck('id'),
            'counts' => $this->orderTabCounts($data),
            'latest' => (int) Order::max('id'),
        ]);
    }
}
