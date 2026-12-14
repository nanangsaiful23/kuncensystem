<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Distributor;
use App\Models\GoodUnit;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Services\TokoAktif;
use App\Services\TransferStok;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Barang > Transfer Stok (multi-toko tahap 4). Aturan: App\Services\TransferStok.
 * Kirim dan batal dari toko asal, terima dari toko tujuan (toko aktif di header).
 */
class TransferStokController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(TransferStok::tabelAda(), 503,
                'Tabel transfer stok belum ada. Jalankan migrasi 2026_12_17_000001_transfer_stok_antar_toko.php.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $status = (string) $request->get('status', '');
        $arah   = (string) $request->get('arah', '');
        $toko   = tokoAktif();

        $query = StockTransfer::with(['dari', 'ke'])->untukToko($toko)->orderByDesc('id');
        if (in_array($status, [StockTransfer::DIKIRIM, StockTransfer::DITERIMA, StockTransfer::BATAL], true)) {
            $query->where('status', $status);
        }
        if ($arah === 'masuk') {
            $query->where('to_store_id', $toko);
        } elseif ($arah === 'keluar') {
            $query->where('from_store_id', $toko);
        }

        return view('admin.transfer-stok.index', [
            'transfers'  => $query->paginate(30)->withQueryString(),
            'status'     => $status,
            'arah'       => $arah,
            'toko'       => $toko,
            'menunggu'   => StockTransfer::menungguDiterima($toko),
            'tokoLain'   => Store::aktif()->where('id', '!=', $toko)->values(),
            'stores'     => isSuperadmin() ? Store::orderBy('id')->get() : collect(),
            'distributors' => isSuperadmin() ? Distributor::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create()
    {
        $tokoLain = Store::aktif()->where('id', '!=', tokoAktif())->values();

        return view('admin.transfer-stok.create', ['tokoLain' => $tokoLain]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'to_store_id'    => ['required', 'integer', Store::aturanAktif()],
            'note'           => ['nullable', 'string', 'max:200'],
            'good_unit_ids'  => ['required', 'array'],
            'quantities'     => ['required', 'array'],
        ], [
            'to_store_id.required'   => 'Pilih toko tujuan.',
            'to_store_id.exists'     => 'Toko tujuan tidak ditemukan atau sudah nonaktif.',
            'good_unit_ids.required' => 'Isi minimal satu barang.',
        ]);

        $baris = [];
        foreach ($data['good_unit_ids'] as $i => $id) {
            $baris[] = ['good_unit_id' => $id, 'quantity' => $data['quantities'][$i] ?? 0];
        }

        $transfer = TransferStok::kirim((int) $data['to_store_id'], $baris, $data['note'] ?? null, 'admin', Auth::id());

        return redirect()->route('admin.transfer-stok.show', $transfer->id)
            ->with('transfer_ok', 'Transfer #' . $transfer->id . ' dikirim. Stok ' . TokoAktif::nama() . ' sudah berkurang; stok '
                . $transfer->ke->name . ' bertambah setelah kiriman diterima di sana.');
    }

    public function show($id)
    {
        $transfer = $this->cari($id);
        $transfer->load(['dari', 'ke']);
        $details = $transfer->details()->with(['good_unit.unit', 'good_unit.good'])->get();

        // Stok sekarang di toko asal dan tujuan, dalam satuan baris.
        foreach ($details as $d) {
            $gu = $d->good_unit;
            $d->stok_asal   = $gu ? TransferStok::stokDalamSatuan($gu, (int) $transfer->from_store_id) : 0;
            $d->stok_tujuan = $gu ? TransferStok::stokDalamSatuan($gu, (int) $transfer->to_store_id) : 0;
            $d->harga_tujuan = $gu ? TokoAktif::pakai((int) $transfer->to_store_id, fn () => (float) GoodUnit::find($gu->id)?->buy_price) : 0;
        }

        $toko = tokoAktif();

        return view('admin.transfer-stok.show', [
            'transfer'   => $transfer,
            'details'    => $details,
            'bisaTerima' => $transfer->status === StockTransfer::DIKIRIM && (int) $transfer->to_store_id === $toko,
            'bisaBatal'  => $transfer->status === StockTransfer::DIKIRIM && (int) $transfer->from_store_id === $toko,
            'toko'       => $toko,
        ]);
    }

    public function terima(Request $request, $id)
    {
        $transfer = $this->cari($id);
        $diterima = (array) $request->input('diterima', []);

        TransferStok::terima($transfer, $diterima, $request->input('received_note'), 'admin', Auth::id());

        return redirect()->route('admin.transfer-stok.show', $transfer->id)
            ->with('transfer_ok', 'Transfer #' . $transfer->id . ' diterima. Stok ' . TokoAktif::nama() . ' sudah bertambah.');
    }

    public function batal($id)
    {
        $transfer = $this->cari($id);

        TransferStok::batal($transfer, 'admin', Auth::id());

        return redirect()->route('admin.transfer-stok.show', $transfer->id)
            ->with('transfer_ok', 'Transfer #' . $transfer->id . ' dibatalkan. Stok kembali ke ' . TokoAktif::nama() . '.');
    }

    /** Superadmin: distributor yang mewakili tiap toko di pembukuan toko lain. */
    public function wakil(Request $request)
    {
        abort_unless(isSuperadmin(), 403, 'Hanya superadmin.');

        $data = $request->validate([
            'distributor_id'   => ['array'],
            'distributor_id.*' => ['nullable', 'integer', 'exists:distributors,id'],
        ]);

        foreach ($data['distributor_id'] ?? [] as $storeId => $distributorId) {
            Store::where('id', (int) $storeId)->update(['distributor_id' => $distributorId ?: null]);
        }

        return redirect()->route('admin.transfer-stok.index')->with('transfer_ok', 'Distributor wakil toko disimpan.');
    }

    /**
     * Transfer milik toko aktif (asal atau tujuan). Admin semua toko boleh
     * membuka transfer toko lain (hanya melihat; terima/batal tetap dari tokonya).
     */
    private function cari($id): StockTransfer
    {
        $transfer = StockTransfer::findOrFail((int) $id);
        $toko = tokoAktif();

        abort_unless(in_array($toko, [(int) $transfer->from_store_id, (int) $transfer->to_store_id], true) || TokoAktif::bisaPilih(),
            404, 'Transfer ini milik toko lain.');

        return $transfer;
    }
}
