<?php

namespace App\Services\Ai;

/**
 * Penanda (sebagai "previous" dari AiGagal): model sedang ramai/timeout,
 * jadi layak dicoba dengan model cadangan.
 */
class SedangRamai extends \RuntimeException
{
}
