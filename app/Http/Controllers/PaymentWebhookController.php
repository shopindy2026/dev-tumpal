<?php

namespace App\Http\Controllers;

use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ProcessWebhookEventService;
use App\Services\XenditWebhookVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function store(
        string $provider,
        Request $request,
        ProcessWebhookEventService $processWebhookEventService,
        XenditWebhookVerifier $xenditWebhookVerifier,
    ): JsonResponse {
        if ($provider !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            abort(404);
        }

        if (! $xenditWebhookVerifier->verify($request)) {
            return response()->json([
                'message' => 'Forbidden',
            ], 403);
        }

        $event = $processWebhookEventService->receive($provider, $request);

        return response()->json([
            'webhook_event_id' => $event->id,
            'status' => $event->status,
        ], 202);
    }
}
