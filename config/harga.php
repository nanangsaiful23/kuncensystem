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
];
