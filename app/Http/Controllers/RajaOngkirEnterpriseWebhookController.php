<?php

namespace App\Http\Controllers;

use App\Services\ReceiveEnterpriseShippingWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RajaOngkirEnterpriseWebhookController extends Controller
{
    public function __invoke(Request $request, ReceiveEnterpriseShippingWebhookService $service): JsonResponse
    {
        if (! config('services.rajaongkir_delivery.webhook_enabled')) {
            abort(404);
        }

        $secret = (string) config('services.rajaongkir_delivery.webhook_secret', '');
        $provided = (string) $request->header('X-Shopindy-Shipping-Webhook-Secret', '');

        if ($secret === '' || ! hash_equals($secret, $provided)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $event = $service->receive($request);

        return response()->json(['status' => 'accepted', 'webhook_event_id' => $event->id], 202);
    }
}
