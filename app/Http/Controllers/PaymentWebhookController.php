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
        $dokuSignature = (string) $request->header('Signature', '');
        $dokuClientId = (string) $request->header('Client-Id', '');

        // 1. DOKU Checkout / Jokul HTTP Notification Format
        if ($dokuClientId !== '' || str_starts_with($dokuSignature, 'HMACSHA256=')) {
            $requestTarget = '/'.ltrim($request->path(), '/');

            $valid = $paymentService->verifyDokuWebhookSignature(
                rawBody: $request->getContent(),
                headers: [
                    'client_id' => $dokuClientId,
                    'request_id' => (string) $request->header('Request-Id', ''),
                    'request_timestamp' => (string) $request->header('Request-Timestamp', ''),
                    'signature' => $dokuSignature,
                ],
                requestTarget: $requestTarget,
            );

            if (! $valid) {
                return response()->json(['ok' => false, 'message' => 'Invalid DOKU signature'], 401);
            }

            $invoiceNumber = (string) data_get($payload, 'order.invoice_number', '');
            $order = Order::query()->where('order_number', $invoiceNumber)->first();
            if (! $order) {
                return response()->json(['ok' => false, 'message' => 'Order not found'], 404);
            }

            $txStatus = strtoupper((string) data_get($payload, 'transaction.status', ''));
            $orderStatus = strtoupper((string) data_get($payload, 'order.status', ''));
            $paidAmount = (int) round((float) data_get($payload, 'order.amount', 0));
            $channelId = strtolower((string) (data_get($payload, 'channel.id') ?: data_get($payload, 'service.id') ?: 'checkout'));
            $externalRef = (string) (data_get($payload, 'transaction.original_request_id') ?: $request->header('Request-Id', ''));

            if ($txStatus === 'SUCCESS') {
                if ($paidAmount !== (int) $order->amount) {
                    return response()->json(['ok' => false, 'message' => 'Amount mismatch'], 422);
                }

                $order->markAsPaid(
                    paymentMethod: 'doku_'.$channelId,
                    externalRef: $externalRef !== '' ? $externalRef : $order->external_ref,
                );
            } elseif (($txStatus === 'EXPIRED' || $orderStatus === 'ORDER_EXPIRED') && $order->status !== Order::STATUS_PAID) {
                $order->forceFill(['status' => Order::STATUS_EXPIRED])->save();
            } elseif ($txStatus === 'FAILED' && $order->status !== Order::STATUS_PAID) {
                $order->forceFill(['status' => Order::STATUS_FAILED])->save();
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
