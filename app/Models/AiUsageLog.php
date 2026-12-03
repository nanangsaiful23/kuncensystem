<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Satu baris per panggilan ke AI (tabel ai_usage_logs). Dicatat oleh
 * App\Services\Ai\PenyediaAi; ditampilkan di Pengaturan AI.
 */
class AiUsageLog extends Model
{
    protected $table = 'ai_usage_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'feature', 'provider', 'model', 'admin_id', 'status', 'duration_ms', 'images',
        'input_tokens', 'output_tokens', 'total_tokens', 'error',
    ];

    public function admin()
    {
        return $this->belongsTo(\App\Admin::class, 'admin_id');
    }
}
