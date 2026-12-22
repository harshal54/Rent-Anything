<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\PaymentOrchestrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RazorpayWebhookController extends Controller
{
    public function __construct(private readonly PaymentOrchestrationService $payments) {}

    public function handle(Request $request): JsonResponse
    {
        try {
            $this->payments->handleWebhook(
                $request->getContent(),
                (string) $request->header('X-Razorpay-Signature', '')
            );
        } catch (ValidationException) {
            return response()->json(['message' => 'Invalid webhook signature.'], 400);
        }

        return response()->json(['status' => 'ok']);
    }
}
