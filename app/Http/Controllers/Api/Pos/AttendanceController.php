<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\PosDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * API absen untuk HP pribadi pegawai (menu Absen). Pegawai = pemilik HP yang diatur
 * admin di halaman Kasir HP; HP tidak bisa mengirim absen atas nama orang lain.
 */
class AttendanceController extends Controller
{
    /** Kirim catatan absen (boleh beberapa sekaligus, mis. tertahan saat offline). */
    public function store(Request $request)
    {
        $device = $request->attributes->get('pos_device');
        if ($error = $this->cekPemilik($device)) {
            return $error;
        }

        $request->validate([
            'sent_at'                => 'required|date',
            'logs'                   => 'required|array|min:1|max:50',
            'logs.*.client_uuid'     => 'required|uuid',
            'logs.*.type'            => ['required', Rule::in(array_keys(AttendanceLog::TYPES))],
            'logs.*.tapped_at'       => 'required|date',
            'logs.*.lat'             => 'nullable|numeric|between:-90,90',
            'logs.*.lng'             => 'nullable|numeric|between:-180,180',
            'logs.*.accuracy'        => 'nullable|numeric|min:0',
        ]);

        if (! AttendanceLog::tabelAda()) {
            return response()->json(['message' => 'Fitur absen belum disiapkan di server. Minta admin membuka halaman Absensi Pegawai sekali.'], 503);
        }

        $now    = now();
        $sentAt = Carbon::parse($request->sent_at);
        $result = [];

        foreach ($request->logs as $log) {
            $uuid = strtolower($log['client_uuid']);
            $ada  = AttendanceLog::withTrashed()->where('client_uuid', $uuid)->first();
            if ($ada) {
                $result[] = ['client_uuid' => $uuid, 'status' => 'duplicate', 'at' => $ada->at->toIso8601String()];
                continue;
            }

            // Lama tertahan di HP menurut jam HP sendiri; waktu sebenarnya = jam server dikurangi itu.
            $tapped = Carbon::parse($log['tapped_at']);
            $delay  = max(0, $tapped->diffInSeconds($sentAt, false));
            if ($delay > AttendanceLog::MAX_DELAY_DAYS * 86400) {
                $result[] = ['client_uuid' => $uuid, 'status' => 'rejected', 'message' => 'Catatan absen lebih dari ' . AttendanceLog::MAX_DELAY_DAYS . ' hari, ditolak.'];
                continue;
            }

            $hasLoc = isset($log['lat'], $log['lng']) && is_numeric($log['lat']) && is_numeric($log['lng']);
            $saved  = AttendanceLog::create([
                'client_uuid'   => $uuid,
                'cashier_id'    => $device->cashier_id,
                'pos_device_id' => $device->id,
                'type'          => $log['type'],
                'at'            => $now->copy()->subSeconds((int) round($delay)),
                'tapped_at'     => $tapped->copy()->setTimezone(config('app.timezone')),
                'received_at'   => $now,
                'delay_seconds' => (int) round($delay),
                'offline'       => $delay > AttendanceLog::OFFLINE_SECONDS,
                'lat'           => $hasLoc ? round((float) $log['lat'], 7) : null,
                'lng'           => $hasLoc ? round((float) $log['lng'], 7) : null,
                'accuracy'      => $hasLoc && isset($log['accuracy']) ? (int) round((float) $log['accuracy']) : null,
                'source'        => 'hp',
            ]);
            $result[] = ['client_uuid' => $uuid, 'status' => 'saved', 'at' => $saved->at->toIso8601String()];
        }

        return response()->json([
            'server_time' => $now->toIso8601String(),
            'results'     => $result,
            'today'       => $this->hariIni($device),
        ]);
    }

    /** Catatan absen pemilik HP hari ini (untuk memulihkan status setelah aplikasi dipasang ulang). */
    public function today(Request $request)
    {
        $device = $request->attributes->get('pos_device');
        if ($error = $this->cekPemilik($device)) {
            return $error;
        }

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'today'       => AttendanceLog::tabelAda() ? $this->hariIni($device) : [],
        ]);
    }

    private function cekPemilik(PosDevice $device): ?JsonResponse
    {
        $owner = $device->cashier_id ? $device->owner : null;
        if ($owner === null) {
            return response()->json(['message' => 'HP ini belum ditautkan ke pegawai. Minta admin memilih pemilik HP di halaman Kasir HP.', 'code' => 'no_owner'], 422);
        }
        if (! $owner->is_active) {
            return response()->json(['message' => 'Pegawai ' . $owner->name . ' dinonaktifkan admin.', 'code' => 'owner_inactive'], 403);
        }

        return null;
    }

    private function hariIni(PosDevice $device): array
    {
        return AttendanceLog::where('cashier_id', $device->cashier_id)
            ->where('at', '>=', today())
            ->orderBy('at')->orderBy('id')
            ->get()
            ->map->toApi()
            ->all();
    }
}
