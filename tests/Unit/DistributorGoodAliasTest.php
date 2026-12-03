<?php

namespace Tests\Unit;

use App\Models\DistributorGoodAlias;
use PHPUnit\Framework\TestCase;

class DistributorGoodAliasTest extends TestCase
{
    public function test_nama_nota_dirapikan_huruf_besar_tanpa_spasi_ganda(): void
    {
        $this->assertSame('NANO NANO MILKY COKLAT SACHET', DistributorGoodAlias::rapikanNama("  nano  Nano milky\tcoklat SACHET "));
        $this->assertSame('', DistributorGoodAlias::rapikanNama(null));
    }

    public function test_kode_distributor_hanya_huruf_dan_angka(): void
    {
        $this->assertSame('NN01', DistributorGoodAlias::rapikanKode('nn-01'));
        $this->assertSame('NN01', DistributorGoodAlias::rapikanKode(' NN 01 '));
        $this->assertNull(DistributorGoodAlias::rapikanKode(' - '));
        $this->assertNull(DistributorGoodAlias::rapikanKode(null));
    }
}
