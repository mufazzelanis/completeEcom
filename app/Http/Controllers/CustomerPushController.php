<?php

namespace App\Http\Controllers;

use App\Models\NotificationPreference;
use App\Models\PushSubscription;
use App\Services\Notifications\Channels\PushChannel;
use App\Services\Notifications\CustomerPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A signed-in customer turns order notifications on or off for the browser they are using. */
class CustomerPushController extends Controller
{
    public function subscribe(Request $request): JsonResponse
    {
        if (! CustomerPush::ready()) {
            return response()->json(['message' => 'Notifications are switched off at the moment.'], 409);
        }

        $user = $request->user();
        if ($problem = PushSubscription::register($request, $user, 'customer')) {
            return response()->json(['message' => $problem], 422);
        }

        // asking for them on this device is also the answer to "Push" under Orders & Shipping
        NotificationPreference::forUser($user->id)->update(['push_order' => true]);

        // the first one arrives straight away, so the customer sees that it works
        $endpoint = (string) $request->input('endpoint');
        after_response(fn () => app(PushChannel::class)->send($user->id, 'push_enabled', 'Notifications are on 🔔',
            'We will tell you here when something changes with your order.', route('orders.index'), $endpoint));

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        PushSubscription::where('scope', 'customer')
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', hash('sha256', (string) $request->input('endpoint')))
            ->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Public: the browser fetches it by itself. Its scope is /push/ only, where there are no pages,
     * so it never sits between a shopper and the shop — it can only show notifications.
     */
    public function serviceWorker(): Response
    {
        return response(view('partials.push.service-worker')->render(), 200, [
            'Content-Type'  => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, max-age=0',
        ]);
    }
}
