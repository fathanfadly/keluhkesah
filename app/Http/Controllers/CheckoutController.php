<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CheckoutController extends Controller
{
    public function store(
        Request $request,
        Business $business,
        PaymentService $paymentService,
    ): Response {
        Gate::authorize('update', $business);

        if ($business->isUnlocked()) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('success', 'QR Code usaha ini sudah aktif.');
        }

        $validated = $request->validate([
            'plan_code' => ['required', 'string', 'max:40'],
        ]);

        try {
            $order = $paymentService->createSelfServiceOrder(
                user: $request->user(),
                business: $business,
                planCode: $validated['plan_code'],
            );
        } catch (Throwable $e) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('error', $e->getMessage());
        }

        if ($order->payment_url) {
            return Inertia::location($order->payment_url);
        }

        return redirect()
            ->route('businesses.qr', $business)
            ->with(
                'success',
                "Tagihan {$order->order_number} (Rp ".number_format($order->amount, 0, ',', '.').') berhasil dibuat. Selesaikan pembayaran di bawah untuk mengaktifkan QR.'
            );
    }

    public function confirmManual(Request $request, Order $order): RedirectResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        $validated = $request->validate([
            'payment_proof_note' => ['required', 'string', 'max:255'],
        ], [
            'payment_proof_note.required' => 'Tuliskan nama pengirim / rekening / waktu transfer untuk mempermudah verifikasi.',
        ]);

        if ($order->status !== Order::STATUS_PAID) {
            $order->forceFill([
                'status' => Order::STATUS_WAITING_VERIFICATION,
                'payment_proof_note' => trim($validated['payment_proof_note']),
            ])->save();

            if ($order->business && ! $order->business->isUnlocked()) {
                $order->business->forceFill([
                    'payment_status' => Business::PAYMENT_PENDING_VERIFICATION,
                ])->save();
            }
        }

        return redirect()
            ->route('businesses.qr', $order->business_id)
            ->with('success', 'Konfirmasi pembayaran terkirim! Admin segera memverifikasi & mengaktifkan QR Anda.');
    }

    public function simulatePaid(Request $request, Order $order): RedirectResponse
    {
        if (app()->isProduction() && ! $request->user()?->isStaff()) {
            abort(403);
        }

        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        $order->markAsPaid('simulated_gateway', 'SIM-'.now()->timestamp);

        return redirect()
            ->route('businesses.qr', $order->business_id)
            ->with('success', 'Pembayaran berhasil! QR Code Anda sekarang AKTIF & file Stand HD siap diunduh.');
    }
}
