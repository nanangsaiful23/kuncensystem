<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu baris mutasi rekening bank hasil impor (Laporan Keuangan > Mutasi Bank). */
class BankMutation extends Model
{
    use \App\Models\Concerns\MilikToko;

    public const BARU = 'baru';
    public const SELISIH = 'selisih';
    public const COCOK = 'cocok';
    public const JURNAL = 'jurnal';
    public const ABAIKAN = 'abaikan';

    protected $guarded = ['id'];

    protected $casts = [
        'amount'  => 'float',
        'balance' => 'float',
    ];

    public function journal()
    {
        return $this->belongsTo(Journal::class);
    }

    /** Nominal mutasi − nominal jurnal pasangan (rupiah); positif = di bank lebih besar. */
    public function selisih(): float
    {
        return $this->journal ? round($this->amount - (float) $this->journal->debit, 2) : 0.0;
    }

    /** Id jurnal pasangan selisih yang pernah ditolak. */
    public function ditolak(): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $this->rejected_journal_ids))));
    }
}
