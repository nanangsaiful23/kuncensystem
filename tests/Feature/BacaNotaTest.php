<?php

namespace Tests\Feature;

use App\Services\Ai\AiGagal;
use App\Services\Ai\GeminiAi;
use App\Services\BacaNota;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Baca foto nota lewat AI: adaptor Gemini (HTTP dipalsukan) dan perapian hasilnya. */
class BacaNotaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        GeminiAi::$jedaUlang = [0, 0];   // coba ulang tanpa menunggu
    }

    private function gambar(): array
    {
        return [['mime' => 'image/jpeg', 'data' => 'JPEGDATA']];
    }

    private function jawabanGemini(string $teks, array $extra = []): array
    {
        return array_replace_recursive([
            'candidates'    => [['content' => ['parts' => [['text' => $teks]]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['promptTokenCount' => 1200, 'candidatesTokenCount' => 300, 'thoughtsTokenCount' => 50, 'totalTokenCount' => 1550],
        ], $extra);
    }

    public function test_gemini_mengirim_gambar_dan_skema_lalu_membaca_json(): void
    {
        Http::fake(['*' => Http::response($this->jawabanGemini('{"distributor":"PT ABC","items":[]}'))]);

        $hasil = (new GeminiAi('KEY123', 'models/gemini-x-flash', null, 90, 'low'))->jsonDariGambar($this->gambar(), 'baca', ['type' => 'object']);

        $this->assertSame('PT ABC', $hasil['json']['distributor']);
        $this->assertSame(1200, $hasil['input_tokens']);
        $this->assertSame(350, $hasil['output_tokens']);   // termasuk token berpikir
        $this->assertSame(1550, $hasil['total_tokens']);

        Http::assertSent(function (Request $r) {
            $part = $r['contents'][0]['parts'][1]['inline_data'] ?? null;

            return $r->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-x-flash:generateContent'
                && $r->hasHeader('x-goog-api-key', 'KEY123')
                && $r['generationConfig']['responseMimeType'] === 'application/json'
                && $r['generationConfig']['responseJsonSchema'] === ['type' => 'object']
                && $r['generationConfig']['thinkingConfig'] === ['thinkingLevel' => 'LOW']
                && $part === ['mime_type' => 'image/jpeg', 'data' => base64_encode('JPEGDATA')];
        });
    }

    public function test_skema_ditolak_dicoba_lagi_tanpa_skema(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['code' => 400, 'message' => 'Invalid JSON payload received. Unknown name "responseJsonSchema"', 'status' => 'INVALID_ARGUMENT']], 400)
            ->push($this->jawabanGemini("```json\n{\"items\":[1]}\n```"))]);

        $hasil = (new GeminiAi('K', 'm'))->jsonDariGambar($this->gambar(), 'baca', ['type' => 'object']);

        $this->assertSame([1], $hasil['json']['items']);
        Http::assertSentCount(2);
    }

    public function test_pesan_gagal_mudah_dipahami(): void
    {
        $kasus = [
            [['error' => ['code' => 400, 'message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT']], 400, 'API key Gemini ditolak'],
            [['error' => ['code' => 404, 'message' => 'models/x is not found']], 404, 'tidak ditemukan'],
            [['error' => ['code' => 429, 'message' => 'You exceeded your current quota']], 429, 'Kuota'],
        ];
        $urutan = Http::sequence();
        foreach ($kasus as [$body, $status]) {
            $urutan->push($body, $status);
        }
        Http::fake(['*' => $urutan]);
        foreach ($kasus as [, $status, $harap]) {
            try {
                (new GeminiAi('K', 'x'))->jsonDariGambar($this->gambar(), 'baca', ['type' => 'object']);
                $this->fail('harus gagal: ' . $status);
            } catch (AiGagal $e) {
                $this->assertStringContainsString($harap, $e->getMessage());
            }
        }
    }

    public function test_ramai_dicoba_ulang_lalu_berhasil(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['code' => 503, 'message' => 'This model is currently experiencing high demand.']], 503)
            ->push(['error' => ['code' => 503, 'message' => 'high demand']], 503)
            ->push($this->jawabanGemini('{"items":[]}'))]);

        $hasil = (new GeminiAi('K', 'utama'))->jsonDariGambar($this->gambar(), 'baca', []);

        $this->assertSame('utama', $hasil['model']);
        Http::assertSentCount(3);
    }

    public function test_tetap_ramai_pindah_ke_model_cadangan(): void
    {
        $ramai = ['error' => ['code' => 503, 'message' => 'high demand']];
        Http::fake([
            '*/models/utama:generateContent'    => Http::response($ramai, 503),
            '*/models/cadangan:generateContent' => Http::response($this->jawabanGemini('{"items":[]}')),
        ]);

        $hasil = (new GeminiAi('K', 'utama', null, 90, '', 'cadangan'))->jsonDariGambar($this->gambar(), 'baca', []);

        $this->assertSame('cadangan', $hasil['model']);
        $this->assertCount(1, $hasil['catatan']);
        Http::assertSentCount(4);   // 3x utama (1 + 2 ulang), 1x cadangan
    }

    public function test_ramai_tanpa_cadangan_menyarankan_cadangan(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 503, 'message' => 'high demand']], 503)]);

        try {
            (new GeminiAi('K', 'utama'))->jsonDariGambar($this->gambar(), 'baca', []);
            $this->fail('harus gagal');
        } catch (AiGagal $e) {
            $this->assertStringContainsString('sedang ramai', $e->getMessage());
            $this->assertStringContainsString('model cadangan', $e->getMessage());
        }
    }

    public function test_key_salah_tidak_pindah_ke_cadangan(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 400, 'message' => 'API key not valid.']], 400)]);

        $this->expectException(AiGagal::class);
        try {
            (new GeminiAi('K', 'utama', null, 90, '', 'cadangan'))->jsonDariGambar($this->gambar(), 'baca', []);
        } finally {
            Http::assertSentCount(1);
        }
    }

    public function test_tingkat_berpikir_ditolak_dicoba_tanpa(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['code' => 400, 'message' => 'Thinking level is not supported for this model.']], 400)
            ->push($this->jawabanGemini('{"items":[]}'))]);

        (new GeminiAi('K', 'lama', null, 90, 'low'))->jsonDariGambar($this->gambar(), 'baca', []);

        $kiriman = Http::recorded()->map(fn ($x) => $x[0]['generationConfig'])->all();
        $this->assertArrayHasKey('thinkingConfig', $kiriman[0]);
        $this->assertArrayNotHasKey('thinkingConfig', $kiriman[1]);
    }

    public function test_jawaban_terpotong_atau_bukan_json_gagal(): void
    {
        Http::fake(['*' => Http::response($this->jawabanGemini('{"items": [', ['candidates' => [['finishReason' => 'MAX_TOKENS']]]))]);
        $this->expectException(AiGagal::class);
        (new GeminiAi('K', 'x'))->jsonDariGambar($this->gambar(), 'baca', []);
    }

    public function test_daftar_model_hanya_yang_bisa_generate_content(): void
    {
        Http::fake(['*' => Http::response(['models' => [
            ['name' => 'models/gemini-b-flash', 'displayName' => 'Gemini B Flash', 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
            ['name' => 'models/embedding-1', 'displayName' => 'Embedding', 'supportedGenerationMethods' => ['embedContent']],
            ['name' => 'models/gemini-a-pro', 'supportedGenerationMethods' => ['generateContent']],
        ]])]);

        $model = (new GeminiAi('K', '-'))->daftarModel();

        $this->assertSame(['gemini-a-pro', 'gemini-b-flash'], array_column($model, 'id'));
        $this->assertSame('Gemini B Flash (gemini-b-flash)', $model[1]['label']);
    }

    public function test_hasil_ai_dirapikan(): void
    {
        $n = BacaNota::rapikan([
            'distributor' => '  PT.  Sumber   Rejeki ',
            'tanggal'     => '2026-02-30',
            'items'       => [
                ['no' => '7', 'nama' => ' Nano  nano ', 'kode' => 'NN-1', 'qty' => '2', 'satuan' => 'dus', 'harga_satuan' => '120.000', 'diskon' => -5000, 'subtotal' => 235000, 'expired' => '2028-02'],
                ['nama' => '', 'qty' => 1],
                'bukan array',
            ],
            'total_nota'  => '235.000',
        ]);

        $this->assertSame('PT. Sumber Rejeki', $n['distributor']);
        $this->assertSame('', $n['tanggal']);   // tanggal tidak ada
        $this->assertCount(1, $n['items']);
        $this->assertSame(['no' => 7, 'nama' => 'Nano nano', 'kode' => 'NN-1', 'qty' => 2.0, 'satuan' => 'DUS', 'harga_satuan' => 120000.0, 'diskon' => 5000.0, 'subtotal' => 235000.0, 'expired' => '2028-02-29'], $n['items'][0]);
        $this->assertSame(235000.0, $n['total_nota']);
        $this->assertSame('', $n['no_nota']);
        $this->assertSame(0.0, $n['ppn']);
    }

    public function test_cek_hitungan_baris_dan_total(): void
    {
        $nota = BacaNota::rapikan([
            'items' => [
                ['nama' => 'A', 'qty' => 2, 'harga_satuan' => 10000, 'diskon' => 0, 'subtotal' => 20000],
                ['nama' => 'B', 'qty' => 3, 'harga_satuan' => 5000, 'diskon' => 1000, 'subtotal' => 15000],   // harusnya 14.000
            ],
            'total_nota'  => 33000,
            'diskon_nota' => 2000,
        ]);
        $cek = BacaNota::cekHitungan($nota);

        $this->assertArrayNotHasKey(0, (array) $cek['baris']);
        $this->assertArrayHasKey(1, (array) $cek['baris']);
        $this->assertSame(35000.0, $cek['jumlah_baris']);
        $this->assertSame(33000.0, $cek['hitung_total']);
        $this->assertTrue($cek['total_cocok']);

        $nota['total_nota'] = 50000;
        $this->assertFalse(BacaNota::cekHitungan($nota)['total_cocok']);
    }

    public function test_tanggal_dirapikan(): void
    {
        $this->assertSame('2026-12-01', BacaNota::rapikanTanggal('2026-12-01'));
        $this->assertSame('', BacaNota::rapikanTanggal('2026-02-30'));
        $this->assertSame('', BacaNota::rapikanTanggal('2027-10'));
        $this->assertSame('2027-10-31', BacaNota::rapikanTanggal('2027-10', true));
        $this->assertSame('', BacaNota::rapikanTanggal('10-2027', true));
    }

    /** Nota Marga Nusantara Jaya: kolom akhir "Rp + PPN" = (jumlah − diskon TD) + PPN 11%. */
    public function test_ppn_per_baris_dikenali_bukan_salah_baca(): void
    {
        $nota = BacaNota::rapikan([
            'items' => [
                ['nama' => 'NANO NANO MILKY COKLAT SACHET', 'qty' => 12, 'harga_satuan' => 1990, 'diskon' => 239, 'subtotal' => 26242],
                ['nama' => 'NANO NANO ASAM JAWA', 'qty' => 12, 'harga_satuan' => 1320, 'diskon' => 158, 'subtotal' => 17407],
                ['nama' => 'TINI WINI BITI STROBERI 30 G', 'qty' => 40, 'harga_satuan' => 1523, 'diskon' => 609, 'subtotal' => 66945],
            ],
            'total_nota' => 110594,
        ]);
        $cek = BacaNota::cekHitungan($nota);

        $this->assertSame([], (array) $cek['baris']);
        $this->assertSame(11.0, $cek['ppn_baris']);
        $this->assertTrue($cek['total_cocok']);
    }

    public function test_nama_distributor_dirapikan_tanpa_badan_usaha(): void
    {
        $this->assertSame('SUMBER REJEKI ABADI', BacaNota::rapikanNamaDistributor('PT. Sumber Rejeki Abadi'));
        $this->assertSame('MAJU JAYA', BacaNota::rapikanNamaDistributor('CV Maju-Jaya'));
        $this->assertSame('', BacaNota::rapikanNamaDistributor(null));
    }

    public function test_instruksi_menyebut_banyak_foto(): void
    {
        $this->assertStringContainsString('3 foto', BacaNota::instruksi(3));
        $this->assertStringNotContainsString('foto: semuanya', BacaNota::instruksi(1));
    }
}
