<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Base\CashClosingControllerBase;
use App\Http\Controllers\Controller;
use App\Models\CashClosing;
use App\Models\CashDrawerMove;
use App\Services\TutupKasir;
use Illuminate\Http\Request;

/** Simpan & batal Tutup Kasir; formnya ada di Resume Transaksi Total. */
class CashClosingController extends Controller
{
    use CashClosingControllerBase;

    public function store(Request $request)
    {
        return $this->storeBase($request, 'admin');
    }

    public function cancel($id)
    {
        abort_unless(canMenu('aksi.tutup_kasir.batal'), 403, 'Membatalkan tutup kasir ditutup untuk akun Anda.');

        $closing = CashClosing::findOrFail($id);
        $date = $closing->closing_date->format('Y-m-d');
        TutupKasir::cancel($closing);

        return redirect(self::resumeTotalUrl('admin', $date))->with('tutup_kasir_ok',
            'Tutup kasir ' . displayDate($date) . ' dibatalkan dan jurnalnya dihapus. Tanggal itu bisa ditutup ulang.');
    }

    /** Pindah laci ke kasir lain pada tanggal itu (kasir berganti). Khusus superadmin. */
    public function moveDrawer(Request $request)
    {
        abort_unless(isSuperadmin(), 403, 'Pindah laci hanya untuk superadmin.');
        $data = $request->validate([
            'move_date' => 'required|date_format:Y-m-d',
            'from_key'  => 'required|string|max:100',
            'to_key'    => 'required|string|max:100',
        ]);

        TutupKasir::pindahLaci($data['move_date'], $data['from_key'], $data['to_key'], \Auth::user()->id);

        return redirect(self::resumeTotalUrl('admin', $data['move_date']))->with('tutup_kasir_ok',
            'Laci ' . TutupKasir::namaLaci($data['from_key']) . ' dipindah ke ' . TutupKasir::namaLaci($data['to_key'])
            . ': sisa kemarin dan uang masuk/keluarnya ' . displayDate($data['move_date']) . ' dihitung di laci itu.');
    }

    public function cancelMoveDrawer($id)
    {
        abort_unless(isSuperadmin(), 403, 'Pindah laci hanya untuk superadmin.');

        $move = CashDrawerMove::findOrFail($id);
        $date = $move->move_date->format('Y-m-d');
        TutupKasir::batalPindahLaci($move);

        return redirect(self::resumeTotalUrl('admin', $date))->with('tutup_kasir_ok',
            'Pindah laci ' . TutupKasir::namaLaci($move->from_key) . ' ke ' . TutupKasir::namaLaci($move->to_key) . ' dibatalkan.');
    }
}
