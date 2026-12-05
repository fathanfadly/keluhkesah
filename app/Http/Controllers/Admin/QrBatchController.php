<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\QrCard;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class QrBatchController extends Controller
{
    public function index(Request $request): Response
    {
        $batchFilter = (string) $request->query('batch', 'all');
        $statusFilter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));

        $batches = QrCard::query()
            ->selectRaw("batch_name, COUNT(*) as total, SUM(CASE WHEN status = 'unclaimed' THEN 1 ELSE 0 END) as unclaimed_count, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->groupBy('batch_name')
            ->orderByDesc('batch_name')
            ->get();

        $cards = QrCard::query()
            ->with(['business.user'])
            ->when($batchFilter !== 'all', fn ($q) => $q->where('batch_name', $batchFilter))
            ->when($statusFilter !== 'all', fn ($q) => $q->where('status', $statusFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.strtolower($search).'%';
                $q->where(function ($sub) use ($like) {
                    $sub->whereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(batch_name) LIKE ?', [$like])
                        ->orWhereHas('business', fn ($bq) => $bq->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->latest('id')
            ->limit(150)
            ->get()
            ->map(fn (QrCard $c) => [
                'id' => $c->id,
                'batch_name' => $c->batch_name,
                'code' => $c->code,
                'pin' => $c->activation_pin,
                'status' => $c->status,
                'scan_url' => $c->scan_url,
                'activate_url' => $c->activate_url,
                'svg_url' => route('admin.qr-cards.svg', $c),
                'business_id' => $c->business_id,
                'business_name' => $c->business?->name,
                'customer_name' => $c->business?->user?->name,
                'activated_channel' => $c->activated_channel,
                'activated_at' => $c->activated_at?->translatedFormat('d M Y H:i'),
                'notes' => $c->notes,
            ]);

        $suggestedBatch = 'BATCH-'.now()->format('Ymd').'-'.str_pad((string) ($batches->count() + 1), 2, '0', STR_PAD_LEFT);

        return Inertia::render('Admin/QrCards', [
            'cards' => $cards,
            'batches' => $batches,
            'suggestedBatch' => $suggestedBatch,
            'requireActivationPin' => app(\App\Services\SiteConfigService::class)->requireActivationPin(),
            'filters' => [
                'batch' => $batchFilter,
                'status' => $statusFilter,
                'q' => $search,
            ],
        ]);
    }

    public function storeBatch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'batch_name' => ['required', 'string', 'max:64'],
            'quantity' => ['required', 'integer', 'min:1', 'max:200'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $batchName = strtoupper(preg_replace('/\s+/', '-', trim($validated['batch_name'])));
        $qty = (int) $validated['quantity'];

        for ($i = 0; $i < $qty; $i++) {
            QrCard::create([
                'batch_name' => $batchName,
                'code' => QrCard::generateUniqueCode(),
                'activation_pin' => QrCard::generatePin(),
                'status' => QrCard::STATUS_UNCLAIMED,
                'notes' => $validated['notes'] ?? null,
            ]);
        }

        return redirect()
            ->route('admin.qr-cards.index', ['batch' => $batchName])
            ->with('success', "{$qty} Kartu Smart QR baru ({$batchName}) berhasil dibuat & siap dicetak!");
    }

    public function printBatch(Request $request, QrCodeService $qrCodeService): Response
    {
        $batch = (string) $request->query('batch', 'all');
        $onlyUnclaimed = $request->boolean('unclaimed_only', true);

        $cards = QrCard::query()
            ->when($batch !== 'all' && $batch !== '', fn ($q) => $q->where('batch_name', $batch))
            ->when($onlyUnclaimed, fn ($q) => $q->where('status', QrCard::STATUS_UNCLAIMED))
            ->orderBy('id')
            ->limit(120)
            ->get()
            ->map(fn (QrCard $c) => [
                'id' => $c->id,
                'batch_name' => $c->batch_name,
                'code' => $c->code,
                'pin' => $c->activation_pin,
                'scan_url' => $c->scan_url,
                'qr_svg' => $qrCodeService->generateSvg($c->scan_url, 260, '#111827'),
            ]);

        return Inertia::render('Admin/QrCardsPrint', [
            'batch' => $batch,
            'onlyUnclaimed' => $onlyUnclaimed,
            'requireActivationPin' => app(\App\Services\SiteConfigService::class)->requireActivationPin(),
            'cards' => $cards,
        ]);
    }

    public function svg(Request $request, QrCard $qrCard, QrCodeService $qrCodeService): HttpResponse
    {
        $svg = $qrCodeService->generateSvg($qrCard->scan_url, 320, '#111827');
        $disposition = $request->boolean('download')
            ? 'attachment; filename="smart-qr-'.strtolower($qrCard->code).'.svg"'
            : 'inline; filename="smart-qr-'.strtolower($qrCard->code).'.svg"';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=utf-8',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function toggleStatus(QrCard $qrCard): RedirectResponse
    {
        if ($qrCard->status === QrCard::STATUS_DISABLED) {
            $nextStatus = $qrCard->business_id ? QrCard::STATUS_ACTIVE : QrCard::STATUS_UNCLAIMED;
            $qrCard->forceFill(['status' => $nextStatus])->save();

            return back()->with('success', "Kartu {$qrCard->code} diaktifkan kembali ({$nextStatus}).");
        }

        $qrCard->forceFill(['status' => QrCard::STATUS_DISABLED])->save();

        return back()->with('success', "Kartu {$qrCard->code} dinonaktifkan sementara.");
    }
}
