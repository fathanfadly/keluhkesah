<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Order;
use App\Models\SalesPlan;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CheckoutController extends Controller
{
    public function store(
        Request $request,
        Business $business,
        PaymentService $paymentService,
    ): Response {
        Gate::authorize('update', $business);

        if ($request->user()->isDemo()) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('error', 'Akun Demo hanya untuk melihat tampilan sistem. Buat akun permanen gratis terlebih dahulu untuk memesan paket & mengaktifkan QR Code.');
        }

        $plans = $paymentService->plans();
        $planCode = (string) $request->input('plan_code', '');
        $selectedPlan = $plans[$planCode] ?? null;
        $isPhysical = ($selectedPlan['fulfillment_type'] ?? 'digital') === Order::FULFILLMENT_TYPE_PHYSICAL_NFC;

        // Allow ordering physical Acrylic + NFC stand even if the business is already digitally unlocked
        if ($business->isUnlocked() && ! $isPhysical) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('success', 'QR Code usaha ini sudah aktif.');
        }

        $rules = [
            'plan_code' => ['required', 'string', 'max:40'],
        ];

        if ($isPhysical) {
            $rules = [
                ...$rules,
                'shipping_name' => ['required', 'string', 'max:120'],
                'shipping_phone' => ['required', 'string', 'max:40'],
                'shipping_address' => ['required', 'string', 'max:500'],
                'shipping_city' => ['required', 'string', 'max:100'],
                'shipping_postal_code' => ['nullable', 'string', 'max:20'],
                'shipping_notes' => ['nullable', 'string', 'max:255'],
            ];
        }

        $validated = $request->validate($rules, [
            'shipping_name.required' => 'Nama penerima Stand Akrilik + NFC wajib diisi.',
            'shipping_phone.required' => 'Nomor WhatsApp penerima wajib diisi untuk konfirmasi pengiriman & resi.',
            'shipping_address.required' => 'Alamat lengkap pengiriman wajib diisi.',
            'shipping_city.required' => 'Kota / Kabupaten tujuan wajib diisi.',
        ]);

        try {
            $order = $paymentService->createSelfServiceOrder(
                user: $request->user(),
                business: $business,
                planCode: $validated['plan_code'],
                shipping: $isPhysical ? [
                    'shipping_name' => trim((string) $validated['shipping_name']),
                    'shipping_phone' => trim((string) $validated['shipping_phone']),
                    'shipping_address' => trim((string) $validated['shipping_address']),
                    'shipping_city' => trim((string) $validated['shipping_city']),
                    'shipping_postal_code' => isset($validated['shipping_postal_code']) ? trim((string) $validated['shipping_postal_code']) : null,
                    'shipping_notes' => isset($validated['shipping_notes']) ? trim((string) $validated['shipping_notes']) : null,
                ] : [],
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
                "Tagihan {$order->order_number} (Rp ".number_format($order->amount, 0, ',', '.').') berhasil dibuat. Selesaikan pembayaran di bawah untuk memproses pesanan.'
            );
    }

    public function activateWithQuota(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        if ($request->user()->isDemo()) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('error', 'Akun Demo tidak dapat mengaktifkan QR Code. Daftar akun permanen terlebih dahulu.');
        }

        if ($business->isUnlocked()) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('success', 'QR Code usaha ini sudah aktif.');
        }

        $user = $request->user();

        $activated = DB::transaction(function () use ($user, $business): bool {
            if (! $user->consumeDigitalQuota(1)) {
                return false;
            }

            $business->forceFill([
                'payment_status' => Business::PAYMENT_PAID,
                'paid_at' => now(),
                'is_active' => true,
            ])->save();

            return true;
        });

        if (! $activated) {
            return redirect()
                ->route('businesses.qr', $business)
                ->with('error', 'Kuota barcode usaha Anda sudah habis. Silakan pilih paket pembayaran di bawah.');
        }

        $remaining = (int) $user->fresh()->digital_qr_quota;

        return redirect()
            ->route('businesses.qr', $business)
            ->with(
                'success',
                "Berhasil! QR Code usaha aktif menggunakan 1 kuota Paket PDF (sisa kuota Anda: {$remaining} barcode usaha)."
            );
    }

    public function confirmManual(Request $request, Order $order): RedirectResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        $validated = $request->validate([
            'payment_proof_note' => ['required_without:payment_proof', 'nullable', 'string', 'max:255'],
            'payment_proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'payment_proof_note.required_without' => 'Tuliskan catatan transfer atau unggah foto bukti transfer untuk mempermudah verifikasi.',
            'payment_proof.image' => 'Bukti transfer harus berupa gambar (JPG, PNG, atau WebP).',
            'payment_proof.mimes' => 'Format bukti transfer harus JPG, PNG, atau WebP.',
            'payment_proof.max' => 'Ukuran foto bukti transfer maksimal 4MB.',
        ]);

        if ($order->status !== Order::STATUS_PAID) {
            $proofPath = $order->payment_proof_path;

            if ($request->hasFile('payment_proof')) {
                if ($proofPath && Storage::disk('local')->exists($proofPath)) {
                    Storage::disk('local')->delete($proofPath);
                }

                $proofPath = $request->file('payment_proof')->store('payment-proofs', 'local');
            }

            $note = isset($validated['payment_proof_note']) && trim((string) $validated['payment_proof_note']) !== ''
                ? trim((string) $validated['payment_proof_note'])
                : ($order->payment_proof_note ?: 'Bukti transfer terlampir');

            $order->forceFill([
                'status' => Order::STATUS_WAITING_VERIFICATION,
                'payment_proof_note' => $note,
                'payment_proof_path' => $proofPath,
            ])->save();

            if ($order->business && ! $order->business->isUnlocked()) {
                $order->business->forceFill([
                    'payment_status' => Business::PAYMENT_PENDING_VERIFICATION,
                ])->save();
            }
        }

        return redirect()
            ->route('businesses.qr', $order->business_id)
            ->with('success', 'Konfirmasi pembayaran terkirim! Admin segera memverifikasi & memproses pesanan Anda.');
    }

    public function paymentProof(Request $request, Order $order): StreamedResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        if (! $order->payment_proof_path || ! Storage::disk('local')->exists($order->payment_proof_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($order->payment_proof_path);
    }

    public function checkStatus(Request $request, Order $order, PaymentService $paymentService): RedirectResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        $paid = $paymentService->syncMidtransTransactionStatus($order);

        if ($paid) {
            return redirect()
                ->route('businesses.qr', [
                    'business' => $order->business_id,
                    'payment' => 'success',
                    'order' => $order->order_number,
                ])
                ->with('success', $this->paidSuccessMessage($order->fresh()));
        }

        return redirect()
            ->route('businesses.qr', $order->business_id)
            ->with('error', 'Pembayaran belum tercatat lunas di Payment Gateway. Jika baru saja bayar QRIS / E-Wallet, tunggu 5–15 detik lalu cek ulang.');
    }

    public function statusJson(Request $request, Order $order, PaymentService $paymentService): JsonResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        if ($order->status !== Order::STATUS_PAID && $order->payment_method === 'midtrans') {
            $paymentService->syncMidtransTransactionStatus($order);
        }

        $fresh = $order->fresh(['business', 'user']);
        $isPaid = $fresh->status === Order::STATUS_PAID;

        return response()->json([
            'order_number' => $fresh->order_number,
            'status' => $fresh->status,
            'is_paid' => $isPaid,
            'business_unlocked' => (bool) $fresh->business?->isUnlocked(),
            'remaining_quota' => (int) ($fresh->user?->digital_qr_quota ?? 0),
            'invoice_url' => route('orders.invoice', $fresh),
            'redirect_url' => route('businesses.qr', [
                'business' => $fresh->business_id,
                'payment' => 'success',
                'order' => $fresh->order_number,
            ]),
            'message' => $isPaid ? $this->paidSuccessMessage($fresh) : null,
        ]);
    }

    public function invoice(Request $request, Order $order): InertiaResponse
    {
        if ((int) $order->user_id !== (int) $request->user()->id && ! $request->user()->isStaff()) {
            abort(403);
        }

        $order->load(['user', 'business.activeQrCard', 'qrCard']);
        $planModel = SalesPlan::query()->where('code', $order->plan_code)->first();
        $fallbackPlan = config('sales.plans.'.$order->plan_code);

        return Inertia::render('Orders/Invoice', [
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'plan_code' => $order->plan_code,
                'plan_name' => $planModel?->name ?? ($fallbackPlan['name'] ?? ($order->isPhysicalNfc() ? 'Paket Stand Akrilik + NFC' : 'Paket PDF Siap Print')),
                'amount' => $order->amount,
                'quantity' => (int) ($order->quantity ?: 1),
                'quota_granted' => (int) $order->quota_granted,
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'external_ref' => $order->external_ref,
                'paid_at' => $order->paid_at?->translatedFormat('d F Y, H:i').' WIB',
                'created_at' => $order->created_at?->translatedFormat('d F Y, H:i').' WIB',
                'fulfillment_type' => $order->fulfillment_type,
                'fulfillment_status' => $order->fulfillment_status,
                'is_physical_nfc' => $order->isPhysicalNfc(),
                'shipping_name' => $order->shipping_name,
                'shipping_phone' => $order->shipping_phone,
                'shipping_address' => $order->shipping_address,
                'shipping_city' => $order->shipping_city,
                'shipping_postal_code' => $order->shipping_postal_code,
                'shipping_notes' => $order->shipping_notes,
                'shipping_courier' => $order->shipping_courier,
                'shipping_tracking_number' => $order->shipping_tracking_number,
                'nfc_url' => $order->qrCard?->scan_url ?: $order->business?->activeQrCard?->scan_url ?: $order->business?->public_review_url,
                'customer_name' => $order->user?->name,
                'customer_email' => $order->user?->email,
                'business_id' => $order->business_id,
                'business_name' => $order->business?->name,
            ],
        ]);
    }

    protected function paidSuccessMessage(Order $order): string
    {
        $remaining = (int) ($order->user?->fresh()?->digital_qr_quota ?? 0);

        if ($order->isPhysicalNfc()) {
            $bonusText = $remaining > 0
                ? " Anda juga mendapatkan sisa kuota {$remaining} pembuatan barcode usaha tambahan (tanpa akrilik & NFC)."
                : '';

            return "Pembayaran {$order->order_number} LUNAS! QR & PDF digital langsung aktif sekarang, dan pesanan Stand Akrilik + NFC Anda masuk antrean cetak & pengiriman.{$bonusText}";
        }

        return "Pembayaran {$order->order_number} LUNAS! File PDF siap print terbuka & Anda masih punya sisa kuota {$remaining} pembuatan barcode usaha lagi.";
    }
}
