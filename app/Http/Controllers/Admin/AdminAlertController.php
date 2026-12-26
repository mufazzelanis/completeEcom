<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAlert;
use App\Models\PushSubscription;
use App\Services\AdminAlerts\AdminAlerts;
use App\Services\AdminAlerts\WebPushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AdminAlertController extends Controller
{
    public function index(Request $request): View
    {
        $query = AdminAlert::forUser($request->user()->id)->latest('id');

        if ($request->query('filter') === 'unread') {
            $query->unread();
        }

        return view('admin.alerts.index', [
            'alerts' => $query->paginate(25)->withQueryString(),
            'unread' => AdminAlert::forUser($request->user()->id)->unread()->count(),
            'filter' => $request->query('filter') === 'unread' ? 'unread' : 'all',
        ]);
    }

    /** Polled by every open admin page — kept to two cheap indexed queries. */
    public function feed(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $items = AdminAlert::forUser($userId)->latest('id')->limit(15)->get();

        return response()->json([
            'unread'    => AdminAlert::forUser($userId)->unread()->count(),
            'latest_id' => (int) ($items->first()?->id ?? 0),
            'items'     => $items->map->toFeedItem()->values(),
            'push'      => [
                'configured' => WebPushSender::isConfigured(),
                'devices'    => PushSubscription::where('scope', 'admin')->where('user_id', $userId)->count(),
            ],
        ]);
    }

    /** Mark-as-read then forward — the one URL a bell click, toast, and phone notification all use. */
    public function open(Request $request, AdminAlert $alert): RedirectResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);

        $alert->read_at ??= now();
        $alert->save();

        return redirect()->to($alert->url ?: route('admin.dashboard'));
    }

    public function read(Request $request, AdminAlert $alert): JsonResponse
    {
        abort_unless($alert->user_id === $request->user()->id, 404);

        $alert->read_at ??= now();
        $alert->save();

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        AdminAlert::forUser($request->user()->id)->unread()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        if ($problem = PushSubscription::register($request, $request->user(), 'admin')) {
            return response()->json(['message' => $problem], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');

        PushSubscription::where('scope', 'admin')
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', $endpoint))
            ->delete();

        return response()->json(['ok' => true]);
    }

    /** "Send me a test" — to the current admin only, so testing never pings the rest of the team. */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();

        AdminAlerts::notify(
            type: 'test',
            title: 'Test alert',
            body: 'Sound and phone alerts are working.',
            url: route('admin.alerts.index'),
            onlyTo: collect([$user]),
        );

        return response()->json([
            'ok'         => true,
            'configured' => WebPushSender::isConfigured(),
            'devices'    => PushSubscription::where('scope', 'admin')->where('user_id', $user->id)->count(),
        ]);
    }

    /**
     * Public on purpose (like the manifest): the browser fetches this itself, with no
     * session guarantees, when installing/updating the worker. It contains nothing secret.
     * Served from /admin/ so its default scope is the admin panel only.
     */
    public function serviceWorker(): Response
    {
        return response(view('admin.alerts.service-worker')->render(), 200, [
            'Content-Type'           => 'application/javascript; charset=utf-8',
            'Cache-Control'          => 'no-cache, max-age=0',
            'Service-Worker-Allowed' => '/admin/',
        ]);
    }
}
