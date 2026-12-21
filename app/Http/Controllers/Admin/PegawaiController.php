<?php

namespace App\Http\Controllers\Admin;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Pengaturan > Pegawai: semua pegawai ada di tabel cashiers. Jenis 'kasir' bisa login
 * kasir (perlu email & password); 'non_kasir' (gudang, sopir, ...) hanya untuk absensi.
 * Setiap pegawai punya toko utama (cashiers.store_id) dan boleh punya toko tambahan
 * (cashier_stores) bila bekerja bergantian di beberapa toko; kasir hanya berjualan di toko-toko itu.
 */
class PegawaiController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Pegawai hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index()
    {
        // Dibuat di GET: ALTER TABLE di MySQL menutup transaksi AtomicRequest untuk POST.
        if (! Cashier::pastikanKolom()) {
            return view('admin.pegawai', ['kolomAda' => false]);
        }

        $adaHp     = \App\Models\PosDevice::tabelAda() && \App\Models\PosDevice::kolomMenuAda();
        $tabelToko = Cashier::tabelTokoAda();
        $pegawai   = Cashier::when($adaHp, fn ($q) => $q->with(['devices' => fn ($d) => $d->orderBy('code')]))
            ->when($tabelToko, fn ($q) => $q->with(['tokoTambahan' => fn ($t) => $t->orderBy('stores.id')]))
            ->whereNull('deleted_at')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('admin.pegawai', [
            'kolomAda' => true,
            'pegawai'  => $pegawai,
            'toko'     => Store::aktif(),
            'namaToko' => Store::namaPerId(),
            'tabelToko' => $tabelToko,
        ]);
    }

    public function store(Request $request)
    {
        $pegawai = new Cashier(['is_active' => true]);
        $this->simpan($request, $pegawai);

        return redirect()->route('admin.pegawai.index')->with('pegawai_ok', $pegawai->name . ' ditambahkan.');
    }

    public function update(Request $request, Cashier $pegawai)
    {
        $this->simpan($request, $pegawai);

        return redirect()->route('admin.pegawai.index')->with('pegawai_ok', 'Data ' . $pegawai->name . ' disimpan.');
    }

    public function toggle(Cashier $pegawai)
    {
        $pegawai->is_active = ! $pegawai->is_active;
        $pegawai->save();

        return redirect()->route('admin.pegawai.index')
            ->with('pegawai_ok', $pegawai->name . ($pegawai->is_active ? ' diaktifkan.' : ' dinonaktifkan.'));
    }

    /** Kasir butuh email & password untuk login; non-kasir boleh tanpa keduanya. */
    private function simpan(Request $request, Cashier $pegawai): void
    {
        abort_unless(Cashier::kolomJenisAda(), 422, 'Buka halaman Pegawai sekali dulu supaya kolomnya dibuat.');

        $kasir = $request->input('jenis') === 'kasir';
        $data  = $request->validate([
            'name'     => 'required|string|max:255',
            'jenis'    => ['required', Rule::in(array_keys(Cashier::JENIS))],
            // Toko tempat pegawai bekerja. Kasir hanya bisa berjualan di toko ini (TokoAktif).
            'store_id' => ['required', 'integer', Store::aturanAktif()],
            // Toko lain tempat pegawai juga bekerja (bergantian); toko utama diabaikan bila ikut dicentang.
            'toko_lain'   => 'nullable|array',
            'toko_lain.*' => ['integer', Store::aturanAktif()],
            'email'    => [
                Rule::requiredIf($kasir), 'nullable', 'email', 'max:255',
                Rule::unique('cashiers', 'email')->ignore($pegawai->id),
            ],
            'password' => [Rule::requiredIf($kasir && ! $pegawai->password), 'nullable', 'string', 'min:6', 'max:100'],
        ], [
            'email.required'    => 'Pegawai kasir butuh email untuk login kasir.',
            'email.unique'      => 'Email ini sudah dipakai pegawai lain.',
            'password.required' => 'Pegawai kasir butuh password untuk login kasir.',
            'store_id.required' => 'Pilih toko tempat pegawai bekerja.',
            'store_id.exists'   => 'Toko tidak ditemukan atau sudah nonaktif.',
            'toko_lain.*.exists' => 'Toko tambahan tidak ditemukan atau sudah nonaktif.',
        ]);

        $pegawai->name  = $data['name'];
        $pegawai->jenis = $data['jenis'];
        $pegawai->store_id = (int) $data['store_id'];
        // Email non-kasir disimpan kalau diisi: kalau suatu saat dijadikan kasir lagi, tinggal ganti jenisnya.
        $pegawai->email = ($data['email'] ?? '') !== '' ? $data['email'] : null;
        if (($data['password'] ?? '') !== '') {
            // Sama dengan cara cek di LoginController::credentials dan API Kasir HP.
            $pegawai->password = Hash::make($data['password'] . Cashier::PASSWORD_SUFFIX);
        }
        $pegawai->save();

        if (Cashier::tabelTokoAda()) {
            $aktif = Store::aktif()->pluck('id')->map(fn ($id) => (int) $id)->all();
            // Toko tambahan yang kini nonaktif tidak tampil di form, jadi tetap disimpan.
            $nonaktif = $pegawai->tokoTambahan()->pluck('stores.id')->map(fn ($id) => (int) $id)
                ->reject(fn ($id) => in_array($id, $aktif, true))->all();
            $pilih = array_map('intval', $data['toko_lain'] ?? []);
            $ids   = array_values(array_diff(array_unique(array_merge($pilih, $nonaktif)), [$pegawai->store_id]));
            $pegawai->tokoTambahan()->sync($ids);
            $pegawai->lupakanToko();
        }
    }
}
