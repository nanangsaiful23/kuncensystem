@extends('layout.user', ['role' => 'admin', 'title' => 'Transfer Stok', 'default' => ['page_name' => 'Transfer Stok']])

@section('content')
@include('admin.transfer-stok.gaya')

<div class="content-wrapper">
<div class="ts-wrap">
  <div class="ts-head">
    <h3 style="margin:0">Transfer Stok — {{ \App\Services\TokoAktif::nama() }}</h3>
    @if($tokoLain->isNotEmpty())
      <a href="{{ route('admin.transfer-stok.create') }}" class="btn btn-primary"><i class="fa fa-truck"></i> Kirim barang ke toko lain</a>
    @endif
  </div>

  <p class="ts-muted">Kirim barang dari toko ini ke toko lain. Stok toko pengirim langsung berkurang. Stok toko penerima baru bertambah
     setelah kirimannya dicek dan ditekan <b>Terima</b> di toko penerima (pilih toko itu di bagian atas halaman).
     Di pembukuan, kiriman dicatat sebagai <b>Utang Dagang</b> toko penerima ke toko pengirim, seperti loading dari toko cabang selama ini.</p>

  @if(session('transfer_ok'))
    <div class="alert alert-success">{{ session('transfer_ok') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
  @endif

  @if($menunggu)
    <div class="alert alert-warning" style="margin-bottom:15px">
      <b>{{ $menunggu }} kiriman</b> menunggu diterima di {{ \App\Services\TokoAktif::nama() }}.
      <a href="{{ route('admin.transfer-stok.index', ['arah' => 'masuk', 'status' => 'dikirim']) }}">Lihat</a>
    </div>
  @endif

  <div class="ts-card">
    <form method="GET" class="ts-filter">
      <select name="arah" class="form-control">
        <option value="">Masuk &amp; keluar</option>
        <option value="masuk" @selected($arah === 'masuk')>Masuk ke toko ini</option>
        <option value="keluar" @selected($arah === 'keluar')>Keluar dari toko ini</option>
      </select>
      <select name="status" class="form-control">
        <option value="">Semua status</option>
        <option value="dikirim" @selected($status === 'dikirim')>Dikirim (belum diterima)</option>
        <option value="diterima" @selected($status === 'diterima')>Diterima</option>
        <option value="batal" @selected($status === 'batal')>Batal</option>
      </select>
      <button class="btn btn-default">Tampilkan</button>
    </form>

    <div class="ts-scroll">
    <table class="ts-table">
      <thead>
        <tr><th>#</th><th>Tanggal kirim</th><th>Dari</th><th>Ke</th><th>Status</th><th class="num">Nilai dikirim</th><th class="num">Nilai diterima</th><th>Catatan</th><th></th></tr>
      </thead>
      <tbody>
        @forelse($transfers as $t)
          <tr>
            <td>{{ $t->id }}</td>
            <td>{{ displayDate($t->sent_date) }}</td>
            <td>{!! (int) $t->from_store_id === $toko ? '<b>' . e($t->dari->name ?? '-') . '</b>' : e($t->dari->name ?? '-') !!}</td>
            <td>{!! (int) $t->to_store_id === $toko ? '<b>' . e($t->ke->name ?? '-') . '</b>' : e($t->ke->name ?? '-') !!}</td>
            <td>@include('admin.transfer-stok.status', ['t' => $t, 'toko' => $toko])</td>
            <td class="num">{{ showRupiah($t->total_sent) }}</td>
            <td class="num">{{ $t->total_received === null ? '-' : showRupiah($t->total_received) }}</td>
            <td>{{ $t->note }}</td>
            <td><a href="{{ route('admin.transfer-stok.show', $t->id) }}" class="btn btn-xs btn-default">Buka</a></td>
          </tr>
        @empty
          <tr><td colspan="9" class="ts-muted">Belum ada transfer.</td></tr>
        @endforelse
      </tbody>
    </table>
    </div>
    {{ $transfers->links() }}
  </div>

  @if(isSuperadmin() && $stores->count() > 1)
    <div class="ts-card">
      <h4 style="margin-top:0">Distributor wakil tiap toko</h4>
      <p class="ts-muted">Distributor ini dipakai sebagai nama toko di pembukuan toko lain: loading hasil transfer di toko penerima memakai
        distributor toko pengirim (Utang Dagang), dan transaksi keluar di toko pengirim mengurangi utang ke distributor toko penerima.
        Kosong = otomatis memakai distributor bernama "Toko &lt;nama toko&gt;" (dibuat saat transfer pertama).
        Kalau selama ini toko itu sudah tercatat sebagai distributor dengan nama lain, pilih distributor itu supaya riwayat utangnya menyambung.</p>
      <form method="POST" action="{{ route('admin.transfer-stok.wakil') }}">
        {{ csrf_field() }}
        <table class="ts-table" style="max-width:600px">
          <thead><tr><th>Toko</th><th>Distributor wakil</th></tr></thead>
          <tbody>
            @foreach($stores as $s)
              <tr>
                <td><b>{{ $s->name }}</b></td>
                <td>
                  <select name="distributor_id[{{ $s->id }}]" class="form-control">
                    <option value="">(otomatis: Toko {{ $s->name }})</option>
                    @foreach($distributors as $d)
                      <option value="{{ $d->id }}" @selected((int) $s->distributor_id === (int) $d->id)>{{ $d->name }}</option>
                    @endforeach
                  </select>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
        <button class="btn btn-default" style="margin-top:10px">Simpan</button>
      </form>
    </div>
  @endif
</div>
</div>
@endsection
