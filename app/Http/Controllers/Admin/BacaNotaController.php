<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiGagal;
use App\Services\BacaNota;
use Illuminate\Http\Request;

/**
 * POST /admin/api/loading-read-nota: foto nota (1–4 lembar) → isi nota
 * terbaca AI + tebakan distributor + cek hitungan. Hanya membaca; tombolnya
 * "Isi dari Foto Nota" di Tambah Loading. Fotonya tidak disimpan.
 */
class BacaNotaController extends Controller
{
    public function __construct()
    {
        $this->middleware('admin');
    }

    public function read(Request $request, BacaNota $bacaNota)
    {
        $request->validate([
            'foto'   => 'required|array|min:1|max:' . BacaNota::MAKS_FOTO,
            'foto.*' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:8192',
        ], [
            'foto.required'    => 'Pilih foto nota dulu.',
            'foto.max'         => 'Maksimal ' . BacaNota::MAKS_FOTO . ' foto per nota.',
            'foto.*.mimetypes' => 'Foto harus JPG, PNG, atau WEBP.',
            'foto.*.max'       => 'Satu foto maksimal 8 MB.',
        ]);

        $foto = [];
        foreach ($request->file('foto') as $f) {
            $foto[] = ['mime' => $f->getMimeType(), 'data' => (string) file_get_contents($f->getRealPath())];
        }

        @set_time_limit(BacaNota::batasDetik() + 30);

        try {
            $hasil = $bacaNota->baca($foto);
        } catch (AiGagal $e) {
            // Bukan exception ke router: log pemakaian yang gagal tetap tersimpan (AtomicRequest commit).
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if (! canMenu('info.harga_beli')) {
            // Yang tidak berhak melihat harga beli hanya mendapat nama & jumlah.
            foreach ($hasil['nota']['items'] as &$it) {
                $it['harga_satuan'] = $it['diskon'] = $it['subtotal'] = null;
            }
            unset($it);
            $hasil['nota']['total_nota'] = $hasil['nota']['diskon_nota'] = $hasil['nota']['ppn'] = null;
            $hasil['cek'] = null;
        }

        return response()->json($hasil);
    }
}
