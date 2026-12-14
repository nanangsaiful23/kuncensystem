@extends('layout.user', ['role' => 'admin', 'title' => 'Transfer Stok #' . $transfer->id, 'default' => ['page_name' => 'Transfer Stok']])

@section('content')
@include('admin.transfer-stok.gaya')

<div class="content-wrapper">
<div class="ts-wrap">
  <div class="ts-head">
    <h3 style="margin:0">Transfer Stok #{{ $transfer->id }}: {{ $transfer->dari->name ?? '-' }} → {{ $transfer->ke->name ?? '-' }}</h3>
    <a href="{{ route('admin.transfer-stok.index') }}" class="btn btn-default"><i class="fa fa-arrow-left"></i> Daftar transfer</a>
  </div>

  @if(session('transfer_ok'))
    <div class="alert alert-success">{{ session('transfer_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  <div class="ts-card ts-info">
    <div><b>Status</b>@include('admin.transfer-stok.status', ['t' => $transfer, 'toko' => $toko])</div>
    <div><b>Tanggal kirim</b>{{ displayDate($transfer->sent_date) }}</div>
    <div><b>Diterima / dibatalkan</b>{{ $transfer->received_at ? $transfer->received_at->format('d/m/Y H:i') : '-' }}</div>
    <div><b>Nilai dikirim (harga beli {{ $transfer->dari->name ?? '' }})</b>{{ showRupiah($transfer->total_sent) }}</div>
    <div><b>Nilai diterima</b>{{ $transfer->total_received === null ? '-' : showRupiah($transfer->total_received) }}</div>
    <div><b>Catatan pengirim</b>{{ $transfer->note ?: '-' }}</div>
    @if($transfer->received_note)
      <div><b>Catatan penerima</b>{{ $transfer->received_note }}</div>
    @endif
    @if($transfer->transaction_id && $transfer->status !== 'batal')
      <div><b>Transaksi keluar ({{ $transfer->dari->name ?? '' }})</b>
        @if((int) $transfer->from_store_id === $toko || \App\Services\TokoAktif::bisaPilih())
          <a href="{{ url('/admin/internal-transaction/' . $transfer->transaction_id . '/detail') }}">ID {{ $transfer->transaction_id }}</a>
        @else ID {{ $transfer->transaction_id }} @endif
      </div>
    @endif
    @if($transfer->good_loading_id)
      <div><b>Loading masuk ({{ $transfer->ke->name ?? '' }})</b>
        @if((int) $transfer->to_store_id === $toko || \App\Services\TokoAktif::bisaPilih())
          <a href="{{ url('/admin/good-loading/' . $transfer->good_loading_id . '/detail') }}">ID {{ $transfer->good_loading_id }}</a>
        @else ID {{ $transfer->good_loading_id }} @endif
      </div>
    @endif
  </div>

  @if($transfer->status === 'dikirim' && ! $bisaTerima && ! $bisaBatal)
    <div class="alert alert-info">Kiriman ini diterima di <b>{{ $transfer->ke->name }}</b>. Pilih toko itu di bagian atas halaman untuk menerimanya.</div>
  @endif

  <form method="POST" action="{{ route('admin.transfer-stok.terima', $transfer->id) }}" id="form-terima"
        @if($bisaTerima) onsubmit="return confirm({{ \Illuminate\Support\Js::from('Terima kiriman ini? Stok ' . ($transfer->ke->name ?? '') . ' akan bertambah sesuai kolom Diterima.') }})" @endif>
    {{ csrf_field() }}
    <div class="ts-card">
      @if($bisaTerima)
        <p><b>Cek barang yang datang.</b> Kalau jumlahnya berbeda, ubah kolom <b>Diterima</b>. Barang yang tidak datang dianggap tidak jadi
           dikirim: stoknya dikembalikan ke {{ $transfer->dari->name }} dan nilainya tidak masuk utang.
           Harga beli {{ $transfer->ke->name }} untuk barang ini disamakan dengan harga beli {{ $transfer->dari->name }}; harga jual tidak berubah.</p>
      @endif
      <div class="ts-scroll">
      <table class="ts-table">
        <thead>
          <tr>
            <th>Barang</th><th>Satuan</th><th class="num">Dikirim</th><th class="num">Diterima</th>
            <th class="num">Harga beli {{ $transfer->dari->name ?? '' }}</th><th class="num">Harga beli {{ $transfer->ke->name ?? '' }} sekarang</th>
            <th class="num">Nilai</th><th class="num">Stok {{ $transfer->dari->name ?? '' }}</th><th class="num">Stok {{ $transfer->ke->name ?? '' }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach($details as $d)
            @php $beda = $d->quantity_received !== null && abs((float) $d->quantity_received - (float) $d->quantity_sent) >= 0.0005; @endphp
            <tr class="{{ $beda ? 'ts-beda' : '' }}">
              <td>{{ optional(optional($d->good_unit)->good)->getFullName() ?? 'Satuan ID ' . $d->good_unit_id }}</td>
              <td>{{ optional(optional($d->good_unit)->unit)->name }}</td>
              <td class="num">{{ \App\Services\StockOpnameService::angka((float) $d->quantity_sent) }}</td>
              <td class="num">
                @if($bisaTerima)
                  <input type="text" inputmode="decimal" name="diterima[{{ $d->id }}]" class="form-control ts-qty"
                         value="{{ \App\Services\StockOpnameService::angka((float) $d->quantity_sent) }}">
                @else
                  {{ $d->quantity_received === null ? '-' : \App\Services\StockOpnameService::angka((float) $d->quantity_received) }}
                @endif
              </td>
              <td class="num">{{ showRupiah($d->buy_price) }}</td>
              <td class="num">{{ showRupiah($d->harga_tujuan) }}</td>
              <td class="num">{{ showRupiah(($d->quantity_received ?? $d->quantity_sent) * $d->buy_price) }}</td>
              <td class="num">{{ \App\Services\StockOpnameService::angka($d->stok_asal) }}</td>
              <td class="num">{{ \App\Services\StockOpnameService::angka($d->stok_tujuan) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      </div>

      @if($bisaTerima)
        <div style="margin-top:12px; display:flex; gap:10px; flex-wrap:wrap; align-items:center">
          <input type="text" name="received_note" class="form-control" style="max-width:400px" maxlength="200" placeholder="Catatan penerima (boleh kosong)">
          <button class="btn btn-success"><i class="fa fa-check"></i> Terima kiriman</button>
        </div>
      @endif
    </div>
  </form>

  @if($bisaBatal)
    <form method="POST" action="{{ route('admin.transfer-stok.batal', $transfer->id) }}"
          onsubmit="return confirm({{ \Illuminate\Support\Js::from('Batalkan transfer ini? Stok kembali ke ' . ($transfer->dari->name ?? '') . '.') }})">
      {{ csrf_field() }}
      <p class="ts-muted">Kiriman belum diterima {{ $transfer->ke->name }}. Kalau batal dikirim, stoknya dikembalikan ke {{ $transfer->dari->name }}.</p>
      <button class="btn btn-danger"><i class="fa fa-times"></i> Batalkan transfer</button>
    </form>
  @endif
</div>
</div>
@endsection
