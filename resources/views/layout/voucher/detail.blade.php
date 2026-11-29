<div class="content-wrapper">
  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    <div class="row">
      <div class="col-sm-5">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title"> {{ $default['page_name'] }}</h3>
          </div>
          <div class="box-body" style="color: black !important">
            <table class="table table-condensed">
              <tr><th style="width:45%">Kode</th><td><b style="font-size:18px">{{ $voucher->code }}</b></td></tr>
              <tr><th>Nama</th><td>{{ $voucher->name }}</td></tr>
              <tr><th>Potongan</th><td>{{ $voucher->label() }}</td></tr>
              <tr><th>Minimal belanja</th><td>{{ $voucher->min_purchase > 0 ? rupiahShort($voucher->min_purchase) : 'Tanpa minimal' }}</td></tr>
              <tr><th>Berlaku</th><td>{{ $voucher->start_period ? displayDate($voucher->start_period) : '-' }} s/d {{ $voucher->end_period ? displayDate($voucher->end_period) : '-' }}</td></tr>
              <tr><th>Kuota total</th><td>{{ $voucher->quota > 0 ? $voucher->quota . ' kali' : 'Tanpa batas' }}</td></tr>
              <tr><th>Batas per member</th><td>{{ $voucher->max_per_member > 0 ? $voucher->max_per_member . ' kali (khusus member)' : 'Tanpa batas, boleh pembeli Umum' }}</td></tr>
              <tr><th>Status</th><td>{{ $voucher->is_valid ? 'Aktif' : 'Nonaktif' }}</td></tr>
            </table>
            <a href="{{ url($role . '/voucher/' . $voucher->id . '/edit') }}" class="btn form-control">Ubah Data Voucher</a>
          </div>
        </div>
      </div>

      <div class="col-sm-7">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title">Pemakaian</h3>
          </div>
          <div class="box-body" style="color: black !important">
            <div class="row" style="margin-bottom:12px">
              <div class="col-xs-6">
                <div style="font-size:13px; color:#64748B">Terpakai</div>
                <div style="font-size:24px; font-weight:bold">{{ $usedTotal }}{{ $voucher->quota > 0 ? ' / ' . $voucher->quota : '' }} kali</div>
              </div>
              <div class="col-xs-6">
                <div style="font-size:13px; color:#64748B">Total potongan</div>
                <div style="font-size:24px; font-weight:bold">{{ rupiahShort($usedNominal) }}</div>
              </div>
            </div>
            <table class="table table-bordered table-striped">
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>ID transaksi</th>
                  <th>Member</th>
                  <th style="text-align:right">Potongan</th>
                  <th style="text-align:right">Total akhir</th>
                </tr>
              </thead>
              <tbody>
                @foreach($recent as $transaction)
                  <tr>
                    <td>{{ displayDateTime($transaction->created_at) }}</td>
                    <td><a href="{{ url($role . '/transaction/' . $transaction->id . '/detail') }}">{{ $transaction->id }}</a></td>
                    <td>{{ $transaction->member ? $transaction->member->name : '-' }}</td>
                    <td style="text-align:right">{{ rupiahShort($transaction->voucher_nominal) }}</td>
                    <td style="text-align:right">{{ rupiahShort($transaction->total_sum_price) }}</td>
                  </tr>
                @endforeach
                @if($recent->isEmpty())
                  <tr><td colspan="5" class="center">Voucher ini belum pernah dipakai.</td></tr>
                @endif
              </tbody>
            </table>
            @if($usedTotal > $recent->count())
              <small class="text-muted">Menampilkan {{ $recent->count() }} pemakaian terakhir.</small>
            @endif
          </div>
        </div>
      </div>
    </div>
  </section>
</div>
