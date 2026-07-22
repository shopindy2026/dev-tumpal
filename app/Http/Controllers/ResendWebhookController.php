<?php

namespace App\Http\Controllers;

use App\Services\HandleResendWebhookService;
use App\Services\ResendWebhookSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResendWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        ResendWebhookSignatureVerifier $resendWebhookSignatureVerifier,
        HandleResendWebhookService $handleResendWebhookService,
    ): JsonResponse {
        if (! $resendWebhookSignatureVerifier->verify($request)) {
            return response()->json([
                'message' => 'Unauthorized',
            ], 401);
        }

        $result = $handleResendWebhookService->handle(
            $request->json()->all(),
            $request->header('svix-id'),
        );

        return response()->json([
            'status' => 'accepted',
            'result' => $result,
        ]);
    }
}
