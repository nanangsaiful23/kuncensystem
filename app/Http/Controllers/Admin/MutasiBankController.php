<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankMutation;
use App\Models\BankMutationRule;
use App\Services\Ai\AiGagal;
use App\Services\BacaMutasi;
use App\Services\MutasiBank;
use App\Services\TokoAktif;
use Illuminate\Http\Request;

/**
 * Laporan Keuangan > Mutasi Bank: unggah file mutasi rekening, periksa hasil
 * bacaannya, lalu mutasi yang belum punya jurnal dijurnal dengan sekali klik.
 */
class MutasiBankController extends Controller
{
    private const SESI = 'mutasi_bank_pratinjau';

    public function __construct()
    {
        $this->middleware('admin');
    }

    private function cekAkses(): void
    {
        abort_unless(canMenu('keuangan.mutasi_bank'), 403);
    }

    /** Akun bank terpilih (form / sesi / 1112). */
    private function akun(Request $request): Account
    {
        $daftar = MutasiBank::akunBank();
        $id = (int) ($request->input('akun') ?: session('mutasi_bank_akun'));
        $akun = $daftar->firstWhere('id', $id) ?? $daftar->firstWhere('code', '1112') ?? $daftar->first();
        abort_unless($akun, 422, 'Belum ada akun kas bank (kode 111x).');
        session(['mutasi_bank_akun' => $akun->id]);

        return $akun;
    }

    /** Batas selisih untuk usulan "cocok, ada selisih" (form / sesi / bawaan). */
    private function batas(Request $request): float
    {
        if ($request->filled('batas')) {
            session(['mutasi_bank_batas' => max(0, min(MutasiBank::BATAS_SELISIH_MAKS, (int) $request->input('batas')))]);
        }

        return (float) session('mutasi_bank_batas', MutasiBank::BATAS_SELISIH);
    }

    private static function pesanSelisih(int $n): string
    {
        return $n ? ' ' . $n . ' cocok dengan selisih kecil, periksa di tab "Cocok, ada selisih".' : '';
    }

    public function index(Request $request)
    {
        $this->cekAkses();
        $akun = $this->akun($request);
        $status = in_array($request->get('status'), ['baru', 'selisih', 'cocok', 'jurnal', 'abaikan', 'semua', 'tanpa-mutasi'], true) ? $request->get('status') : 'baru';
        $dari = $this->tgl($request->get('dari'));
        $sampai = $this->tgl($request->get('sampai'));

        $hitung = BankMutation::where('account_id', $akun->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $rentang = BankMutation::where('account_id', $akun->id)->selectRaw('min(mutation_date) dari, max(mutation_date) sampai')->first();

        $mutasi = collect();
        $tanpaMutasi = collect();
        if ($status === 'tanpa-mutasi') {
            if ($rentang && $rentang->dari) {
                $tanpaMutasi = MutasiBank::jurnalTanpaMutasi($akun->id, max($dari ?? $rentang->dari, $rentang->dari), min($sampai ?? $rentang->sampai, $rentang->sampai));
            }
        } else {
            $mutasi = BankMutation::with('journal')->where('account_id', $akun->id)
                ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
                ->when($dari, fn ($q) => $q->where('mutation_date', '>=', $dari))
                ->when($sampai, fn ($q) => $q->where('mutation_date', '<=', $sampai))
                ->orderBy('mutation_date')->orderBy('mutation_time')->orderBy('id')
                ->paginate(200)->withQueryString();
        }

        return view('admin.mutasi-bank', [
            'default'     => ['page_name' => 'Mutasi Bank'],
            'akun'        => $akun,
            'akunBank'    => MutasiBank::akunBank(),
            'akunLawan'   => Account::where('id', '<>', $akun->id)->orderBy('code')->get(['id', 'code', 'name']),
            'status'      => $status,
            'dari'        => $dari,
            'sampai'      => $sampai,
            'hitung'      => $hitung,
            'rentang'     => $rentang,
            'mutasi'      => $mutasi,
            'saran'       => $status === 'baru' ? MutasiBank::saran($mutasi) : [],
            'tanpaMutasi' => $tanpaMutasi,
            'aturan'      => BankMutationRule::orderBy('keyword')->get(),
            'batas'       => $this->batas($request),
            // Akun bawaan jurnal selisih: bank lebih -> Pendapatan Lain-lain, bank kurang -> Biaya Lain-lain.
            'akunSelisih' => ['lebih' => Account::where('code', '6101')->value('id'), 'kurang' => Account::where('code', '5223')->value('id')],
            'namaToko'    => TokoAktif::nama(),
        ]);
    }

    /** Baca file lalu tampilkan pratinjau (belum disimpan). */
    public function baca(Request $request, BacaMutasi $baca)
    {
        $this->cekAkses();
        $akun = $this->akun($request);
        $request->validate([
            'berkas'   => 'required|array|min:1|max:' . BacaMutasi::MAKS_BERKAS,
            'berkas.*' => 'required|file|max:10240|extensions:csv,txt,xlsx,xls,pdf,jpg,jpeg,png,webp',
        ], [
            'berkas.required'     => 'Pilih file mutasi dulu.',
            'berkas.max'          => 'Maksimal ' . BacaMutasi::MAKS_BERKAS . ' file sekali unggah.',
            'berkas.*.extensions' => 'File harus CSV, Excel, PDF, atau foto (JPG/PNG/WEBP).',
            'berkas.*.max'        => 'Satu file maksimal 10 MB.',
        ]);

        @set_time_limit(\App\Services\BacaNota::batasDetik() + 60);

        try {
            $hasil = $baca->baca($request->file('berkas'));
        } catch (AiGagal|\InvalidArgumentException $e) {
            return redirect()->route('admin.mutasi-bank', ['akun' => $akun->id])->with('mutasi_galat', $e->getMessage());
        }

        $hasil['baris'] = MutasiBank::beriHash($hasil['baris']);
        $ada = MutasiBank::sudahAda($akun->id, array_column($hasil['baris'], 'hash'));
        foreach ($hasil['baris'] as &$b) {
            $b['sudah_ada'] = isset($ada[$b['hash']]);
        }
        unset($b);

        session([self::SESI => $hasil + [
            'akun'   => $akun->id,
            'toko'   => tokoAktif(),
            'sumber' => implode(', ', array_map(fn ($f) => $f->getClientOriginalName(), $request->file('berkas'))),
        ]]);

        return redirect()->route('admin.mutasi-bank.pratinjau');
    }

    public function pratinjau()
    {
        $this->cekAkses();
        $data = session(self::SESI);
        if (! $data || ($data['toko'] ?? null) !== tokoAktif()) {
            return redirect()->route('admin.mutasi-bank');
        }

        return view('admin.mutasi-bank-pratinjau', [
            'default'  => ['page_name' => 'Periksa Mutasi Bank'],
            'data'     => $data,
            'akun'     => Account::find($data['akun']),
            'namaToko' => TokoAktif::nama(),
        ]);
    }

    public function simpan(Request $request)
    {
        $this->cekAkses();
        $data = session(self::SESI);
        if (! $data || ($data['toko'] ?? null) !== tokoAktif()) {
            return redirect()->route('admin.mutasi-bank')->with('mutasi_galat', 'Pratinjau sudah tidak ada atau toko aktif berganti. Unggah ulang filenya.');
        }
        session()->forget(self::SESI);

        $hasil = MutasiBank::simpan($data['akun'], $data['baris'], $data['sumber'] ?? null);
        $cocok = MutasiBank::cocokkan($data['akun']);
        $selisih = MutasiBank::cocokkanSelisih($data['akun'], $this->batas($request));

        $pesan = $hasil['baru'] . ' mutasi baru disimpan';
        if ($hasil['dobel']) {
            $pesan .= ', ' . $hasil['dobel'] . ' sudah pernah diunggah (dilewati)';
        }
        $pesan .= '. ' . $cocok . ' otomatis cocok dengan jurnal yang sudah ada.' . self::pesanSelisih($selisih);

        return redirect()->route('admin.mutasi-bank', ['akun' => $data['akun']])->with('mutasi_pesan', $pesan);
    }

    public function cocokkan(Request $request)
    {
        $this->cekAkses();
        $akun = $this->akun($request);
        $n = MutasiBank::cocokkan($akun->id);
        $selisih = MutasiBank::cocokkanSelisih($akun->id, $this->batas($request));

        return back()->with('mutasi_pesan', $n . ' mutasi cocok dengan jurnal yang sudah ada.' . self::pesanSelisih($selisih));
    }

    /** Konfirmasi / tolak pasangan "cocok, ada selisih" yang dicentang. */
    public function selisih(Request $request)
    {
        $this->cekAkses();
        $pilih = array_map('intval', array_keys(array_filter((array) $request->input('pilih', []))));
        if (! $pilih) {
            return back()->with('mutasi_galat', 'Centang dulu mutasi yang mau diproses.');
        }
        $mutasi = BankMutation::with('journal')->whereIn('id', $pilih)->where('status', BankMutation::SELISIH)->get();

        if ($request->input('aksi') === 'tolak') {
            $mutasi->each(fn ($m) => MutasiBank::tolakSelisih($m));

            return back()->with('mutasi_pesan', $mutasi->count() . ' pasangan ditolak; mutasinya kembali ke "Belum diurus".');
        }

        $akun = (array) $request->input('akun_selisih', []);
        $nama = (array) $request->input('nama', []);
        $jadi = 0;
        $galat = [];
        foreach ($mutasi as $m) {
            try {
                MutasiBank::konfirmasiSelisih($m, (int) ($akun[$m->id] ?? 0), $nama[$m->id] ?? null);
                $jadi++;
            } catch (\InvalidArgumentException|\Illuminate\Validation\ValidationException $e) {
                $galat[] = $e instanceof \Illuminate\Validation\ValidationException ? 'Mutasi ' . $m->mutation_date . ': ' . collect($e->errors())->flatten()->first() : $e->getMessage();
            }
        }

        $kembali = back()->with('mutasi_pesan', $jadi . ' pasangan dikonfirmasi cocok.');

        return $galat ? $kembali->with('mutasi_galat', implode("\n", $galat)) : $kembali;
    }

    /** Jurnalkan / abaikan mutasi yang dicentang. */
    public function proses(Request $request)
    {
        $this->cekAkses();
        $pilih = array_map('intval', array_keys(array_filter((array) $request->input('pilih', []))));
        if (! $pilih) {
            return back()->with('mutasi_galat', 'Centang dulu mutasi yang mau diproses.');
        }
        $mutasi = BankMutation::whereIn('id', $pilih)->where('status', BankMutation::BARU)->get();

        if ($request->input('aksi') === 'abaikan') {
            BankMutation::whereIn('id', $mutasi->pluck('id'))->update(['status' => BankMutation::ABAIKAN]);

            return back()->with('mutasi_pesan', $mutasi->count() . ' mutasi diabaikan.');
        }

        $akun = (array) $request->input('akun_lawan', []);
        $nama = (array) $request->input('nama', []);
        $kunci = (array) $request->input('kunci', []);
        $jadi = 0;
        $galat = [];
        foreach ($mutasi as $m) {
            if (empty($akun[$m->id])) {
                $galat[] = 'Mutasi ' . $m->mutation_date . ' Rp ' . number_format($m->amount, 0, ',', '.') . ': akun lawan belum dipilih.';
                continue;
            }
            try {
                MutasiBank::jurnalkan($m, (int) $akun[$m->id], $nama[$m->id] ?? null, $kunci[$m->id] ?? null);
                $jadi++;
            } catch (\InvalidArgumentException|\Illuminate\Validation\ValidationException $e) {
                $galat[] = $e instanceof \Illuminate\Validation\ValidationException ? 'Mutasi ' . $m->mutation_date . ': ' . collect($e->errors())->flatten()->first() : $e->getMessage();
            }
        }

        $kembali = back()->with('mutasi_pesan', $jadi . ' mutasi dijurnal.');

        return $galat ? $kembali->with('mutasi_galat', implode("\n", $galat)) : $kembali;
    }

    public function batal($id)
    {
        $this->cekAkses();
        $m = BankMutation::findOrFail($id);
        try {
            MutasiBank::batal($m);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->with('mutasi_galat', collect($e->errors())->flatten()->first());
        }

        return back()->with('mutasi_pesan', 'Mutasi ' . $m->mutation_date . ' dikembalikan ke "Belum diurus".');
    }

    public function hapusAturan($id)
    {
        $this->cekAkses();
        BankMutationRule::findOrFail($id)->delete();

        return back()->with('mutasi_pesan', 'Aturan dihapus.');
    }

    private function tgl(?string $v): ?string
    {
        return $v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }
}
