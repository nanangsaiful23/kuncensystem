{{--
  Info: nota yang dijual dan dibatalkan (double/hapus) di hari yang sama (App\Services\TutupKasir::cekJumlahLaci()['batal']).
  Penjualan & jurnal batalnya saling menghapus, jadi tidak mengubah laci mana pun.
  Data: $cl (hasil cekJumlahLaci), $tkAdmin (bool, tautan hanya untuk admin).
--}}
@if($cl && ! empty($cl['batal']))
  <div class="tk-nota-batal">
    <div class="tk-laci-head"><b>Nota dibatalkan hari ini</b></div>
    <div class="tk-muted">Sudah diperhitungkan: penjualan dan pembatalannya saling menghapus, tidak mengubah perkiraan laci.</div>
    <ul>
      @foreach($cl['batal'] as $b)
        <li>
          @if($tkAdmin)
            <a href="{{ url($b['url']) }}">Nota #{{ $b['transaksi'] }}</a>
          @else
            Nota #{{ $b['transaksi'] }}
          @endif
          · {{ $b['nama'] ?? 'tanpa kasir' }}
          · cash {{ showRupiah(abs($b['nominal'])) }}
          · {{ $b['status'] }}
          @if($tkAdmin)
            · <a href="{{ url($b['jurnal_url']) }}">jurnal #{{ $b['jurnal'] }}</a>
          @else
            · jurnal #{{ $b['jurnal'] }}
          @endif
        </li>
      @endforeach
    </ul>
  </div>
@endif
