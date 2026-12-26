<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PushSubscription extends Model
{
    /**
     * A browser's push endpoint is a URL this server will later POST to. Accepting an
     * arbitrary one would let any admin-panel account turn "subscribe" into a blind
     * server-side request to whatever host they like (internal services included), so only
     * the real browser push services are accepted.
     */
    private const PUSH_HOST_SUFFIXES = [
        '.googleapis.com',          // Chrome, Edge, Opera, Brave, Samsung Internet (FCM)
        '.mozilla.com',             // Firefox
        '.mozaws.net',              // Firefox (legacy autopush)
        '.push.apple.com',          // Safari / iOS home-screen apps
        '.notify.windows.com',      // legacy Edge / Windows
    ];

    protected $fillable = [
        'user_id', 'scope', 'type', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'content_encoding',
        'device_type', 'browser', 'user_agent', 'last_used_at',
    ];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check and store what the browser handed over. Returns the reason it was refused, or null.
     *
     * Validated by hand instead of $request->validate(): bootstrap/app.php only renders JSON errors
     * for api/* paths, so a failed validate() would redirect and look like a success to the page.
     */
    public static function register(Request $request, User $user, string $scope): ?string
    {
        $validator = Validator::make($request->all(), [
            'endpoint'    => ['required', 'string', 'url', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth'   => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return $validator->errors()->first();
        }
        $data = $validator->validated();

        $host = strtolower((string) parse_url($data['endpoint'], PHP_URL_HOST));
        if (! str_starts_with($data['endpoint'], 'https://')
            || ! collect(self::PUSH_HOST_SUFFIXES)->contains(fn ($suffix) => str_ends_with('.' . $host, $suffix))) {
            return "This browser's push service is not supported.";
        }

        $agent = (string) $request->userAgent();

        // Keyed by endpoint (not user): if somebody else signs in on the same browser, the device
        // moves to them instead of leaking the previous person's messages.
        static::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id'          => $user->id,
                'scope'            => $scope,
                'type'             => 'web',
                'endpoint'         => $data['endpoint'],
                'p256dh'           => $data['keys']['p256dh'],
                'auth'             => $data['keys']['auth'],
                'content_encoding' => 'aes128gcm',
                'device_type'      => preg_match('/Mobile|Android|iPhone|iPad/i', $agent) ? 'mobile' : 'desktop',
                'browser'          => self::browserName($agent),
                'user_agent'       => mb_substr($agent, 0, 255),
            ]
        );

        return null;
    }

    private static function browserName(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Edg/')           => 'Edge',
            str_contains($agent, 'OPR/')           => 'Opera',
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Firefox/')       => 'Firefox',
            str_contains($agent, 'Chrome/')        => 'Chrome',
            str_contains($agent, 'Safari/')        => 'Safari',
            default                                => 'Unknown',
        };
    }
}
