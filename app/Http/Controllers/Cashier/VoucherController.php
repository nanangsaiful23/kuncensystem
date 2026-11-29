<?php

namespace App\Http\Controllers\Cashier;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

use App\Http\Controllers\Base\VoucherControllerBase;

/** Kasir hanya mengecek voucher; voucher dibuat & diubah dari akun admin. */
class VoucherController extends Controller
{
    use VoucherControllerBase;

    public function __construct()
    {
        $this->middleware('cashier');
    }

    public function searchByCode($code, Request $request)
    {
        return response()->json($this->searchByCodeVoucherBase($code, $request), 200);
    }
}
