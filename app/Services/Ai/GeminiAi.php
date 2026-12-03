<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google Gemini lewat REST generateContent:
 *   POST {base}/v1beta/models/{model}:generateContent   (header x-goog-api-key)
 * Jawaban diminta berupa JSON (responseMimeType application/json +
 * responseJsonSchema). Kalau model/versi API menolak skemanya, dicoba sekali
 * lagi tanpa skema: bentuk JSON-nya juga sudah dijelaskan di instruksi.
 *
 * Gemini sering menjawab 503 "high demand" saat ramai: dicoba ulang sebentar
 * lagi (maks. 2x), lalu pindah ke model cadangan kalau ada. Tingkat berpikir
 * (thinkingLevel) rendah membuat baca nota jauh lebih cepat; model yang tidak
 * mengenalnya dicoba lagi tanpa pengaturan itu.
 */
class GeminiAi implements PenyediaAi
{
    public const BASE_URL = 'https://generativelanguage.googleapis.com';

    /** Jeda sebelum mencoba ulang model yang sama (detik). Tes mengosongkannya. */
    public static array $jedaUlang = [2, 5];

    private string $base;

    private ?string $cadangan;

    public function __construct(
        private string $kunci,
        private string $model,
        ?string $baseUrl = null,
        private int $timeout = 90,
        private string $berpikir = '',
        ?string $modelCadangan = null,
    ) {
        $this->base     = rtrim($baseUrl ?: self::BASE_URL, '/');
        $this->model    = self::rapikanModel($model);
        $this->cadangan = self::rapikanModel((string) $modelCadangan) ?: null;
        if ($this->cadangan === $this->model) {
            $this->cadangan = null;
        }
    }

    public static function rapikanModel(string $model): string
    {
        return preg_replace('#^models/#', '', trim($model));
    }

    public function jsonDariGambar(array $gambar, string $instruksi, array $skema): array
    {
        if ($this->model === '') {
            throw new AiGagal('Model Gemini belum dipilih di Pengaturan AI.');
        }

        $parts = [['text' => $instruksi]];
        foreach ($gambar as $g) {
            $parts[] = ['inline_data' => ['mime_type' => $g['mime'], 'data' => base64_encode($g['data'])]];
        }
        $body = [
            'contents'         => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => [
                'responseMimeType'   => 'application/json',
                'responseJsonSchema' => $skema,
            ],
        ];
        if ($this->berpikir !== '') {
            $body['generationConfig']['thinkingConfig'] = ['thinkingLevel' => strtoupper($this->berpikir)];
        }

        $catatan = [];
        $gagal = null;
        foreach (array_filter([$this->model, $this->cadangan]) as $model) {
            try {
                $data = $this->panggil($model, $body);

                return $this->bacaJawaban($data) + ['model' => $model, 'catatan' => $catatan];
            } catch (AiGagal $e) {
                $gagal = $e;
                if (! ($e->getPrevious() instanceof SedangRamai)) {
                    throw $e;   // key salah, model tidak ada, jawaban rusak: model lain tidak menolong
                }
                $catatan[] = $model . ': ' . $e->getMessage();
            }
        }

        throw new AiGagal($gagal->getMessage() . ($this->cadangan ? ' (model cadangan ' . $this->cadangan . ' juga gagal)' : ' Isi model cadangan di Pengaturan AI supaya otomatis pindah model.'));
    }

    /** Satu model: coba ulang saat ramai, sesuaikan permintaan kalau ditolak. */
    private function panggil(string $model, array $body): array
    {
        $url = '/v1beta/models/' . rawurlencode($model) . ':generateContent';
        $percobaan = 0;
        while (true) {
            try {
                $res = $this->kirim('post', $url, $body);
            } catch (AiGagal $e) {
                // timeout: jangan diulang di model yang sama (bisa menunggu lama lagi)
                throw new AiGagal($e->getMessage(), 0, new SedangRamai());
            }

            if ($res->status() === 400 && isset($body['generationConfig']['thinkingConfig']) && $this->ditolakKarena($res, 'thinking')) {
                unset($body['generationConfig']['thinkingConfig']);
                continue;
            }
            if ($res->status() === 400 && isset($body['generationConfig']['responseJsonSchema']) && $this->ditolakKarena($res, 'schema')) {
                unset($body['generationConfig']['responseJsonSchema']);
                continue;
            }
            if (in_array($res->status(), [429, 500, 502, 503, 504], true) && ! $this->kuotaHabis($res)) {
                if ($percobaan < count(self::$jedaUlang)) {
                    if (self::$jedaUlang[$percobaan] > 0) {
                        sleep(self::$jedaUlang[$percobaan]);
                    }
                    $percobaan++;
                    continue;
                }
                try {
                    $this->pastikanBerhasil($res, $model);
                } catch (AiGagal $e) {
                    throw new AiGagal($e->getMessage(), 0, new SedangRamai());
                }
            }
            $this->pastikanBerhasil($res, $model);

            return $res->json() ?? [];
        }
    }

    private function bacaJawaban(array $data): array
    {
        if ($blok = $data['promptFeedback']['blockReason'] ?? null) {
            throw new AiGagal('Gemini menolak membaca foto ini (' . $blok . ').');
        }
        $kandidat = $data['candidates'][0] ?? null;
        if (! $kandidat) {
            throw new AiGagal('Gemini tidak memberi jawaban. Coba lagi.');
        }
        $teks = '';
        foreach ($kandidat['content']['parts'] ?? [] as $p) {
            if (empty($p['thought']) && isset($p['text'])) {
                $teks .= $p['text'];
            }
        }
        $selesai = $kandidat['finishReason'] ?? 'STOP';
        if ($selesai === 'MAX_TOKENS') {
            throw new AiGagal('Jawaban Gemini terpotong (nota terlalu panjang). Coba foto per halaman.');
        }
        if ($teks === '' && $selesai !== 'STOP') {
            throw new AiGagal('Gemini berhenti tanpa jawaban (' . $selesai . ').');
        }

        $json = self::uraiJson($teks);
        if ($json === null) {
            throw new AiGagal('Jawaban Gemini bukan JSON yang bisa dibaca. Coba lagi atau ganti model.');
        }

        $u = $data['usageMetadata'] ?? [];
        $keluar = isset($u['candidatesTokenCount']) || isset($u['thoughtsTokenCount'])
            ? (int) ($u['candidatesTokenCount'] ?? 0) + (int) ($u['thoughtsTokenCount'] ?? 0)
            : null;

        return [
            'json'          => $json,
            'input_tokens'  => isset($u['promptTokenCount']) ? (int) $u['promptTokenCount'] : null,
            'output_tokens' => $keluar,
            'total_tokens'  => isset($u['totalTokenCount']) ? (int) $u['totalTokenCount'] : null,
        ];
    }

    public function daftarModel(): array
    {
        $model = [];
        $token = null;
        for ($hal = 0; $hal < 5; $hal++) {
            $res = $this->kirim('get', '/v1beta/models', null, array_filter(['pageSize' => 1000, 'pageToken' => $token]));
            $this->pastikanBerhasil($res);
            foreach ($res->json('models') ?? [] as $m) {
                if (! in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
                    continue;
                }
                $id = preg_replace('#^models/#', '', (string) ($m['name'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $model[] = ['id' => $id, 'label' => trim(($m['displayName'] ?? $id) . ($id !== ($m['displayName'] ?? '') ? ' (' . $id . ')' : ''))];
            }
            $token = $res->json('nextPageToken');
            if (! $token) {
                break;
            }
        }
        usort($model, fn ($a, $b) => strcmp($a['id'], $b['id']));

        return $model;
    }

    /** Ambil objek JSON dari teks jawaban (kadang dibungkus ```json ... ```). */
    public static function uraiJson(string $teks): ?array
    {
        $teks = trim($teks);
        $teks = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $teks);
        $data = json_decode($teks, true);
        if (! is_array($data)) {
            $a = strpos($teks, '{');
            $b = strrpos($teks, '}');
            if ($a !== false && $b > $a) {
                $data = json_decode(substr($teks, $a, $b - $a + 1), true);
            }
        }

        return is_array($data) ? $data : null;
    }

    private function kirim(string $metode, string $path, ?array $body = null, array $query = []): Response
    {
        try {
            $req = Http::withHeaders(['x-goog-api-key' => $this->kunci])
                ->acceptJson()
                ->connectTimeout(15)
                ->timeout($this->timeout);

            return $metode === 'get'
                ? $req->get($this->base . $path, $query)
                : $req->post($this->base . $path, $body);
        } catch (ConnectionException $e) {
            $pesan = $e->getMessage();
            throw new AiGagal(match (true) {
                str_contains(strtolower($pesan), 'timed out')
                    => 'Gemini tidak menjawab dalam ' . $this->timeout . ' detik. Coba lagi, atau naikkan batas waktu di Pengaturan AI.',
                str_contains($pesan, 'cURL error 60') || str_contains($pesan, 'cURL error 77')
                    => 'Sertifikat SSL di server ini belum diatur, jadi koneksi aman ke Gemini gagal. Isi curl.cainfo dan openssl.cafile di php.ini dengan file cacert.pem.',
                default
                    => 'Tidak bisa terhubung ke Gemini: ' . mb_substr($pesan, 0, 200),
            });
        }
    }

    private function ditolakKarena(Response $res, string $kata): bool
    {
        $pesan = (string) ($res->json('error.message') ?? $res->body());

        return stripos($pesan, $kata) !== false && stripos($pesan, 'api key') === false;
    }

    /** 429 karena kuota/tagihan habis (bukan sekadar ramai): mencoba ulang tidak menolong. */
    private function kuotaHabis(Response $res): bool
    {
        $pesan = strtolower((string) ($res->json('error.message') ?? ''));

        return $res->status() === 429 && (str_contains($pesan, 'quota') || str_contains($pesan, 'billing'));
    }

    private function pastikanBerhasil(Response $res, ?string $model = null): void
    {
        if ($res->successful()) {
            return;
        }
        $pesanApi = mb_substr((string) ($res->json('error.message') ?? strip_tags($res->body())), 0, 250);
        $status   = (string) ($res->json('error.status') ?? '');

        $pesan = match (true) {
            $res->status() === 400 && (stripos($pesanApi, 'api key') !== false || $status === 'INVALID_ARGUMENT' && stripos($pesanApi, 'key') !== false)
                => 'API key Gemini ditolak. Periksa key di Pengaturan AI.',
            $res->status() === 401, $res->status() === 403
                => 'Akses ke Gemini ditolak (key salah, API belum diaktifkan, atau wilayah tidak didukung).',
            $res->status() === 404
                => 'Model "' . ($model ?? $this->model) . '" tidak ditemukan atau tidak tersedia lagi. Pilih ulang model di Pengaturan AI.',
            $res->status() === 429
                => 'Kuota/batas pemakaian Gemini habis untuk sementara. Coba lagi nanti atau cek paket API.',
            $res->status() === 503
                => 'Model ' . ($model ?? $this->model) . ' sedang ramai dipakai (503) dan sudah dicoba ulang.',
            $res->status() >= 500
                => 'Server Gemini sedang bermasalah (' . $res->status() . '). Coba lagi sebentar lagi.',
            default
                => 'Gemini menolak permintaan (' . $res->status() . ').',
        };

        throw new AiGagal($pesan . ($pesanApi !== '' ? ' — ' . $pesanApi : ''));
    }
}
