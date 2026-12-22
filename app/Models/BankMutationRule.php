<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aturan kata kunci keterangan mutasi bank -> akun lawan jurnal, per toko. */
class BankMutationRule extends Model
{
    use \App\Models\Concerns\MilikToko;

    protected $guarded = ['id'];
}
