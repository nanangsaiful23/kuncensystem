<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Services\Ai\Ai;
use App\Services\Ai\AiGagal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pengaturan > Pengaturan AI (khusus superadmin): penyedia, model, API key
 * yang dipakai fitur AI (baca foto nota di Tambah Loading), plus log
 * pemakaiannya. Ganti penyedia/model kapan saja sesuai API yang dibayar.
 */
class AiSettingController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Pengaturan AI hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        // Dibuat di GET: CREATE TABLE di MySQL menutup transaksi AtomicRequest untuk POST.
        $tabelAda = AiSetting::pastikanTabel();

        $settings = $tabelAda ? AiSetting::all()->keyBy('provider') : collect();
        $aktif    = $settings->firstWhere('is_active', true);
        $pilihan  = $request->get('provider');
        if (! isset(AiSetting::PENYEDIA[$pilihan ?? ''])) {
            $pilihan = $aktif->provider ?? 'gemini';
        }
        $setting = $settings[$pilihan] ?? new AiSetting(['provider' => $pilihan, 'timeout' => AiSetting::TIMEOUT_BAWAAN, 'thinking' => AiSetting::BERPIKIR_BAWAAN]);

        $logs = collect();
        $ringkasan = collect();
        if ($tabelAda) {
            $logs = AiUsageLog::with('admin')->orderByDesc('id')->limit(30)->get();
            $ringkasan = AiUsageLog::where('created_at', '>=', now()->subDays(30))
                ->groupBy('provider', 'model')
                ->orderBy('provider')
                ->get([
                    'provider', 'model',
                    DB::raw('COUNT(*) AS panggilan'),
                    DB::raw("SUM(status = 'ok') AS berhasil"),
                    DB::raw('SUM(COALESCE(input_tokens, 0)) AS token_masuk'),
                    DB::raw('SUM(COALESCE(output_tokens, 0)) AS token_keluar'),
                    DB::raw("ROUND(AVG(CASE WHEN status = 'ok' THEN total_tokens END)) AS rata_token"),
                    DB::raw("ROUND(AVG(CASE WHEN status = 'ok' THEN duration_ms END) / 1000, 1) AS rata_detik"),
                ]);
        }

        return view('admin.pengaturan-ai', [
            'tabelAda'  => $tabelAda,
            'setting'   => $setting,
            'aktif'     => $aktif,
            'siap'      => (bool) AiSetting::aktif(),
            'logs'      => $logs,
            'ringkasan' => $ringkasan,
        ]);
    }

    public function update(Request $request)
    {
        if (! AiSetting::punyaTabel()) {
            return back()->with('ai_error', 'Tabel ai_settings belum ada dan gagal dibuat otomatis. Jalankan docs/sql/2026-12-03-pengaturan-ai.sql di phpMyAdmin.');
        }

        $data = $request->validate([
            'provider'  => 'required|in:' . implode(',', array_keys(AiSetting::PENYEDIA)),
            'model'     => 'nullable|string|max:100',
            'fallback_model' => 'nullable|string|max:100',
            'thinking'  => 'nullable|in:' . implode(',', array_keys(AiSetting::BERPIKIR)),
            'api_key'   => 'nullable|string|max:500',
            'base_url'  => 'nullable|url|max:255',
            'timeout'   => 'nullable|integer|min:15|max:300',
            'is_active' => 'nullable|boolean',
            'hapus_key' => 'nullable|boolean',
        ]);

        $s = AiSetting::firstOrNew(['provider' => $data['provider']]);
        $s->model    = trim((string) ($data['model'] ?? '')) ?: null;
        $s->fallback_model = trim((string) ($data['fallback_model'] ?? '')) ?: null;
        $s->thinking = ($data['thinking'] ?? '') ?: null;
        $s->base_url = trim((string) ($data['base_url'] ?? '')) ?: null;
        $s->timeout  = (int) ($data['timeout'] ?? 0) ?: AiSetting::TIMEOUT_BAWAAN;
        if ($request->boolean('hapus_key')) {
            $s->aturKunci(null);
        } elseif (trim((string) ($data['api_key'] ?? '')) !== '') {
            $s->aturKunci($data['api_key']);   // kosong = key lama tetap
        }
        $s->updated_by = \Auth::user()->id;

        $aktifkan = $request->boolean('is_active');
        if ($aktifkan) {
            AiSetting::where('provider', '!=', $s->provider)->update(['is_active' => 0]);
        }
        $s->is_active = $aktifkan;
        $s->save();

        $pesan = 'Pengaturan ' . $s->labelPenyedia() . ' disimpan.';
        if ($aktifkan && ! AiSetting::aktif()) {
            $pesan .= ' Belum bisa dipakai: lengkapi model dan API key' . (AiSetting::PENYEDIA[$s->provider]['siap'] ? '' : ' (penyedia ini juga belum didukung)') . '.';
        }

        return redirect()->route('admin.pengaturan-ai.index', ['provider' => $s->provider])->with('ai_ok', $pesan);
    }

    /**
     * POST /admin/pengaturan-ai/model: daftar model untuk key yang diketik
     * (atau key tersimpan kalau kosong). Sekaligus tes koneksi.
     */
    public function models(Request $request)
    {
        $data = $request->validate([
            'provider' => 'required|in:' . implode(',', array_keys(AiSetting::PENYEDIA)),
            'api_key'  => 'nullable|string|max:500',
            'base_url' => 'nullable|url|max:255',
        ]);

        $tersimpan = AiSetting::punyaTabel() ? AiSetting::where('provider', $data['provider'])->first() : null;
        $s = new AiSetting(['provider' => $data['provider'], 'model' => '-', 'timeout' => 30]);
        $s->base_url = trim((string) ($data['base_url'] ?? '')) ?: $tersimpan?->base_url;
        $s->aturKunci(trim((string) ($data['api_key'] ?? '')) ?: $tersimpan?->kunci());

        try {
            $model = Ai::penyedia($s)->daftarModel();
        } catch (AiGagal $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['models' => $model]);
    }
}
