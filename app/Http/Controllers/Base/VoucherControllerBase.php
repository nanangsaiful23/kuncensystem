<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

use App\Models\Voucher;
use App\Services\VoucherService;

trait VoucherControllerBase
{
    public function indexVoucherBase($pagination)
    {
        $query = Voucher::orderBy('is_valid', 'desc')->orderBy('end_period', 'desc')->orderBy('code', 'asc');

        $vouchers = $pagination == 'all' ? $query->get() : $query->paginate($pagination);

        $used = (new VoucherService)->usedCounts(collect($vouchers instanceof \Illuminate\Contracts\Pagination\Paginator ? $vouchers->items() : $vouchers)->pluck('code')->all());

        return [$vouchers, $used];
    }

    /**
     * Dipanggil halaman kasir: ?base= belanja setelah potongan, &member_id=.
     * Jawaban: ok, message, nominal (potongan untuk belanja itu) dan aturan
     * voucher supaya halaman kasir bisa menghitung ulang saat keranjang berubah.
     */
    public function searchByCodeVoucherBase($code, Request $request)
    {
        $base   = (float) checkNull(unformatNumber($request->query('base', 0)));
        $result = (new VoucherService)->check($code, $base, $request->query('member_id'));
        $v      = $result['voucher'];

        return [
            'ok'      => $result['ok'],
            'message' => $result['message'],
            'nominal' => $result['nominal'],
            'voucher' => $result['ok'] ? [
                'code'           => $v->code,
                'name'           => $v->name,
                'type'           => $v->type,
                'nominal'        => (float) $v->nominal,
                'min_purchase'   => (float) $v->min_purchase,
                'max_discount'   => (float) $v->max_discount,
                'max_per_member' => (int) $v->max_per_member,
                'label'          => $v->label(),
                'rules'          => $v->rulesText(),
            ] : null,
        ];
    }

    /** Detail + pemakaian: jumlah, total potongan, transaksi terakhir. */
    public function detailVoucherBase($voucher_id)
    {
        $voucher = Voucher::findOrFail($voucher_id);
        $usage   = (new VoucherService)->usedQuery()->where('voucher', $voucher->code);

        $summary = (clone $usage)->selectRaw('COUNT(*) total, COALESCE(SUM(voucher_nominal), 0) potongan')->first();
        $recent  = (clone $usage)->with('member')->orderBy('created_at', 'desc')->limit(50)->get();

        return [$voucher, (int) $summary->total, (float) $summary->potongan, $recent];
    }

    public function storeVoucherBase(Request $request)
    {
        return Voucher::create($this->validVoucherData($request));
    }

    public function updateVoucherBase($voucher_id, Request $request)
    {
        $voucher = Voucher::findOrFail($voucher_id);
        $data    = $this->validVoucherData($request, $voucher);

        // pemakaian dihitung dari kode yang tersimpan di transaksi
        if ($data['code'] !== VoucherService::normalize($voucher->code) && (new VoucherService)->usedCount($voucher) > 0) {
            throw ValidationException::withMessages(['code' => 'Kode voucher yang sudah pernah dipakai tidak bisa diganti. Buat voucher baru saja.']);
        }

        $voucher->update($data);

        return $voucher;
    }

    public function deleteVoucherBase($voucher_id)
    {
        $voucher = Voucher::find($voucher_id);
        $voucher->delete();
    }

    private function validVoucherData(Request $request, ?Voucher $voucher = null): array
    {
        $number = fn ($key) => $request->filled($key) ? checkNull(unformatNumber($request->input($key))) : null;

        $data = [
            'code'           => VoucherService::normalize($request->input('code')),
            'name'           => trim((string) $request->input('name')),
            'type'           => $request->input('type'),
            'nominal'        => $number('nominal'),
            'max_discount'   => $number('max_discount'),
            'min_purchase'   => $number('min_purchase'),
            'start_period'   => $request->input('start_period'),
            'end_period'     => $request->input('end_period'),
            'quota'          => $number('quota'),
            'max_per_member' => $number('max_per_member'),
            'is_valid'       => $request->input('is_valid', 1) ? 1 : 0,
        ];
        if (Voucher::punyaKolomToko() && $request->has('store_id')) {
            $data['store_id'] = $request->filled('store_id') ? (int) $request->input('store_id') : null; // kosong = semua toko
        }

        Validator::make($data, [
            'code'           => ['required', 'max:40', 'regex:/^[A-Z0-9_-]+$/',
                                 Rule::unique('vouchers', 'code')->whereNull('deleted_at')->ignore($voucher?->id)],
            'name'           => ['required', 'max:255'],
            'type'           => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'nominal'        => ['required', 'numeric', 'gt:0', $data['type'] === 'discount' ? 'max:100' : 'max:999999999'],
            'max_discount'   => ['nullable', 'numeric', 'gt:0'],
            'min_purchase'   => ['nullable', 'numeric', 'min:0'],
            'start_period'   => ['required', 'date_format:Y-m-d'],
            'end_period'     => ['required', 'date_format:Y-m-d', 'after_or_equal:start_period'],
            'quota'          => ['nullable', 'integer', 'min:1'],
            'max_per_member' => ['nullable', 'integer', 'min:1'],
            'store_id'       => ['nullable', \App\Models\Store::aturanAktif()],
        ], [
            'required'         => ':attribute wajib diisi.',
            'code.regex'       => 'Kode voucher hanya boleh huruf, angka, - dan _ (tanpa spasi).',
            'code.unique'      => 'Kode voucher sudah dipakai voucher lain.',
            'nominal.max'      => $data['type'] === 'discount' ? 'Diskon persen paling besar 100.' : 'Nominal terlalu besar.',
            'gt'               => ':attribute harus lebih dari 0.',
            'min'              => ':attribute minimal :min.',
            'numeric'          => ':attribute harus berupa angka.',
            'integer'          => ':attribute harus angka bulat.',
            'max'              => ':attribute terlalu panjang.',
            'date_format'      => ':attribute harus berupa tanggal (tahun-bulan-tanggal).',
            'after_or_equal'   => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
            'in'               => ':attribute tidak dikenal.',
        ], [
            'code' => 'Kode', 'name' => 'Nama', 'type' => 'Jenis voucher', 'nominal' => 'Nominal',
            'max_discount' => 'Maksimal potongan', 'min_purchase' => 'Minimal belanja', 'start_period' => 'Tanggal mulai',
            'end_period' => 'Tanggal berakhir', 'quota' => 'Kuota', 'max_per_member' => 'Batas per member',
            'store_id' => 'Toko',
        ])->validate();

        // batas rupiah hanya berarti untuk diskon persen
        if ($data['type'] !== 'discount') {
            $data['max_discount'] = null;
        }
        if ($data['min_purchase'] !== null && $data['min_purchase'] <= 0) {
            $data['min_purchase'] = null;
        }

        return $data;
    }
}
