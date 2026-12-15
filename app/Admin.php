<?php

namespace App;

use App\Notifications\AdminResetPassword;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    use \App\Models\Concerns\SerializesDatesLegacy;

    use Notifiable;

    /** Ditambahkan ke password sebelum di-hash dan saat login (lihat Admin\Auth\LoginController). */
    public const PASSWORD_SUFFIX = '<4d[M!n}';

    /** Role akun admin yang bisa dipilih di Pengaturan > Akun Admin. */
    public const ROLES = [
        'superadmin' => 'Superadmin (owner)',
        'supervisor' => 'Supervisor',
        'admin'      => 'Admin',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name', 'email', 'password', 'is_active', 'role', 'color'
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    /** Pesan untuk akun yang dinonaktifkan di Pengaturan > Akun Admin. */
    public const PESAN_NONAKTIF = 'Akun ini dinonaktifkan. Hubungi owner untuk mengaktifkannya lagi.';

    /** Akun nonaktif tidak bisa login; superadmin selalu bisa (agar tidak terkunci semua). */
    public function bolehLogin(): bool
    {
        return (bool) $this->is_active || $this->role === 'superadmin';
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new AdminResetPassword($token));
    }
}
