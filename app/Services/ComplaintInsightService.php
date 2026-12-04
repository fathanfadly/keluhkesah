<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ReviewInsight;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ComplaintInsightService
{
    public const ENGINE_AUTO = 'auto';

    public const ENGINE_GEMINI = 'gemini';

    public const ENGINE_OPENAI = 'openai';

    public const ENGINE_LOCAL = 'local';

    /**
     * Indonesian SMB complaint topic dictionary for local fallback analysis.
     *
     * @var array<string, array{
     *     label: string,
     *     keywords: array<int, string>,
     *     recommendation_title: string,
     *     recommendation_detail: string
     * }>
     */
    protected const COMPLAINT_TOPICS = [
        'kecepatan' => [
            'label' => 'Kecepatan Layanan & Antrean',
            'keywords' => ['lama', 'lambat', 'antri', 'antre', 'antrean', 'nunggu', 'menunggu', 'telat', 'lelet', 'kelamaan', 'waktu tunggu'],
            'recommendation_title' => 'Percepat alur pelayanan saat jam sibuk',
            'recommendation_detail' => 'Evaluasi bottleneck di jam ramai (makan siang/weekend), siapkan SOP antrean jelas, dan tambah staf cadangan atau sistem nomor antrean.',
        ],
        'pelayanan' => [
            'label' => 'Pelayanan & Sikap Staf',
            'keywords' => ['pelayanan', 'karyawan', 'staf', 'staff', 'kasir', 'barista', 'waiter', 'pelayan', 'jutek', 'judes', 'galak', 'kurang ramah', 'tidak ramah', 'cuek', 'sombong', 'kasar', 'senyum'],
            'recommendation_title' => 'Briefing standar keramahan & komunikasi staf',
            'recommendation_detail' => 'Lakukan briefing singkat sebelum shift tentang salam, respon cepat saat ditanya promo/menu, dan sikap ramah di area kasir.',
        ],
        'fasilitas' => [
            'label' => 'Kebersihan & Kenyamanan Fasilitas',
            'keywords' => ['kotor', 'bau', 'panas', 'pengap', 'ac', 'kurang dingin', 'toilet', 'wc', 'wifi', 'wi-fi', 'berisik', 'nyamuk', 'meja', 'kursi', 'kebersihan', 'bersih'],
            'recommendation_title' => 'Checklist kebersihan berkala & perawatan AC/fasilitas',
            'recommendation_detail' => 'Buat jadwal cek toilet, meja, dan suhu AC setiap 2 jam agar ruangan tetap sejuk, bersih, dan nyaman saat pengunjung ramai.',
        ],
        'parkir' => [
            'label' => 'Parkir & Akses Lokasi',
            'keywords' => ['parkir', 'parkiran', 'sempit', 'susah parkir', 'mobil', 'jukir', 'akses', 'macet'],
            'recommendation_title' => 'Perjelas arahan parkir & siapkan opsi parkir alternatif',
            'recommendation_detail' => 'Pasang papan penunjuk parkir atau kerja sama dengan kantong parkir terdekat saat akhir pekan agar pelanggan tidak kesulitan.',
        ],
        'kualitas' => [
            'label' => 'Kualitas Produk / Rasa / Hasil',
            'keywords' => ['rasa', 'hambar', 'asin', 'manis', 'dingin', 'gosong', 'kurang enak', 'tidak enak', 'biasa aja', 'porsi', 'kecil', 'rusak', 'kurang rapi', 'berantakan', 'kualitas'],
            'recommendation_title' => 'Standarisasi QC produk sebelum diserahkan ke pelanggan',
            'recommendation_detail' => 'Terapkan pengecekan kualitas konsisten (takaran resep, suhu penyajian, atau finishing layanan) agar standar tetap terjaga di semua shift.',
        ],
        'harga' => [
            'label' => 'Harga & Kesesuaian Nilai',
            'keywords' => ['mahal', 'kemahalan', 'overprice', 'harga', 'pajak', 'biaya', 'tidak sesuai', 'kemahalen'],
            'recommendation_title' => 'Perjelas daftar harga & hadirkan paket hemat',
            'recommendation_detail' => 'Pastikan harga dan pajak transparan di daftar menu/layanan, serta tawarkan paket bundling agar pelanggan merasa nilai yang didapat sepadan.',
        ],
        'akurasi' => [
            'label' => 'Kesalahan Pesanan & Ketersediaan',
            'keywords' => ['salah', 'keliru', 'kurang', 'habis', 'kosong', 'lupa', 'beda', 'ketukar', 'tertukar', 'tidak sesuai pesanan'],
            'recommendation_title' => 'Terapkan verifikasi ulang pesanan sebelum diserahkan',
            'recommendation_detail' => 'Biasakan kasir/staf mengulang daftar pesanan pelanggan dan memeriksa struk sebelum penyajian untuk mencegah item salah atau kurang.',
        ],
    ];

    /**
     * Positive strength topic dictionary for 4-5 star reviews.
     *
     * @var array<string, array{label: string, keywords: array<int, string>, summary: string}>
     */
    protected const STRENGTH_TOPICS = [
        'kualitas_positif' => [
            'label' => 'Kualitas & Rasa Produk Disukai',
            'keywords' => ['enak', 'mantap', 'juara', 'fresh', 'konsisten', 'rapi', 'bagus', 'recommended', 'kualitas'],
            'summary' => 'Pelanggan memuji kualitas produk/hasil layanan yang konsisten dan memuaskan.',
        ],
        'suasana_positif' => [
            'label' => 'Suasana & Tempat Nyaman',
            'keywords' => ['nyaman', 'estetik', 'bersih', 'hangat', 'strategis', 'luas', 'cozy', 'asik', 'enak buat kerja'],
            'summary' => 'Suasana tempat dan kenyamanan ruangan menjadi daya tarik utama pengunjung.',
        ],
        'pelayanan_positif' => [
            'label' => 'Keramahan & Bantuan Staf',
            'keywords' => ['ramah', 'cepat', 'membantu', 'detail', 'sopan', 'profesional', 'sigap'],
            'summary' => 'Sebagian pelanggan merasakan pelayanan yang ramah dan responsif.',
        ],
    ];

    /**
     * Return AI engine configuration status for UI display.
     *
     * @return array{
     *     configured_default: string,
     *     gemini_configured: bool,
     *     openai_configured: bool,
     *     active_engine: string
     * }
     */
    public function engineStatus(): array
    {
        $geminiConfigured = filled(config('services.ai_insights.gemini_key'));
        $openaiConfigured = filled(config('services.ai_insights.openai_key'));
        $configuredDefault = (string) config('services.ai_insights.provider', self::ENGINE_AUTO);

        $active = self::ENGINE_LOCAL;
        if ($configuredDefault === self::ENGINE_GEMINI && $geminiConfigured) {
            $active = self::ENGINE_GEMINI;
        } elseif ($configuredDefault === self::ENGINE_OPENAI && $openaiConfigured) {
            $active = self::ENGINE_OPENAI;
        } elseif ($configuredDefault === self::ENGINE_AUTO) {
            if ($geminiConfigured) {
                $active = self::ENGINE_GEMINI;
            } elseif ($openaiConfigured) {
                $active = self::ENGINE_OPENAI;
            }
        }

        return [
            'configured_default' => $configuredDefault,
            'gemini_configured' => $geminiConfigured,
            'openai_configured' => $openaiConfigured,
            'active_engine' => $active,
        ];
    }

    /**
     * Generate and persist a ReviewInsight for the given business.
     *
     * @return array{insight: ReviewInsight, used_fallback: bool, fallback_reason: string|null}
     */
    public function generate(Business $business, ?string $requestedEngine = null): array
    {
        $reviews = $this->collectUnifiedReviews($business);

        $totalCount = $reviews->count();
        $complaintReviews = $reviews->filter(fn (array $r) => $r['rating'] <= 3)->values();
        $positiveCount = $reviews->filter(fn (array $r) => $r['rating'] >= 4)->count();
        $neutralCount = $reviews->filter(fn (array $r) => $r['rating'] === 3)->count();
        $negativeCount = $reviews->filter(fn (array $r) => $r['rating'] <= 2)->count();

        $avgRating = $totalCount > 0
            ? round((float) $reviews->avg('rating'), 2)
            : $business->google_rating;

        $sentimentBreakdown = [
            'positive' => $positiveCount,
            'neutral' => $neutralCount,
            'negative' => $negativeCount,
        ];

        $choice = $requestedEngine ?: (string) config('services.ai_insights.provider', self::ENGINE_AUTO);
        $usedFallback = false;
        $fallbackReason = null;
        $engineUsed = self::ENGINE_LOCAL;
        $modelName = 'rule-based-id-v1';
        $analysis = null;

        if ($totalCount === 0) {
            $analysis = [
                'executive_summary' => 'Belum ada ulasan Google maupun ulasan halaman scan untuk dianalisis. Sinkronkan Google Review atau impor ulasan terlebih dahulu untuk melihat rangkuman keluh kesah pelanggan.',
                'top_complaints' => [],
                'strengths' => [],
                'action_recommendations' => [],
            ];
        } else {
            $targetAi = $this->pickAiEngine($choice);

            if ($targetAi !== self::ENGINE_LOCAL) {
                try {
                    if ($targetAi === self::ENGINE_GEMINI) {
                        $modelName = (string) config('services.ai_insights.gemini_model', 'gemini-2.5-flash');
                        $analysis = $this->analyzeWithGemini($business, $reviews, $modelName);
                        $engineUsed = self::ENGINE_GEMINI;
                    } elseif ($targetAi === self::ENGINE_OPENAI) {
                        $modelName = (string) config('services.ai_insights.openai_model', 'gpt-4o-mini');
                        $analysis = $this->analyzeWithOpenAi($business, $reviews, $modelName);
                        $engineUsed = self::ENGINE_OPENAI;
                    }
                } catch (Throwable $e) {
                    Log::warning('AI review insight failed, falling back to local analyzer', [
                        'business_id' => $business->id,
                        'engine' => $targetAi,
                        'error' => $e->getMessage(),
                    ]);
                    $usedFallback = true;
                    $fallbackReason = $e->getMessage();
                    $analysis = null;
                }
            }

            if ($analysis === null) {
                $engineUsed = self::ENGINE_LOCAL;
                $modelName = 'rule-based-id-v1';
                $analysis = $this->analyzeLocally($business, $reviews);
            }
        }

        $insight = $business->reviewInsights()->create([
            'engine' => $engineUsed,
            'model_name' => $modelName,
            'analyzed_reviews_count' => $totalCount,
            'complaint_reviews_count' => $complaintReviews->count(),
            'average_rating' => $avgRating,
            'executive_summary' => $analysis['executive_summary'],
            'top_complaints' => $analysis['top_complaints'],
            'strengths' => $analysis['strengths'],
            'action_recommendations' => $analysis['action_recommendations'],
            'sentiment_breakdown' => $sentimentBreakdown,
            'generated_at' => now(),
        ]);

        return [
            'insight' => $insight,
            'used_fallback' => $usedFallback,
            'fallback_reason' => $fallbackReason,
        ];
    }

    /**
     * Collect both synced Google reviews and internal QR scan feedbacks into one collection.
     *
     * @return Collection<int, array{source: string, author: string, rating: int, comment: string, date: string}>
     */
    protected function collectUnifiedReviews(Business $business): Collection
    {
        $google = $business->googleReviews()
            ->latest('published_at')
            ->latest('id')
            ->limit(150)
            ->get()
            ->map(fn ($r) => [
                'source' => 'Google',
                'author' => $r->author_name,
                'rating' => (int) $r->rating,
                'comment' => trim((string) $r->comment),
                'date' => $r->published_at?->toDateString() ?? $r->created_at->toDateString(),
            ]);

        $internal = $business->reviewFeedbacks()
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn ($fb) => [
                'source' => 'Scan QR',
                'author' => $fb->reviewer_name ?: 'Pelanggan Anonim',
                'rating' => (int) $fb->rating,
                'comment' => trim((string) $fb->comment),
                'date' => $fb->created_at->toDateString(),
            ]);

        return $google->concat($internal)->values();
    }

    protected function pickAiEngine(string $choice): string
    {
        $hasGemini = filled(config('services.ai_insights.gemini_key'));
        $hasOpenAi = filled(config('services.ai_insights.openai_key'));

        if ($choice === self::ENGINE_LOCAL) {
            return self::ENGINE_LOCAL;
        }

        if ($choice === self::ENGINE_GEMINI) {
            return $hasGemini ? self::ENGINE_GEMINI : self::ENGINE_LOCAL;
        }

        if ($choice === self::ENGINE_OPENAI) {
            return $hasOpenAi ? self::ENGINE_OPENAI : self::ENGINE_LOCAL;
        }

        // Auto mode
        if ($hasGemini) {
            return self::ENGINE_GEMINI;
        }

        if ($hasOpenAi) {
            return self::ENGINE_OPENAI;
        }

        return self::ENGINE_LOCAL;
    }

    /**
     * Call Google Gemini REST API for structured JSON Indonesian customer complaint insights.
     *
     * @param  Collection<int, array<string, mixed>>  $reviews
     * @return array<string, mixed>
     */
    protected function analyzeWithGemini(Business $business, Collection $reviews, string $model): array
    {
        $apiKey = (string) config('services.ai_insights.gemini_key');
        $prompt = $this->buildAiPrompt($business, $reviews);

        /** @var Response $response */
        $response = Http::timeout(35)->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=".urlencode($apiKey),
            [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $prompt]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'responseMimeType' => 'application/json',
                ],
            ],
        );

        if (! $response->successful()) {
            $err = data_get($response->json(), 'error.message') ?: "HTTP {$response->status()}";
            throw new \RuntimeException("Gemini API error: {$err}");
        }

        $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');

        return $this->parseAndNormalizeAiJson($text);
    }

    /**
     * Call OpenAI Chat Completions REST API for structured JSON Indonesian customer complaint insights.
     *
     * @param  Collection<int, array<string, mixed>>  $reviews
     * @return array<string, mixed>
     */
    protected function analyzeWithOpenAi(Business $business, Collection $reviews, string $model): array
    {
        $apiKey = (string) config('services.ai_insights.openai_key');
        $prompt = $this->buildAiPrompt($business, $reviews);

        /** @var Response $response */
        $response = Http::timeout(35)
            ->withToken($apiKey)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => $model,
                'temperature' => 0.2,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Kamu adalah konsultan operasional & pengalaman pelanggan UMKM Indonesia. Selalu jawab HANYA dalam JSON valid berbahasa Indonesia.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
            ]);

        if (! $response->successful()) {
            $err = data_get($response->json(), 'error.message') ?: "HTTP {$response->status()}";
            throw new \RuntimeException("OpenAI API error: {$err}");
        }

        $text = (string) data_get($response->json(), 'choices.0.message.content', '');

        return $this->parseAndNormalizeAiJson($text);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $reviews
     */
    protected function buildAiPrompt(Business $business, Collection $reviews): string
    {
        // Prioritize reviews with comments, especially 1-3 star complaints, capped to keep token usage lean
        $prioritized = $reviews
            ->filter(fn (array $r) => $r['comment'] !== '')
            ->sortBy(fn (array $r) => $r['rating'])
            ->take(80)
            ->values();

        $lines = $prioritized->map(fn (array $r, int $i) => sprintf(
            '%d. [%s | %d★ | %s] %s: "%s"',
            $i + 1,
            $r['source'],
            $r['rating'],
            $r['date'],
            $r['author'],
            str_replace(["\r", "\n"], ' ', $r['comment'])
        ))->implode("\n");

        return <<<PROMPT
Analisis daftar ulasan pelanggan untuk usaha "{$business->name}" (kategori: {$business->category}).
Fokus utama: rangkum keluh kesah / masalah pelanggan secara konkret dan jujur agar pemilik usaha bisa langsung memperbaiki layanannya.

Total ulasan tersedia: {$reviews->count()}
Daftar ulasan berkomentar:
{$lines}

Kembalikan HANYA JSON valid dengan struktur PERSIS seperti ini (bahasa Indonesia natural, ringkas, actionable):
{
  "executive_summary": "Ringkasan 2-3 kalimat kondisi kepuasan pelanggan dan keluhan paling mendesak.",
  "top_complaints": [
    {
      "topic": "Nama topik keluhan singkat (misal: Waktu Tunggu & Antrean)",
      "severity": "tinggi|sedang|rendah",
      "count": 3,
      "summary": "Penjelasan ringkas inti keluhan pelanggan pada topik ini.",
      "sample_quotes": ["Kutipan singkat asli dari ulasan pelanggan"]
    }
  ],
  "strengths": [
    {
      "topic": "Hal yang paling disukai pelanggan",
      "count": 4,
      "summary": "Penjelasan singkat hal positif yang perlu dipertahankan."
    }
  ],
  "action_recommendations": [
    {
      "priority": "segera|minggu_ini|jangka_panjang",
      "title": "Judul langkah perbaikan",
      "detail": "Langkah konkret yang bisa langsung dilakukan pemilik usaha."
    }
  ]
}
PROMPT;
    }

    /**
     * @return array{
     *     executive_summary: string,
     *     top_complaints: array<int, array<string, mixed>>,
     *     strengths: array<int, array<string, mixed>>,
     *     action_recommendations: array<int, array<string, mixed>>
     * }
     */
    protected function parseAndNormalizeAiJson(string $rawText): array
    {
        $clean = trim($rawText);
        if (str_starts_with($clean, '```')) {
            $clean = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $clean) ?? $clean;
        }

        $decoded = json_decode($clean, true);
        if (! is_array($decoded) || empty($decoded['executive_summary'])) {
            throw new \RuntimeException('Respons AI tidak berformat JSON sesuai struktur.');
        }

        $topComplaints = collect($decoded['top_complaints'] ?? [])
            ->filter(fn ($item) => is_array($item) && ! empty($item['topic']))
            ->map(fn ($item) => [
                'topic' => (string) $item['topic'],
                'severity' => in_array($item['severity'] ?? '', ['tinggi', 'sedang', 'rendah'], true)
                    ? $item['severity']
                    : 'sedang',
                'count' => max(1, (int) ($item['count'] ?? 1)),
                'summary' => (string) ($item['summary'] ?? ''),
                'sample_quotes' => array_values(array_slice(
                    array_filter(array_map('strval', is_array($item['sample_quotes'] ?? null) ? $item['sample_quotes'] : [])),
                    0,
                    3
                )),
            ])
            ->values()
            ->all();

        $strengths = collect($decoded['strengths'] ?? [])
            ->filter(fn ($item) => is_array($item) && ! empty($item['topic']))
            ->map(fn ($item) => [
                'topic' => (string) $item['topic'],
                'count' => max(1, (int) ($item['count'] ?? 1)),
                'summary' => (string) ($item['summary'] ?? ''),
            ])
            ->values()
            ->all();

        $recommendations = collect($decoded['action_recommendations'] ?? [])
            ->filter(fn ($item) => is_array($item) && ! empty($item['title']))
            ->map(fn ($item) => [
                'priority' => in_array($item['priority'] ?? '', ['segera', 'minggu_ini', 'jangka_panjang'], true)
                    ? $item['priority']
                    : 'minggu_ini',
                'title' => (string) $item['title'],
                'detail' => (string) ($item['detail'] ?? ''),
            ])
            ->values()
            ->all();

        return [
            'executive_summary' => trim((string) $decoded['executive_summary']),
            'top_complaints' => $topComplaints,
            'strengths' => $strengths,
            'action_recommendations' => $recommendations,
        ];
    }

    /**
     * Local Indonesian keyword & rating-based analyzer (100% free fallback).
     *
     * @param  Collection<int, array<string, mixed>>  $reviews
     * @return array{
     *     executive_summary: string,
     *     top_complaints: array<int, array<string, mixed>>,
     *     strengths: array<int, array<string, mixed>>,
     *     action_recommendations: array<int, array<string, mixed>>
     * }
     */
    protected function analyzeLocally(Business $business, Collection $reviews): array
    {
        $total = $reviews->count();
        $avg = round((float) $reviews->avg('rating'), 1);

        // Scan 1-3 star reviews + any 4-star review containing critical transition words ("cuma", "tapi", "agak", "semoga")
        $complaintCandidates = $reviews->filter(function (array $r): bool {
            if ($r['rating'] <= 3) {
                return true;
            }
            if ($r['rating'] === 4 && $r['comment'] !== '') {
                $lower = mb_strtolower($r['comment']);

                return str_contains($lower, 'cuma ')
                    || str_contains($lower, 'tapi ')
                    || str_contains($lower, 'namun ')
                    || str_contains($lower, 'agak ')
                    || str_contains($lower, 'kurang ');
            }

            return false;
        });

        $topicHits = [];
        $unmatchedComplaints = [];

        foreach ($complaintCandidates as $review) {
            $comment = $review['comment'];
            if ($comment === '') {
                continue;
            }

            $lower = mb_strtolower($comment);
            $matchedAny = false;

            foreach (self::COMPLAINT_TOPICS as $key => $config) {
                foreach ($config['keywords'] as $kw) {
                    if (str_contains($lower, $kw)) {
                        $matchedAny = true;
                        $topicHits[$key]['count'] = ($topicHits[$key]['count'] ?? 0) + 1;
                        $topicHits[$key]['low_star_count'] = ($topicHits[$key]['low_star_count'] ?? 0) + ($review['rating'] <= 2 ? 1 : 0);
                        $topicHits[$key]['quotes'] = $topicHits[$key]['quotes'] ?? [];
                        if (count($topicHits[$key]['quotes']) < 3 && ! in_array($comment, $topicHits[$key]['quotes'], true)) {
                            $topicHits[$key]['quotes'][] = $comment;
                        }
                        break;
                    }
                }
            }

            if (! $matchedAny && $review['rating'] <= 3) {
                $unmatchedComplaints[] = $comment;
            }
        }

        uasort($topicHits, fn ($a, $b) => ($b['count'] <=> $a['count']) ?: ($b['low_star_count'] <=> $a['low_star_count']));

        $topComplaints = [];
        $recommendations = [];

        foreach ($topicHits as $key => $hit) {
            $cfg = self::COMPLAINT_TOPICS[$key];
            $severity = match (true) {
                $hit['low_star_count'] >= 2 || $hit['count'] >= 3 => 'tinggi',
                $hit['count'] >= 2 || $hit['low_star_count'] >= 1 => 'sedang',
                default => 'rendah',
            };

            $topComplaints[] = [
                'topic' => $cfg['label'],
                'severity' => $severity,
                'count' => $hit['count'],
                'summary' => sprintf(
                    'Muncul di %d ulasan pelanggan%s terkait aspek %s.',
                    $hit['count'],
                    $hit['low_star_count'] > 0 ? " ({$hit['low_star_count']} di antaranya bintang 1–2)" : '',
                    mb_strtolower($cfg['label'])
                ),
                'sample_quotes' => $hit['quotes'],
            ];

            $recommendations[] = [
                'priority' => $severity === 'tinggi' ? 'segera' : ($severity === 'sedang' ? 'minggu_ini' : 'jangka_panjang'),
                'title' => $cfg['recommendation_title'],
                'detail' => $cfg['recommendation_detail'],
            ];
        }

        if (! empty($unmatchedComplaints)) {
            $topComplaints[] = [
                'topic' => 'Masukan & Keluhan Lainnya',
                'severity' => count($unmatchedComplaints) >= 2 ? 'sedang' : 'rendah',
                'count' => count($unmatchedComplaints),
                'summary' => 'Keluhan umum pelanggan di luar kategori utama yang perlu ditinjau manual.',
                'sample_quotes' => array_slice($unmatchedComplaints, 0, 3),
            ];
        }

        // Analyze strengths from 4-5 star reviews
        $positiveReviews = $reviews->filter(fn (array $r) => $r['rating'] >= 4 && $r['comment'] !== '');
        $strengthHits = [];

        foreach ($positiveReviews as $review) {
            $lower = mb_strtolower($review['comment']);
            foreach (self::STRENGTH_TOPICS as $key => $cfg) {
                foreach ($cfg['keywords'] as $kw) {
                    if (str_contains($lower, $kw)) {
                        $strengthHits[$key] = ($strengthHits[$key] ?? 0) + 1;
                        break;
                    }
                }
            }
        }

        arsort($strengthHits);
        $strengths = [];
        foreach ($strengthHits as $key => $count) {
            $cfg = self::STRENGTH_TOPICS[$key];
            $strengths[] = [
                'topic' => $cfg['label'],
                'count' => $count,
                'summary' => $cfg['summary'],
            ];
        }

        if (empty($strengths) && $positiveReviews->isNotEmpty()) {
            $strengths[] = [
                'topic' => 'Kepuasan Pelanggan Secara Umum',
                'count' => $positiveReviews->count(),
                'summary' => "Terdapat {$positiveReviews->count()} ulasan bintang 4–5 yang menunjukkan pengalaman positif pelanggan.",
            ];
        }

        $lowStarTotal = $reviews->filter(fn (array $r) => $r['rating'] <= 3)->count();
        if (empty($topComplaints)) {
            $executiveSummary = "Dari {$total} ulasan yang dianalisis untuk {$business->name} (rata-rata {$avg}/5.0), belum ditemukan pola keluhan berulang yang signifikan. Pertahankan kualitas layanan dan terus dorong pelanggan menulis ulasan Google.";
        } else {
            $leadTopics = collect($topComplaints)->take(2)->pluck('topic')->implode(' dan ');
            $executiveSummary = "Dari {$total} ulasan yang dianalisis untuk {$business->name} (rata-rata {$avg}/5.0), ditemukan {$lowStarTotal} ulasan bernada keluhan (1–3★). Isu yang paling sering dikeluhkan pelanggan adalah {$leadTopics}, sehingga sebaiknya diprioritaskan untuk segera dibenahi.";
        }

        return [
            'executive_summary' => $executiveSummary,
            'top_complaints' => array_slice($topComplaints, 0, 6),
            'strengths' => array_slice($strengths, 0, 4),
            'action_recommendations' => array_slice($recommendations, 0, 5),
        ];
    }
}
