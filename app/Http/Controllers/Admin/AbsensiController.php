<?php

namespace App\Http\Controllers\Admin;

use App\Cashier;
use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\AttendancePlace;
use App\Models\PosDevice;
use App\Services\RekapAbsen;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Absensi Pegawai (khusus superadmin/owner): siapa sedang kerja/istirahat, lama kerja
 * dan lama istirahat per hari, koreksi absen, dan lokasi toko.
 */
class AbsensiController extends Controller
{
    private const MAKS_HARI = 62;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(isSuperadmin(), 403, 'Absensi pegawai hanya untuk superadmin.');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        // Dibuat di GET: CREATE/ALTER TABLE di MySQL menutup transaksi AtomicRequest untuk POST.
        if (! Cashier::pastikanKolom() || ! AttendanceLog::pastikanTabel()) {
            return view('admin.absensi', ['tabelAda' => false]);
        }

        $dari   = $this->tanggal($request->get('dari')) ?? today();
        $sampai = $this->tanggal($request->get('sampai')) ?? $dari->copy();
        if ($sampai->lt($dari)) {
            [$dari, $sampai] = [$sampai, $dari];
        }
        if ($dari->diffInDays($sampai) >= self::MAKS_HARI) {
            $sampai = $dari->copy()->addDays(self::MAKS_HARI - 1);
        }
        $satuHari = $dari->isSameDay($sampai);

        $places = AttendancePlace::orderBy('name')->get();
        $rekap  = new RekapAbsen($places);

        $logs = AttendanceLog::with('device')
            ->where('at', '>=', $dari->copy()->startOfDay())
            ->where('at', '<', $sampai->copy()->addDay()->startOfDay())
            ->get();

        // Pegawai yang tampil: yang punya HP absen (aktif) + siapa pun yang punya catatan di rentang ini.
        $pemilikHp = PosDevice::kolomMenuAda()
            ? PosDevice::whereNotNull('cashier_id')->get()->filter(fn ($d) => $d->punyaMenu('absen'))->pluck('cashier_id')
            : collect();
        $pegawai = Cashier::whereNull('deleted_at')
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('is_active', 1)->whereIn('id', $pemilikHp->all() ?: [0]))
                ->orWhereIn('id', $logs->pluck('cashier_id')->unique()->all() ?: [0]))
            ->orderBy('name')
            ->get();

        $perPegawaiHari = $logs->groupBy(fn ($l) => $l->cashier_id . '|' . $l->at->format('Y-m-d'));
        $baris = [];
        $total = [];
        for ($d = $sampai->copy(); $d->gte($dari); $d->subDay()) {
            foreach ($pegawai as $p) {
                $isi = $perPegawaiHari[$p->id . '|' . $d->format('Y-m-d')] ?? collect();
                if ($isi->isEmpty() && ! $satuHari) {
                    continue; // rentang beberapa hari: hanya hari yang ada absennya
                }
                $r = $rekap->hari($isi, $d->copy());
                $baris[] = ['pegawai' => $p, 'tanggal' => $d->copy(), 'r' => $r];

                $t = $total[$p->id] ?? ['pegawai' => $p, 'hari' => 0, 'kerja' => 0, 'kerja_kosong' => 0, 'istirahat' => 0, 'jumlah_istirahat' => 0];
                if ($isi->isNotEmpty()) {
                    $t['hari']++;
                    $t['istirahat'] += $r['istirahat'];
                    $t['jumlah_istirahat'] += $r['jumlah_istirahat'];
                    if ($r['kerja'] === null) {
                        $t['kerja_kosong']++;
                    } else {
                        $t['kerja'] += $r['kerja'];
                    }
                }
                $total[$p->id] = $t;
            }
        }

        return view('admin.absensi', [
            'tabelAda' => true,
            'dari'     => $dari,
            'sampai'   => $sampai,
            'satuHari' => $satuHari,
            'baris'    => $baris,
            'total'    => collect($total)->filter(fn ($t) => $t['hari'] > 0)->sortBy(fn ($t) => $t['pegawai']->name)->values(),
            'places'   => $places,
            'semuaPegawai' => Cashier::whereNull('deleted_at')->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'adaHpAbsen'   => $pemilikHp->isNotEmpty(),
        ]);
    }

    /** Koreksi: tambah catatan absen (mis. pegawai lupa tekan "Kembali kerja" / "Pulang"). */
    public function storeLog(Request $request)
    {
        $data = $request->validate([
            'cashier_id' => ['required', 'integer', Rule::exists('cashiers', 'id')->whereNull('deleted_at')],
            'type'       => ['required', Rule::in(array_keys(AttendanceLog::TYPES))],
            'tanggal'    => 'required|date_format:Y-m-d',
            'jam'        => 'required|date_format:H:i',
            'note'       => 'nullable|string|max:255',
        ]);

        $at = Carbon::createFromFormat('Y-m-d H:i', $data['tanggal'] . ' ' . $data['jam']);
        abort_if($at->gt(now()->addMinutes(5)), 422, 'Waktu koreksi tidak boleh di masa depan.');

        $log = AttendanceLog::create([
            'cashier_id' => $data['cashier_id'],
            'type'       => $data['type'],
            'at'         => $at,
            'source'     => 'admin',
            'created_by' => \Auth::user()->id,
            'note'       => $data['note'] ?? null,
        ]);

        return redirect()->back()->with('absensi_ok', 'Koreksi ditambahkan: ' . $log->label() . ' ' . $at->format('d-m-Y H:i') . ' untuk ' . optional($log->cashier)->name . '.');
    }

    /** Hapus catatan yang salah (soft delete: tetap tersimpan, tidak ikut dihitung). */
    public function destroyLog(AttendanceLog $log)
    {
        $log->delete();

        return redirect()->back()->with('absensi_ok', 'Catatan ' . $log->label() . ' ' . $log->at->format('d-m-Y H:i') . ' dihapus dari rekap.');
    }

    public function storePlace(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'koordinat' => ['required', 'string', 'regex:/^\s*-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/'],
            'radius'    => 'required|integer|min:20|max:2000',
        ], [
            'koordinat.regex' => 'Koordinat harus seperti -7.7956, 110.3695 (salin dari Google Maps).',
        ]);
        [$lat, $lng] = array_map('floatval', array_map('trim', explode(',', $data['koordinat'])));
        abort_unless(abs($lat) <= 90 && abs($lng) <= 180, 422, 'Koordinat tidak valid.');

        AttendancePlace::create(['name' => $data['name'], 'lat' => $lat, 'lng' => $lng, 'radius' => $data['radius']]);

        return redirect()->back()->with('absensi_ok', 'Lokasi ' . $data['name'] . ' disimpan.');
    }

    public function destroyPlace(AttendancePlace $place)
    {
        $place->delete();

        return redirect()->back()->with('absensi_ok', 'Lokasi ' . $place->name . ' dihapus.');
    }

    private function tanggal($v): ?Carbon
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
