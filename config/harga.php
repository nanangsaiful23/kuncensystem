<?php

return [
    /*
     * Batas perubahan harga beli dasar (per kg/pcs/meter) dalam persen.
     * Loading yang mengubah harga beli dasar sebuah barang lebih dari batas
     * ini harus dikonfirmasi dulu (salah satuan / salah ketik). 0 = tanpa
     * peringatan. Ubah lewat .env: HARGA_BELI_BATAS_PERSEN=50
     */
    'batas_perubahan_beli_persen' => (float) env('HARGA_BELI_BATAS_PERSEN', 50),

    /*
     * Laporan "Harga Beli Antarsatuan Tidak Cocok": satuan dianggap tidak
     * cocok kalau harga belinya berbeda lebih dari persen ini (dan lebih dari
     * Rp1) dari harga beli dasar x isi satuan.
     */
    'toleransi_tidak_cocok_persen' => (float) env('HARGA_BELI_TOLERANSI_PERSEN', 1),

    /*
     * Ubah Harga Massal: nilai awal batas margin usulan harga jual (dari harga
     * beli baru) dan pembulatan ke bawahnya, per kelompok satuan. Bisa diubah
     * di halaman itu (disimpan di app_settings). jenis: rupiah = maksimal
     * harga beli + nilai; persen = maksimal harga beli + nilai%. nilai 0 =
     * tanpa batas. Kelompok kiloan (satuan berbasis kg): besar = isi > 1 kg
     * (bal), kilo = 1 kg, gram = di bawah 1 kg (100 gram); lain = pcs, meter, dll.
     */
    'usulan_jual' => [
        'besar' => ['jenis' => 'rupiah', 'nilai' => 15000, 'bulat' => 1000],
        'kilo'  => ['jenis' => 'persen', 'nilai' => 20, 'bulat' => 1000],
        'gram'  => ['jenis' => 'persen', 'nilai' => 30, 'bulat' => 100],
        'lain'  => ['jenis' => 'persen', 'nilai' => 0, 'bulat' => 100],
    ],
];
