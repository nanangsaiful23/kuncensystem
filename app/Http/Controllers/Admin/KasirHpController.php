<?php

namespace App\Http\Controllers\Admin;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\PosDevice;
use App\Models\PosSyncReject;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pengaturan > Kasir HP: daftar HP kasir, kode pasang, dan transaksi HP yang ditolak.
 * Setiap perangkat terikat ke satu toko (pos_devices.store_id): katalog dan transaksinya
 * mengikuti toko itu (lihat App\Services\TokoAktif).
 */
class KasirHpController extends Controller
{
    private const PESAN_TOKO = [
        'store_id.required' => 'Pilih toko pemilik perangkat.',
        'store_id.exists'   => 'Toko tidak ditemukan atau sudah nonaktif.',
    ];

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Kasir HP hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        // Dibuat di GET (bukan di POST): CREATE/ALTER TABLE di MySQL menutup
        // transaksi yang dibuka AtomicRequest untuk POST.
        if (! PosDevice::pastikanTabel()) {
            return view('admin.kasir-hp', ['tabelAda' => false]);
        }
        $kolomMenu = Cashier::pastikanKolom() && PosDevice::kolomMenuAda();

        $devices = PosDevice::when($kolomMenu, fn ($q) => $q->with('owner'))->orderBy('code')->get();

        $today = DB::table('transactions')
            ->whereNotNull('pos_device_id')
            ->whereNull('deleted_at')
            ->whereDate('created_at', date('Y-m-d'))
            ->groupBy('pos_device_id')
            ->select('pos_device_id', DB::raw('COUNT(*) AS jumlah'), DB::raw('SUM(total_sum_price) AS total'))
            ->get()->keyBy('pos_device_id');

        $tampilSelesai = $request->boolean('selesai');
        // Semua toko (halaman ini hanya untuk superadmin); kolom HP / Nota menyebut toko perangkatnya.
        $rejects = PosSyncReject::with('device')
            ->when(! $tampilSelesai, fn ($q) => $q->whereNull('resolved_at'))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return view('admin.kasir-hp', [
            'tabelAda'      => true,
            'kolomMenu'     => $kolomMenu,
            'pegawai'       => $kolomMenu ? Cashier::whereNull('deleted_at')->where('is_active', 1)->orderBy('name')->get(['id', 'name', 'jenis']) : collect(),
            'devices'       => $devices,
            'today'         => $today,
            'rejects'       => $rejects,
            'tampilSelesai' => $tampilSelesai,
            'openRejects'   => PosSyncReject::whereNull('resolved_at')->count(),
            'toko'          => Store::aktif(),
            'namaToko'      => Store::namaPerId(),
        ]);
    }

    public function store(Request $request)
    {
        $pc = $request->jenis === 'pc';
        $kolomMenu = PosDevice::kolomMenuAda();
        $request->validate([
            'name'       => 'required|string|max:100',
            'jenis'      => 'nullable|in:hp,pc',
            'store_id'   => ['required', 'integer', Store::aturanAktif()],
            // HP baru bawaannya menu Absen saja, jadi harus jelas milik pegawai siapa.
            'cashier_id' => [Rule::requiredIf($kolomMenu && ! $pc), 'nullable', 'integer', Rule::exists('cashiers', 'id')->whereNull('deleted_at')],
        ], [
            'cashier_id.required' => 'Pilih pegawai pemilik HP (HP baru bawaannya untuk absen pegawai itu).',
        ] + self::PESAN_TOKO);

        $device = new PosDevice([
            'name'       => $request->name,
            'code'       => PosDevice::nextCode($pc ? 'PC' : 'HP'),
            'is_active'  => true,
            'created_by' => \Auth::user()->id,
        ]);
        $device->store_id = (int) $request->store_id;
        if ($kolomMenu) {
            $device->aturMenu($pc ? PosDevice::MENU_BAWAAN_PC : PosDevice::MENU_BAWAAN_HP);
            $device->cashier_id = $request->cashier_id ?: null;
        }
        $device->save();
        $code = $device->newPairCode();

        return redirect()->route('admin.kasir-hp.index')->with('kasir_hp_pair', self::dataPasang($device, $code));
    }

    /** Isi kotak kode pasang: nama perangkat, toko, dan kodenya. */
    private static function dataPasang(PosDevice $device, string $code): array
    {
        return [
            'device' => $device->name . ' (' . $device->code . ')',
            'toko'   => $device->store_id ? (Store::find($device->store_id)?->name ?? 'toko ' . $device->store_id) : null,
            'code'   => $code,
        ];
    }

    /** Ubah nama, menu yang tampil di aplikasi, dan pegawai pemilik HP. */
    public function update(Request $request, PosDevice $device)
    {
        abort_unless(PosDevice::kolomMenuAda(), 422, 'Buka halaman Kasir HP sekali dulu supaya kolomnya dibuat.');

        $menus = (array) $request->input('menus', []);
        $data  = $request->validate([
            'name'       => 'required|string|max:100',
            'menus'      => 'required|array|min:1',
            'menus.*'    => ['string', Rule::in(array_keys(PosDevice::MENU))],
            'store_id'   => ['required', 'integer', Store::aturanAktif()],
            'cashier_id' => [
                Rule::requiredIf(in_array('absen', $menus, true)), 'nullable', 'integer',
                Rule::exists('cashiers', 'id')->whereNull('deleted_at'),
            ],
        ], [
            'menus.required'      => 'Centang minimal satu menu.',
            'cashier_id.required' => 'Menu Absen butuh pegawai pemilik HP.',
        ] + self::PESAN_TOKO);

        $pindahToko = (int) $device->store_id !== (int) $data['store_id'];

        $device->name       = $data['name'];
        $device->store_id   = (int) $data['store_id'];
        $device->cashier_id = $data['cashier_id'] ?? null;
        $device->aturMenu($data['menus']);
        $device->save();

        $pesan = $device->name . ' (' . $device->code . ') disimpan. HP mengikuti menu baru saat terhubung ke internet.';
        if ($pindahToko) {
            $pesan .= ' Perangkat sekarang milik ' . (Store::find($device->store_id)?->name ?? 'toko ' . $device->store_id)
                . ': transaksi yang belum terkirim dari perangkat ini ikut masuk ke toko tersebut,'
                . ' dan data barang (harga & stok) di perangkat diunduh ulang semua saat sinkron berikutnya.'
                . ' Kasir yang login di perangkat harus pegawai toko itu.';
        }

        return redirect()->route('admin.kasir-hp.index')->with('kasir_hp_ok', $pesan);
    }

    public function pairCode(PosDevice $device)
    {
        abort_unless($device->is_active, 422, 'Aktifkan perangkat dulu.');

        $code = $device->newPairCode();

        return redirect()->route('admin.kasir-hp.index')->with('kasir_hp_pair', self::dataPasang($device, $code));
    }

    public function toggle(PosDevice $device)
    {
        $device->is_active = ! $device->is_active;
        if (! $device->is_active) {
            // Kode pasang yang belum dipakai ikut batal.
            $device->pair_code       = null;
            $device->pair_expires_at = null;
        }
        $device->save();

        return redirect()->route('admin.kasir-hp.index')->with('kasir_hp_ok', $device->name . ($device->is_active ? ' diaktifkan lagi.' : ' dinonaktifkan. HP ini tidak bisa mengirim transaksi lagi.'));
    }

    public function resolve(PosSyncReject $reject)
    {
        $reject->resolved_at = $reject->resolved_at ? null : now();
        $reject->save();

        return redirect()->back()->with('kasir_hp_ok', 'Transaksi ditolak ' . ($reject->receipt_no ?: '#' . $reject->id) . ($reject->resolved_at ? ' ditandai selesai.' : ' dibuka lagi.'));
    }
}
