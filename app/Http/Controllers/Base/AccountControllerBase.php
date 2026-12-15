<?php

namespace App\Http\Controllers\Base;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\Account;
use App\Services\TokoAktif;

/**
 * Akun adalah data master bersama semua toko, tetapi SALDO AWAL milik
 * masing-masing toko: toko utama di kolom accounts.balance, toko lain di
 * tabel account_balances (lihat Account::saldoAwal). Form akun membaca dan
 * menulis saldo awal toko aktif.
 */
trait AccountControllerBase 
{
    public function indexAccountBase($pagination)
    {
        if($pagination == 'all')
           $accounts = Account::orderBy('code', 'asc')->get();
        else
           $accounts = Account::orderBy('code', 'asc')->paginate($pagination);

        foreach ($accounts as $account) {
            $this->tampilkanSaldoAwalToko($account);
        }

        return $accounts;
    }

    public function storeAccountBase(Request $request)
    {
        $data = $request->input();
        $tokoLain = tokoAktif() !== TokoAktif::BAWAAN;
        if ($tokoLain) {
            $data['balance'] = '0'; // saldo awal toko utama tidak ikut terisi
        }

        $account = Account::create($data);

        if ($tokoLain) {
            $this->simpanSaldoAwalToko($account, $request->input('balance'));
        }

        return $account;
    }

    public function updateAccountBase($account_id, Request $request)
    {
        $data = $request->input();

        $account = Account::find($account_id);

        if (tokoAktif() !== TokoAktif::BAWAAN) {
            unset($data['balance']); // jangan menimpa saldo awal toko utama
            $this->simpanSaldoAwalToko($account, $request->input('balance'));
        }

        $account->update($data);

        return $account;
    }

    public function deleteAccountBase($account_id)
    {
        $account = Account::find($account_id);
        $account->delete();
    }

    /** Ganti nilai balance (hanya di memori) dengan saldo awal toko aktif. */
    public function tampilkanSaldoAwalToko(?Account $account): ?Account
    {
        if ($account && tokoAktif() !== TokoAktif::BAWAAN) {
            $account->balance = Account::saldoAwal($account);
            $account->syncOriginalAttribute('balance');
        }

        return $account;
    }

    private function simpanSaldoAwalToko(Account $account, $nilai): void
    {
        $nilai = (float) preg_replace('/[^0-9.\-]/', '', (string) $nilai);

        DB::table('account_balances')->updateOrInsert(
            ['store_id' => tokoAktif(), 'account_id' => $account->id],
            ['balance' => $nilai, 'updated_at' => now(), 'created_at' => now()]
        );

        Account::lupakanSaldoAwal();
    }
}
