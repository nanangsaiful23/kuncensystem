<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Toko. Toko 1 = NTN (toko besar, sumber master barang), toko 2 = Jadigrosir.
 * Desain: docs/desain-tabel-multi-toko.md
 */
class Store extends Model
{
    /** Logo bawaan bila toko belum punya logo sendiri. */
    public const LOGO_BAWAAN = 'assets/icon/education.png';

    /** Folder logo toko di public/ (tidak ikut git). */
    public const FOLDER_LOGO = 'assets/toko';

    protected $fillable = ['code', 'name', 'color', 'logo', 'address', 'phone', 'receipt_footer', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'absen_perjalanan' => 'boolean'];

    /** Pilihan warna di Pengaturan > Warna Toko; urutannya juga warna bawaan toko per id. */
    public const WARNA_PILIHAN = [
        '#1E6FD9' => 'Biru',
        '#15803D' => 'Hijau',
        '#EA580C' => 'Oranye',
        '#7C3AED' => 'Ungu',
        '#DC2626' => 'Merah',
        '#0F766E' => 'Toska',
        '#DB2777' => 'Merah muda',
        '#92400E' => 'Coklat',
        '#EAB308' => 'Kuning',
        '#334155' => 'Abu tua',
    ];

    /**
     * Identitas toko untuk cetakan (struk, label harga). Toko 1 (NTN) tetap
     * memakai teks lama (config app.name/offline_address/phone_number, merek
     * "ntnmart") karena stores.name toko 1 hanya "NTN". Toko lain: nama,
     * alamat, telepon, dan kaki struk dari tabel stores; alamat/telepon kosong
     * = null (barisnya disembunyikan, tidak memakai data NTN). Merek label =
     * nama toko huruf kecil tanpa spasi, mis. "jadigrosir".
     *
     * @return object{utama: bool, nama: string, alamat: ?string, telepon: ?string, kaki: ?string, merek: string}
     */
    public function identitas(): object
    {
        if ((int) $this->id === \App\Services\TokoAktif::BAWAAN) {
            return (object) [
                'utama'   => true,
                'nama'    => (string) config('app.name'),
                'alamat'  => config('app.offline_address'),
                'telepon' => config('app.phone_number'),
                'kaki'    => null,
                'merek'   => 'ntnmart',
            ];
        }

        $isi = fn ($v) => trim((string) $v) !== '' ? trim((string) $v) : null;

        return (object) [
            'utama'   => false,
            'nama'    => (string) $this->name,
            'alamat'  => $isi($this->address),
            'telepon' => $isi($this->phone),
            'kaki'    => $isi($this->receipt_footer),
            'merek'   => strtolower(preg_replace('/\s+/', '', (string) $this->name)),
        ];
    }

    /** Identitas cetak toko yang sedang dipakai (toko dokumen bila dibuka lewat toko.dokumen). */
    public static function identitasAktif(): object
    {
        $toko = \App\Services\TokoAktif::toko();
        if (! $toko) {
            $toko       = new self(['name' => \App\Services\TokoAktif::nama()]);
            $toko->id   = \App\Services\TokoAktif::id();
        }

        return $toko->identitas();
    }

    /** Warna toko (#RRGGBB). Kosong atau kolom belum ada: warna bawaan menurut id. */
    public function warna(): string
    {
        $warna = strtoupper((string) $this->getAttribute('color'));
        if (preg_match('/^#[0-9A-F]{6}$/', $warna)) {
            return $warna;
        }

        $bawaan = array_keys(self::WARNA_PILIHAN);

        return $bawaan[max(0, (int) $this->id - 1) % count($bawaan)];
    }

    /** Warna tulisan di atas warna toko: putih atau hitam, mana yang lebih kontras. */
    public function warnaTeks(): string
    {
        return self::teksUntuk($this->warna());
    }

    /** Toko punya logo sendiri yang berkasnya ada. */
    public function punyaLogo(): bool
    {
        $logo = (string) $this->getAttribute('logo');

        return $logo !== '' && str_starts_with($logo, self::FOLDER_LOGO . '/') && is_file(public_path($logo));
    }

    /** Alamat logo toko untuk <img>; logo bawaan bila belum ada. */
    public function logoUrl(): string
    {
        return $this->punyaLogo() ? asset($this->getAttribute('logo')) : asset(self::LOGO_BAWAAN);
    }

    /** Warna toko versi muda (dicampur putih), untuk latar menu aktif di sidebar. */
    public function warnaMuda(float $putih = 0.8): string
    {
        return '#' . implode('', array_map(
            fn ($c) => sprintf('%02X', (int) round(hexdec($c) + (255 - hexdec($c)) * $putih)),
            str_split(ltrim($this->warna(), '#'), 2)
        ));
    }

    public static function teksUntuk(string $hex): string
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c = hexdec($c) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        $l = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;

        // kontras dengan putih (1.05 / (l + 0.05)) dibanding dengan hitam ((l + 0.05) / 0.05)
        return 1.05 / ($l + 0.05) >= ($l + 0.05) / 0.05 ? '#FFFFFF' : '#111111';
    }

    /** Toko yang masih dipakai, urut id (NTN dulu). */
    public static function aktif()
    {
        return static::where('is_active', true)->orderBy('id')->get();
    }

    /** Nama semua toko (termasuk yang nonaktif) per id, untuk kolom "Toko" di daftar. */
    public static function namaPerId(): array
    {
        return static::orderBy('id')->pluck('name', 'id')->all();
    }

    /** Aturan validasi: id toko yang aktif. */
    public static function aturanAktif(): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('stores', 'id')->where('is_active', 1);
    }
}
