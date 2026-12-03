<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Distributor;
use App\Models\DistributorGoodAlias;
use App\Models\Good;
use App\Models\GoodUnit;
use App\Services\PencocokanLoading;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Loading dari foto nota distributor:
 *   GET /admin/api/loading-match       cocokkan nama-nama di nota ke barang (hanya baca)
 *   GET /admin/loading-alias           lihat alias nama nota per distributor
 *   PUT /admin/loading-alias/{id}      ubah alias (barang, satuan, isi, kode, aktif)
 * Form loading-nya sendiri diisi lewat window.ntnLoading.fill() di
 * layout/good-loading/formnew; alias dibuat saat loading disimpan.
 */
class LoadingAliasController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    /**
     * GET /admin/api/loading-match?distributor_id=78&names[]=...&names[]=...&codes[]=...
     * Satu panggilan untuk satu nota. Lihat App\Services\PencocokanLoading.
     */
    public function match(Request $request, PencocokanLoading $pencocokan)
    {
        $data = $request->validate([
            'distributor_id' => 'required|integer',
            'names'          => 'required|array|max:' . PencocokanLoading::MAKS_NAMA,
            'names.*'        => 'nullable|string|max:255',
            'codes'          => 'nullable|array',
            'codes.*'        => 'nullable|string|max:64',
        ]);

        $distributor = Distributor::find($data['distributor_id']);
        if (! $distributor) {
            return response()->json(['message' => 'Distributor tidak ditemukan.'], 404);
        }

        $hasil = $pencocokan->cocokkan(
            (int) $distributor->id,
            array_map(fn ($n) => (string) $n, $data['names']),
            $data['codes'] ?? [],
            canMenu('info.harga_beli')
        );

        $hitung = array_count_values(array_column($hasil, 'status'));

        return response()->json([
            'distributor_id' => (int) $distributor->id,
            'distributor'    => $distributor->name,
            'summary'        => [
                'alias'           => $hitung['alias'] ?? 0,
                'kandidat'        => $hitung['kandidat'] ?? 0,
                'tidak_ditemukan' => $hitung['tidak_ditemukan'] ?? 0,
            ],
            'results'        => $hasil,
        ]);
    }

    /** GET /admin/loading-alias?distributor_id=&q=&status=aktif|nonaktif|semua */
    public function index(Request $request)
    {
        [$default['type'], $default['color'], $default['data']] = alert();

        $default['page_name'] = 'Alias Barang Distributor';
        $default['page'] = 'loading-alias';
        $default['section'] = 'index';

        $siap = DistributorGoodAlias::pastikanTabel();
        if ($siap) {
            DistributorGoodAlias::sinkronStatusBarang();
        }

        $distributorId = (int) $request->get('distributor_id', 0);
        $q      = trim((string) $request->get('q', ''));
        $status = in_array($request->get('status'), ['aktif', 'nonaktif', 'semua'], true) ? $request->get('status') : 'aktif';

        $aliases = null;
        $jumlahPerDistributor = collect();
        if ($siap) {
            $query = DistributorGoodAlias::with(['good.type', 'unit', 'distributor', 'good.good_units.unit'])
                ->when($distributorId, fn ($w) => $w->where('distributor_id', $distributorId))
                ->when($status === 'aktif', fn ($w) => $w->where('is_active', 1))
                ->when($status === 'nonaktif', fn ($w) => $w->where('is_active', 0))
                ->when($q !== '', function ($w) use ($q) {
                    $w->where(function ($x) use ($q) {
                        $x->where('alias_name', 'like', '%' . $q . '%')
                          ->orWhere('alias_code', 'like', '%' . $q . '%')
                          ->orWhereIn('good_id', Good::where('name', 'like', '%' . $q . '%')->select('id'));
                    });
                })
                ->orderBy('distributor_id')
                ->orderBy('alias_name');
            $aliases = $query->paginate(50)->appends($request->query());

            $jumlahPerDistributor = DistributorGoodAlias::selectRaw('distributor_id, COUNT(*) AS jumlah')
                ->groupBy('distributor_id')->pluck('jumlah', 'distributor_id');
        }

        $distributors = Distributor::whereIn('id', $jumlahPerDistributor->keys())->orderBy('name')->get(['id', 'name']);

        return view('admin.layout.page', compact('default', 'siap', 'aliases', 'distributors', 'jumlahPerDistributor', 'distributorId', 'q', 'status'));
    }

    /** PUT /admin/loading-alias/{id} */
    public function update($id, Request $request)
    {
        $alias = DistributorGoodAlias::findOrFail($id);

        $data = $request->validate([
            'good_id'    => 'required|integer',
            'unit_id'    => 'nullable|integer',
            'unit_qty'   => 'required',
            'nota_qty'   => 'nullable',
            'alias_code' => 'nullable|string|max:64',
            'is_active'  => 'nullable|boolean',
        ]);

        $good = Good::find($data['good_id']);
        if (! $good) {
            throw ValidationException::withMessages(['good_id' => 'Barang tidak ditemukan.']);
        }
        $unitId = $data['unit_id'] ?? null;
        if ($unitId && ! GoodUnit::where('good_id', $good->id)->where('unit_id', $unitId)->exists()) {
            throw ValidationException::withMessages(['unit_id' => 'Satuan itu tidak ada di barang ' . $good->getFullName() . '.']);
        }
        $isi = (float) parseNumber($data['unit_qty']);
        if ($isi <= 0) {
            throw ValidationException::withMessages(['unit_qty' => 'Isi per satuan nota harus lebih dari 0.']);
        }
        $per = ($data['nota_qty'] ?? '') === '' || $data['nota_qty'] === null ? 1.0 : (float) parseNumber($data['nota_qty']);
        if ($per <= 0) {
            throw ValidationException::withMessages(['nota_qty' => 'Jumlah satuan nota harus lebih dari 0.']);
        }

        $aktif = $request->boolean('is_active');
        $alias->good_id    = $good->id;
        $alias->unit_id    = $unitId ?: null;
        $alias->unit_qty   = $isi;
        if (DistributorGoodAlias::punyaNotaQty()) {
            $alias->nota_qty = $per;
        }
        $alias->alias_code = DistributorGoodAlias::rapikanKode($data['alias_code'] ?? null);
        if ($aktif) {
            $alias->inactive_reason = null;
        } elseif ($alias->is_active || $alias->isDirty('good_id')) {
            $alias->inactive_reason = DistributorGoodAlias::NONAKTIF_MANUAL;   // dimatikan dari halaman ini
        }
        $alias->is_active = $aktif;
        $alias->confirmed_by = \Auth::user()->id;
        $alias->save();

        session(['alert' => 'edit', 'data' => 'Alias "' . $alias->alias_name . '"']);

        return redirect()->back();
    }
}
