{{-- Kartu piutang satu member. Butuh $member dan $role. --}}
@php
  $pt = \App\Services\PiutangMember::member($member->id);
  $warnaUmur = fn ($h) => $h > 90 ? '#c0392b' : ($h > 60 ? '#d35400' : ($h > 30 ? '#b7950b' : '#1e8449'));
@endphp
<div class="row" id="kartu-piutang">
  <div class="col-xs-12">
    <div class="box">
      <div class="box-header">
        <h3 class="box-title">Kartu Piutang — {{ $member->name }}</h3>
        <span class="pull-right"><a href="{{ url($role . '/member/umur-piutang') }}"><i class="fa fa-list"></i> Laporan umur piutang semua member</a></span>
      </div>
      <div class="box-body" style="color: black !important">
        @if(!$pt['nota'] && !$pt['riwayat'])
          <p>Member ini belum pernah berhutang.</p>
        @else
          <div class="row">
            <div class="col-sm-3"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
              <small>Sisa piutang</small><br><b style="font-size:18px">{{ showRupiah($pt['sisa']) }}</b>
              @if($pt['lebih_bayar'] > 0)<br><small style="color:#1e8449">lebih bayar {{ showRupiah($pt['lebih_bayar']) }} (dipakai untuk hutang berikutnya)</small>@endif
            </div></div>
            <div class="col-sm-3"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
              <small>Mulai berhutang (nota tertua belum lunas)</small><br>
              @if($pt['mulai_berhutang'])
                <b>{{ displayDate($pt['mulai_berhutang']) }}</b><br>
                <small>umur <b style="color: {{ $warnaUmur($pt['umur']) }}">{{ $pt['umur'] }} hari</b></small>
              @else
                <b>-</b> <small>(tidak ada nota terbuka)</small>
              @endif
            </div></div>
            <div class="col-sm-3"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
              <small>Pembayaran terakhir</small><br>
              @if($pt['terakhir_bayar'])
                <b>{{ displayDate($pt['terakhir_bayar']) }}</b><br><small>{{ $pt['hari_sejak_bayar'] }} hari lalu</small>
              @else
                <b>Belum pernah bayar</b>
              @endif
            </div></div>
            <div class="col-sm-3"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
              <small>Total hutang / total dibayar</small><br>
              <b>{{ showRupiah($pt['total_hutang']) }}</b><br><small>dibayar {{ showRupiah($pt['total_bayar']) }}</small>
            </div></div>
          </div>

          @if($pt['sisa'] > 0)
            <table class="table table-bordered" style="max-width:700px">
              <tr>
                @foreach(\App\Services\PiutangMember::KELOMPOK as [$kunci, $label])
                  <th class="center">{{ $label }}</th>
                @endforeach
              </tr>
              <tr>
                @foreach(\App\Services\PiutangMember::KELOMPOK as [$kunci, $label])
                  <td class="center">{{ $pt['kelompok'][$kunci] > 0 ? showRupiah($pt['kelompok'][$kunci]) : '-' }}</td>
                @endforeach
              </tr>
            </table>
          @endif

          <h4>Nota hutang</h4>
          <div style="overflow-x:auto">
          <table class="table table-bordered table-striped">
            <thead>
              <tr>
                <th>Nota</th>
                <th>Tanggal berhutang</th>
                <th>Nilai nota</th>
                <th>Sudah dibayar</th>
                <th>Sisa</th>
                <th>Status / umur</th>
                <th>Rincian pembayaran</th>
              </tr>
            </thead>
            <tbody>
              @foreach(array_reverse($pt['nota']) as $n)
                <tr>
                  <td><a href="{{ url($role . '/transaction/' . $n['id'] . '/detail') }}">#{{ $n['id'] }}</a></td>
                  <td>{{ displayDate($n['tanggal']) }}</td>
                  <td>{{ showRupiah($n['nominal']) }}</td>
                  <td>{{ showRupiah($n['dibayar']) }}</td>
                  <td><b>{{ showRupiah($n['sisa']) }}</b></td>
                  <td>
                    @if($n['sisa'] > 0)
                      <span style="color: {{ $warnaUmur($n['umur']) }}"><b>Belum lunas</b>, umur {{ $n['umur'] }} hari</span>
                    @else
                      <span style="color:#1e8449">Lunas {{ displayDate($n['lunas_pada']) }}</span><br><small>dalam {{ $n['lama_lunas'] }} hari</small>
                    @endif
                  </td>
                  <td>
                    @forelse($n['pembayaran'] as $b)
                      {{ displayDate($b['tanggal']) }}: {{ showRupiah($b['jumlah']) }}
                      <small>({{ ['uang_muka' => 'uang muka', 'bayar' => 'pembayaran', 'lebih_bayar' => 'dari lebih bayar'][$b['sumber']] }})</small><br>
                    @empty
                      <small>belum ada</small>
                    @endforelse
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
          </div>

          <h4>Riwayat piutang</h4>
          <div style="overflow-x:auto">
          <table class="table table-bordered table-striped">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th>Hutang bertambah</th>
                <th>Pembayaran</th>
                <th>Saldo piutang</th>
              </tr>
            </thead>
            <tbody>
              @foreach($pt['riwayat'] as $r)
                <tr>
                  <td>{{ displayDate($r['tanggal']) }}</td>
                  <td>
                    {{ $r['keterangan'] }}
                    @if($r['catatan'])<br><small>{{ $r['catatan'] }}</small>@endif
                  </td>
                  <td>{{ $r['hutang'] > 0 ? showRupiah($r['hutang']) : '' }}</td>
                  <td>{{ $r['bayar'] > 0 ? showRupiah($r['bayar']) : '' }}</td>
                  <td>
                    {{ showRupiah(abs($r['saldo'])) }}
                    @if($r['saldo'] < 0)<small style="color:#1e8449">(lebih bayar)</small>@endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
          </div>
          <small>Pembayaran tidak menyebut nomor nota, jadi uang muka dipakai untuk notanya sendiri dan pembayaran lain melunasi nota tertua lebih dulu.</small>
        @endif
      </div>
    </div>
  </div>
</div>
