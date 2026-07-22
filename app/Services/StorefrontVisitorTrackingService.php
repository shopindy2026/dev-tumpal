<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StorefrontAnalyticsEvent;
use App\Models\StorefrontVisitSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StorefrontVisitorTrackingService
{
    public const COOKIE_NAME = 'shopindy_visitor';

    public const REQUEST_HASH_ATTRIBUTE = 'storefrontVisitorHash';

    public const REQUEST_EVENT_ATTRIBUTE = 'storefrontAnalyticsEvent';

    public const EVENT_PRODUCT_VIEWED = 'product_viewed';

    public const EVENT_ADDED_TO_CART = 'added_to_cart';

    public const EVENT_CHECKOUT_STARTED = 'checkout_started';

    public const EVENT_CHECKOUT_COMPLETED = 'checkout_completed';

    private const SESSION_SECONDS = 1800;

    /** @var list<string> */
    private const EVENT_TYPES = [
        self::EVENT_PRODUCT_VIEWED,
        self::EVENT_ADDED_TO_CART,
        self::EVENT_CHECKOUT_STARTED,
        self::EVENT_CHECKOUT_COMPLETED,
    ];

    /**
     * @return array{token:string,hash:string,is_new:bool}
     */
    public function resolve(Request $request, Store $store): array
    {
        $token = $request->cookie(self::COOKIE_NAME);
        $isNew = ! is_string($token) || ! Str::isUuid($token);

        if ($isNew) {
            $token = (string) Str::uuid();
        }

        return [
            'token' => $token,
            'hash' => hash_hmac('sha256', $store->id.'|'.$token, (string) config('app.key')),
            'is_new' => $isNew,
        ];
    }

    public function recordVisit(Store $store, string $visitorHash, ?CarbonImmutable $seenAt = null): void
    {
        $seenAt = ($seenAt ?? CarbonImmutable::now('UTC'))->utc();
        $bucket = intdiv($seenAt->getTimestamp(), self::SESSION_SECONDS);
        $sessionKey = hash_hmac('sha256', $visitorHash.'|'.$bucket, (string) config('app.key'));

        StorefrontVisitSession::query()->upsert([[
            'store_id' => $store->id,
            'visitor_hash' => $visitorHash,
            'session_key' => $sessionKey,
            'started_at' => $seenAt,
            'last_seen_at' => $seenAt,
        ]], ['store_id', 'session_key'], ['last_seen_at']);

        if ($store->analytics_tracking_started_at === null) {
            DB::table('stores')
                ->where('id', $store->id)
                ->whereNull('analytics_tracking_started_at')
                ->update(['analytics_tracking_started_at' => $seenAt]);
        }

        if ($store->analytics_funnel_tracking_started_at === null) {
            DB::table('stores')
                ->where('id', $store->id)
                ->whereNull('analytics_funnel_tracking_started_at')
                ->update(['analytics_funnel_tracking_started_at' => $seenAt]);
        }
    }

    public function recordEvent(
        Store $store,
        string $visitorHash,
        string $eventType,
        ?int $subjectId = null,
        ?CarbonImmutable $occurredAt = null,
    ): void {
        if (! in_array($eventType, self::EVENT_TYPES, true) || preg_match('/\A[a-f0-9]{64}\z/', $visitorHash) !== 1) {
            return;
        }

        if (in_array($eventType, [self::EVENT_PRODUCT_VIEWED, self::EVENT_ADDED_TO_CART, self::EVENT_CHECKOUT_COMPLETED], true)
            && ($subjectId === null || $subjectId < 1)) {
            return;
        }

        $occurredAt = ($occurredAt ?? CarbonImmutable::now('UTC'))->utc();
        $dedupeSeed = $eventType.'|'.$visitorHash.'|';
        $dedupeSeed .= $eventType === self::EVENT_CHECKOUT_COMPLETED
            ? 'order:'.($subjectId ?? 0)
            : ($subjectId ?? 'none').'|'.intdiv($occurredAt->getTimestamp(), self::SESSION_SECONDS);

        StorefrontAnalyticsEvent::query()->insertOrIgnore([[
            'store_id' => $store->id,
            'visitor_hash' => $visitorHash,
            'event_type' => $eventType,
            'subject_id' => $subjectId,
            'event_key' => hash_hmac('sha256', $dedupeSeed, (string) config('app.key')),
            'occurred_at' => $occurredAt,
        ]]);

        if ($store->analytics_funnel_tracking_started_at === null) {
            DB::table('stores')
                ->where('id', $store->id)
                ->whereNull('analytics_funnel_tracking_started_at')
                ->update(['analytics_funnel_tracking_started_at' => $occurredAt]);
        }
    }
}
