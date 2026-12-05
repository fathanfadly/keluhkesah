<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function handle(Request $request, PaymentService $paymentService): JsonResponse
    {
        $payload = $request->all();

        // 1. Midtrans Notification Format
        if (isset($payload['signature_key'], $payload['order_id'])) {
            if (! $paymentService->verifyMidtransSignature($payload)) {
                return response()->json(['ok' => false, 'message' => 'Invalid Midtrans signature'], 401);
            }

            $order = Order::query()->where('order_number', (string) $payload['order_id'])->first();
            if (! $order) {
                return response()->json(['ok' => false, 'message' => 'Order not found'], 404);
            }

            $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
            $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? 'accept'));
            $paidAmount = (int) round((float) ($payload['gross_amount'] ?? 0));

            if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraudStatus === 'accept')) {
                if ($paidAmount !== (int) $order->amount) {
                    return response()->json(['ok' => false, 'message' => 'Amount mismatch'], 422);
                }

                $order->markAsPaid(
                    paymentMethod: 'midtrans_'.($payload['payment_type'] ?? 'snap'),
                    externalRef: (string) ($payload['transaction_id'] ?? $order->external_ref),
                );
            } elseif (in_array($txStatus, ['cancel', 'deny', 'expire'], true) && $order->status !== Order::STATUS_PAID) {
                $order->forceFill([
                    'status' => $txStatus === 'expire' ? Order::STATUS_EXPIRED : Order::STATUS_FAILED,
                ])->save();
            }

            return response()->json(['ok' => true]);
        }

        // 2. Generic HMAC-SHA256 Signed Webhook (`X-Webhook-Signature`)
        $signatureHeader = $request->header('X-Webhook-Signature');
        if (! $paymentService->verifyGenericWebhookSignature($request->getContent(), $signatureHeader)) {
            return response()->json(['ok' => false, 'message' => 'Invalid webhook signature'], 401);
        }

        $orderNumber = (string) ($payload['order_number'] ?? $payload['order_id'] ?? '');
        $order = Order::query()->where('order_number', $orderNumber)->first();

        if (! $order) {
            return response()->json(['ok' => false, 'message' => 'Order not found'], 404);
        }

        $status = strtolower((string) ($payload['status'] ?? ''));
        if ($status === 'paid') {
            $order->markAsPaid(
                paymentMethod: (string) ($payload['payment_method'] ?? $payload['payment_type'] ?? 'payment_gateway'),
                externalRef: isset($payload['external_ref'])
                    ? (string) $payload['external_ref']
                    : (isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null),
            );
        } elseif (in_array($status, ['expired', 'failed'], true) && $order->status !== Order::STATUS_PAID) {
            $order->forceFill(['status' => $status])->save();
        }

        return response()->json([
            'ok' => true,
            'unlocked' => $order->fresh()->status === Order::STATUS_PAID,
        ]);
    }
}
