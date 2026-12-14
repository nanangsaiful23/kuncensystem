<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lokasi toko untuk menandai absen "di toko" / "di luar toko". */
class AttendancePlace extends Model
{
    protected $fillable = ['name', 'lat', 'lng', 'radius'];

    protected $casts = [
        'lat'    => 'float',
        'lng'    => 'float',
        'radius' => 'integer',
    ];

    /** Jarak dua titik dalam meter (haversine). */
    public static function jarak(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r    = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
