@php
  $kelompok = \App\Services\PiutangMember::KELOMPOK;
  $warnaUmur = fn ($h) => $h > 90 ? '#c0392b' : ($h > 60 ? '#d35400' : ($h > 30 ? '#b7950b' : '#1e8449'));
  $total = ['sisa' => $rows->sum('sisa')];
  foreach ($kelompok as [$kunci]) { $total[$kunci] = $rows->sum(fn ($r) => $r['kelompok'][$kunci]); }
@endphp
<div class="content-wrapper">
  @include('layout' . '.error')

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">Umur Piutang Member per {{ displayDate($per) }}</h3>
          </div>
          <div class="box-body" style="padding-top:0">
            <form method="GET" action="{{ url($role . '/member/umur-piutang') }}" class="form-inline">
              <label>Per tanggal</label>
              <input type="date" name="per" value="{{ $per }}" class="form-control input-sm">
              <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
            </form>
          </div>
          <div class="box-body" style="color: black !important">
            <div class="row">
              <div class="col-sm-3"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
                <small>Total piutang</small><br><b style="font-size:18px">{{ showRupiah($total['sisa']) }}</b><br>
                <small>{{ $rows->count() }} member berhutang</small>
              </div></div>
              @foreach($kelompok as [$kunci, $label])
                <div class="col-sm-2"><div style="border:1px solid #ddd; padding:8px; margin-bottom:8px">
                  <small>{{ $label }}</small><br><b>{{ showRupiah($total[$kunci]) }}</b>
                </div></div>
              @endforeach
            </div>

            <div style="overflow-x:auto">
            <table class="table table-bordered table-striped">
              <thead>
                <tr>
                  <th>No</th>
                  <th>Member</th>
                  <th>Sisa piutang</th>
                  <th>Mulai berhutang</th>
                  <th>Umur</th>
                  <th>Pembayaran terakhir</th>
                  @foreach($kelompok as [$kunci, $label])
                    <th>{{ $label }}</th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @forelse($rows as $i => $r)
                  <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><a href="{{ url($role . '/member/' . $r['member_id'] . '/detail#kartu-piutang') }}">{{ $names[$r['member_id']] ?? ('ID ' . $r['member_id']) }}</a></td>
                    <td><b>{{ showRupiah($r['sisa']) }}</b></td>
                    <td>{{ displayDate($r['mulai_berhutang']) }}</td>
                    <td><b style="color: {{ $warnaUmur($r['umur']) }}">{{ $r['umur'] }} hari</b></td>
                    <td>
                      @if($r['terakhir_bayar'])
                        {{ displayDate($r['terakhir_bayar']) }}<br><small>{{ $r['hari_sejak_bayar'] }} hari lalu</small>
                      @else
                        <small>belum pernah bayar</small>
                      @endif
                    </td>
                    @foreach($kelompok as [$kunci, $label])
                      <td>{{ $r['kelompok'][$kunci] > 0 ? showRupiah($r['kelompok'][$kunci]) : '-' }}</td>
                    @endforeach
                  </tr>
                @empty
                  <tr><td colspan="{{ 6 + count($kelompok) }}" class="center">Tidak ada member yang berhutang.</td></tr>
                @endforelse
              </tbody>
              @if($rows->count())
                <tfoot>
                  <tr>
                    <th colspan="2">Total</th>
                    <th>{{ showRupiah($total['sisa']) }}</th>
                    <th colspan="3"></th>
                    @foreach($kelompok as [$kunci, $label])
                      <th>{{ showRupiah($total[$kunci]) }}</th>
                    @endforeach
                  </tr>
                </tfoot>
              @endif
            </table>
            </div>

            @if($lebih->count())
              <h4>Member lebih bayar</h4>
              <p><small>Pembayaran piutang yang melebihi hutangnya. Kelebihannya otomatis dipakai untuk hutang berikutnya.</small></p>
              <table class="table table-bordered" style="max-width:600px">
                <thead><tr><th>Member</th><th>Lebih bayar</th><th>Pembayaran terakhir</th></tr></thead>
                <tbody>
                  @foreach($lebih as $r)
                    <tr>
                      <td><a href="{{ url($role . '/member/' . $r['member_id'] . '/detail#kartu-piutang') }}">{{ $names[$r['member_id']] ?? ('ID ' . $r['member_id']) }}</a></td>
                      <td>{{ showRupiah($r['lebih_bayar']) }}</td>
                      <td>{{ $r['terakhir_bayar'] ? displayDate($r['terakhir_bayar']) : '-' }}</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            @endif

            <p><small>Umur piutang dihitung dari tanggal nota hutang tertua yang belum lunas. Pembayaran tidak menyebut nomor nota, jadi uang muka dipakai untuk notanya sendiri dan pembayaran lain melunasi nota tertua lebih dulu.</small></p>
          </div>
        </div>
      </div>
    </div>
  </section>
</div>
