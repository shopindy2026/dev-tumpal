<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Services\Platform\Landing\PlatformLandingPublicPayloadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlatformLandingContentController extends Controller
{
    public function __construct(
        private readonly PlatformLandingPublicPayloadService $payloadService,
    ) {
    }

    public function shell(Request $request): JsonResponse
    {
        return response()->json(
            $this->payloadService->shell($request->query('locale')),
        );
    }

    public function page(Request $request): JsonResponse
    {
        return response()->json(
            $this->payloadService->page((string) $request->query('slug', '/'), $request->query('locale')),
        );
    }

    public function pricing(Request $request): JsonResponse
    {
        return response()->json(
            $this->payloadService->pricing($request->query('locale')),
        );
    }

    public function faq(Request $request): JsonResponse
    {
        return response()->json(
            $this->payloadService->faq($request->query('locale'), $request->query('group')),
        );
    }
}
