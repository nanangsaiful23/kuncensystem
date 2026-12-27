<style>
  .sidebar, li, span, i, a
  {
    color:  black;
    /*border-radius: 0px 10px 10px 0px;*/
  }

  .treeview-menu li, .treeview-menu li a {
    word-wrap: break-word;
    white-space: normal;
  }

  .header
  {
    background-color: #DDDDDD;
    font-weight: 500;
  }

  .treeview-menu .active a
  {
    background-color: #89CFFD;
  }

  .main-sidebar
  {

    position: fixed;
    width: 230px;
    overflow-y: scroll;
    top: 0;
    bottom: 0;
  }

  /* Warna toko (Pengaturan > Warna Toko): label bagian, garis tepi kiri, menu aktif */
  .sidebar-menu > li.header { background-color: {{ $warnaToko ?? '#DDDDDD' }}; color: {{ $teksToko ?? '#000' }} !important; }
  .main-sidebar { border-left: 5px solid {{ $warnaToko ?? '#DDDDDD' }} !important; }
  .sidebar-menu > li.active > a, .treeview-menu .active a { background-color: {{ $mudaToko ?? '#89CFFD' }}; }

  /* Judul kelompok lebih ringkas; grup alat migrasi dibuat redup karena jarang dipakai */
  .sidebar-menu > li.header { font-size: 11px; letter-spacing: .5px; padding: 8px 15px 6px; }
  .sidebar-menu > li.menu-migrasi > a, .sidebar-menu > li.menu-migrasi > a i, .sidebar-menu > li.menu-migrasi > a span { color: #888 !important; }
</style>

{{-- Akses menu per role: config/menu_akses.php + halaman Hak Akses Menu (canMenu). --}}
<aside class="main-sidebar" style="border-right: 0.5px; border: solid #DDDDDD;">
  <section class="sidebar" id="side-menu">
    <ul class="sidebar-menu" data-widget="tree">
      <li class="header">HARIAN</li>
      @if(\App\Services\MenuAkses::lihatSebagai())
        <li style="background:#fff3cd; padding:8px 12px; font-size:12px; white-space:normal">
          Melihat sebagai <b>{{ \App\Services\MenuAkses::roles()[\App\Services\MenuAkses::lihatSebagai()] }}</b>.
          <a href="{{ route('admin.menu-akses.lihat-sebagai', 'selesai') }}" style="display:inline; padding:0; color:#0056b3; text-decoration:underline">Kembali ke superadmin</a>
        </li>
      @endif
      @if(canMenu('cari_barang'))
        <li class="{{ Request::segment(1) == 'search' ? 'active' : ''  }}"><a href="{{ url('/search/beras') }}" target="_blank()"><i class="fa fa-search"></i> CARI BARANG</a></li>
      @endif
      @if(canMenu('kas.riwayat'))
        <li><a href="{{ url('/' . $role . '/cashFlow/' . date('Y-m-d') . '/' . date('Y-m-d') . '/15') }}"><i class="fa fa-dollar"></i> Riwayat Kas di Tangan</a></li>
      @endif
      @if(canInduk('Transaksi Barang'))
      <li class="treeview {{ (Request::segment(2) == 'transaction' || Request::is('admin/biaya-tambahan*')) ? 'active' : ''  }}">
        <a href="#">
            <i class="fa fa-money"></i><span> Transaksi Barang</span>
          <span class="pull-right-container">
            <i class="fa fa-angle-left pull-right"></i>
          </span>
        </a>
        <ul class="treeview-menu">
            @if(canMenu('transaksi.tambah'))
              <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/create') }}"><i class="fa fa-circle-o"></i> Tambah Transaksi</a></li>
            @endif
            @if(canMenu('transaksi.tambah_gpt'))
              <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) == 'createGpt' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/createGpt') }}" target="_blank()"><i class="fa fa-circle-o"></i> Tambah Transaksi (new page)</a></li>
            @endif
            @if(canMenu('transaksi.tambah_hp'))
              <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) == 'createMobile' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/createMobile') }}"><i class="fa fa-mobile"></i> Tambah Transaksi (HP)</a></li>
            @endif
          @if(canMenu('transaksi.daftar'))
            <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) != 'create'&& Request::segment(3) != 'createGpt' && Request::segment(3) != 'createTouch' && Request::segment(3) != 'createMobile' && Request::segment(3) != 'resume' && Request::segment(3) != 'resumeTotal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/all/all/' . date('Y-m-d') . '/' . date('Y-m-d') . '/20') }}"><i class="fa fa-circle-o"></i> Daftar Transaksi</a></li>
          @endif
            @if(canMenu('transaksi.resume_total'))
              <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) == 'resumeTotal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/resumeTotal/' . date('Y-m-d') . '/' . date('Y-m-d')) }}"><i class="fa fa-circle-o"></i> Resume Transaksi Total</a></li>
            @endif
            @if(canMenu('transaksi.resume_barang'))
              <li class="{{ Request::segment(2) == 'transaction' && Request::segment(3) == 'resume' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/transaction/resume/normal/all/all/' . date('Y-m-d') . '/' . date('Y-m-d') . '/100') }}"><i class="fa fa-circle-o"></i> Resume Transaksi Per Barang</a></li>
            @endif
            @if($role == 'admin' && canMenu('transaksi.biaya_tambahan'))
              <li class="{{ Request::is('admin/biaya-tambahan*') ? 'active' : '' }}"><a href="{{ route('admin.biaya-tambahan') }}"><i class="fa fa-shopping-bag"></i> Biaya Tambahan</a></li>
            @endif
        </ul>
      </li>
      @endif
      @if(canInduk('Loading Barang'))
        <li class="treeview {{ (Request::segment(2) == 'good-loading' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-truck"></i><span> Loading Barang</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('loading.tambah'))
                <li class="{{ Request::segment(2) == 'good-loading' && in_array(Request::segment(4), ['create', 'createnew']) && Request::segment(3) != 'internal' && Request::segment(3) != 'transaction-internal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good-loading/normal/create') }}"><i class="fa fa-circle-o"></i> Tambah Loading Barang</a></li>
              @endif

              @if(canMenu('loading.tambah_internal'))
                <li class="{{ Request::segment(2) == 'good-loading' && Request::segment(4) == 'create' && Request::segment(3) == 'internal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good-loading/internal/create') }}"><i class="fa fa-circle-o"></i> Tambah Loading Barang Internal</a></li>
              @endif
              <!-- @if(isSuperadmin())
                <li class="{{ Request::segment(2) == 'good-loading' && Request::segment(4) == 'create' && Request::segment(3) == 'transaction-internal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good-loading/transaction-internal/create') }}"><i class="fa fa-circle-o"></i> Tambah Loading Barang & Transaksi Internal</a></li>
              @endif -->
              @if(canMenu('loading.daftar'))
                <li class="{{ Request::segment(2) == 'good-loading' && Request::segment(4) != 'create' && Request::segment(4) != 'createnew' && Request::segment(4) != 'excel' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good-loading/' . date('Y-m-d') . '/' . date('Y-m-d') . '/all/50') }}"><i class="fa fa-circle-o"></i> Daftar Loading Barang</a></li>
              @endif
              @if(canMenu('loading.import'))
                <li class="{{ Request::segment(2) == 'good-loading' && Request::segment(4) == 'excel' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good-loading/excel') }}"><i class="fa fa-circle-o"></i> Import Data Excel</a></li>
              @endif
              @if($role === 'admin' && canMenu('loading.alias'))
                <li class="{{ Request::segment(2) == 'loading-alias' ? 'active' : ''  }}"><a href="{{ url('/admin/loading-alias') }}"><i class="fa fa-circle-o"></i> Alias Barang Distributor</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Barang') || isSupervisor())
      <li class="treeview {{ ((Request::segment(2) == 'good' && Request::segment(3) != 'changeNameImport') || Request::is('admin/broadcast-harga*')) ? 'active' : ''  }}">
        <a href="#">
            <i class="fa fa-cubes"></i><span> Barang</span>
          <span class="pull-right-container">
            <i class="fa fa-angle-left pull-right"></i>
          </span>
        </a>
        <ul class="treeview-menu">
            @if(canMenu('barang.daftar'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) != 'printDisplay' && Request::segment(3) != 'printBarcode' && Request::segment(3) != 'labelTest' && Request::segment(3) != 'zeroStock' && Request::segment(3) != 'exp' && Request::segment(3) != 'transfer' && Request::segment(3) != 'wholesalePrice' && Request::segment(3) != 'changeNameImport' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/all/all/all/goods.id/desc/20') }}"><i class="fa fa-circle-o"></i> Daftar Barang</a></li>
            @endif
            @if($role == 'admin' && canMenu('barang.transfer') && \App\Models\Store::aktif()->count() > 1)
              @php $transferMenunggu = \App\Models\StockTransfer::menungguDiterima(); @endphp
              <li class="{{ Request::is('admin/transfer-stok*') ? 'active' : '' }}"><a href="{{ route('admin.transfer-stok.index') }}"><i class="fa fa-circle-o"></i> Transfer Stok
                @if($transferMenunggu)<span class="pull-right-container"><span class="label label-warning pull-right" title="Kiriman menunggu diterima">{{ $transferMenunggu }}</span></span>@endif
              </a></li>
            @endif
            @if(canMenu('barang.expired'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'exp' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/exp') }}"><i class="fa fa-circle-o"></i> Daftar Barang Expired</a></li>
            @endif
            @if(canMenu('barang.print_display'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'printDisplay' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/printDisplay') }}"><i class="fa fa-circle-o"></i> Print Harga Barang Display</a></li>
            @endif
            @if($role == 'admin' && canMenu('barang.broadcast_harga'))
              <li class="{{ Request::is('admin/broadcast-harga*') ? 'active' : '' }}"><a href="{{ route('admin.broadcast-harga') }}"><i class="fa fa-whatsapp"></i> Broadcast Harga WA</a></li>
            @endif
            @if(canMenu('barang.print_barcode'))
              <li class="{{ Request::segment(2) == 'good' && in_array(Request::segment(3), ['printBarcode', 'labelTest']) ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/printBarcode') }}"><i class="fa fa-circle-o"></i> Cetak Barcode Label</a></li>
            @endif
            @if(canMenu('barang.stok_habis'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'zeroStock' && Request::segment(7) != '0' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/zeroStock/all/all/all/1/0') }}"><i class="fa fa-circle-o"></i> Stock Habis</a></li>
            @endif
            @if(canMenu('barang.stok_minus'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'zeroStock' && Request::segment(7) == '-1' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/zeroStock/all/all/all/all/-1') }}"><i class="fa fa-circle-o"></i> Stock Minus</a></li>
            @endif
            @if(canMenu('barang.grosir'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'wholesalePrice' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/good/wholesalePrice') }}"><i class="fa fa-circle-o"></i> Harga Grosir Tidak Sesuai</a></li>
            @endif
            @if($role == 'admin' && canMenu('barang.ubah_harga_massal') && canMenu('info.harga_beli'))
              <li class="{{ Request::is('admin/ubah-harga-massal*') ? 'active' : '' }}"><a href="{{ route('admin.ubah-harga-massal') }}"><i class="fa fa-circle-o"></i> Ubah Harga Massal</a></li>
            @endif
            @if($role == 'admin' && canMenu('barang.harga_beli_satuan') && canMenu('info.harga_beli'))
              <li class="{{ Request::is('admin/harga-beli-tidak-cocok') ? 'active' : '' }}"><a href="{{ route('admin.harga-beli-tidak-cocok') }}"><i class="fa fa-circle-o"></i> Harga Beli Antarsatuan Tidak Cocok</a></li>
            @endif
        </ul>
      </li>
      @endif
      @if(canMenu('sidak'))
        <li class="{{ Request::segment(2) == 'sidak-stok' ? 'active' : ''  }}"><a href="{{ url('/admin/sidak-stok') }}"><i class="fa fa-barcode"></i> <span>Sidak Stok Toko</span></a></li>
      @endif
      @if(canInduk('Stock Opname Barang'))
        <li class="treeview {{ (Request::segment(2) == 'stock-opname' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-search-plus"></i><span> Stock Opname Barang</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('stock_opname.tambah'))
                <li class="{{ Request::segment(2) == 'stock-opname' && Request::segment(4) == 'create' && Request::segment(3) != 'internal' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/stock-opname/create') }}"><i class="fa fa-circle-o"></i> Tambah Stock Opname Barang</a></li>
              @endif
              @if(canMenu('stock_opname.daftar'))
                <li class="{{ Request::segment(2) == 'stock-opname' && Request::segment(4) != 'create' && Request::segment(4) != 'excel' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/stock-opname/' . date('Y-m-d') . '/' . date('Y-m-d') . '/20') }}"><i class="fa fa-circle-o"></i> Daftar Stock Opname Barang</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canMenu('retur'))
        <li class="{{ Request::segment(2) == 'retur' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/retur/all/null/20') }}"><i class="fa fa-arrow-left"></i> Barang Retur</a></li>
      @endif
      @if(canInduk('Transaksi Internal'))
        <li class="treeview {{ (Request::segment(2) == 'internal-transaction' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-building-o"></i><span> Transaksi Internal</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('transaksi_internal.tambah'))
                <li class="{{ Request::segment(2) == 'internal-transaction' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/internal-transaction/create') }}"><i class="fa fa-circle-o"></i> Tambah Transaksi Internal</a></li>
              @endif
              @if(canMenu('transaksi_internal.daftar'))
                <li class="{{ Request::segment(2) == 'internal-transaction' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/internal-transaction/all/all/' . date('Y-m-d') . '/' . date('Y-m-d') . '/20') }}"><i class="fa fa-circle-o"></i> Daftar Transaksi Internal</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Member'))
      <li class="treeview {{ (Request::segment(2) == 'member' ) ? 'active' : ''  }}">
        <a href="#">
            <i class="fa fa-users"></i><span> Member</span>
          <span class="pull-right-container">
            <i class="fa fa-angle-left pull-right"></i>
          </span>
        </a>
        <ul class="treeview-menu">
          @if(canMenu('member.tambah'))
            <li class="{{ Request::segment(2) == 'member' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/member/create') }}"><i class="fa fa-circle-o"></i> Tambah Member</a></li>
          @endif
          @if(canMenu('member.daftar'))
            <li class="{{ Request::segment(2) == 'member' && !in_array(Request::segment(3), ['create', 'umur-piutang']) ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/member/2020-01-01/' . date('Y-m-d') . '/name/asc/15') }}"><i class="fa fa-circle-o"></i> Daftar Member</a></li>
          @endif
          @if($role == 'admin' && canMenu('member.umur_piutang'))
            <li class="{{ Request::segment(2) == 'member' && Request::segment(3) == 'umur-piutang' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/member/umur-piutang') }}"><i class="fa fa-circle-o"></i> Umur Piutang</a></li>
          @endif
        </ul>
      </li>
      @endif
      @if(canInduk('Transaksi Lain (pemasukan)') || canInduk('Biaya Lain (pengeluaran)') || canInduk('Delivery Fee'))
        <li class="header">KAS &amp; BIAYA</li>
      @endif
      @if(canInduk('Transaksi Lain (pemasukan)'))
        <li class="treeview {{ (Request::segment(2) == 'other-transaction' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-dollar"></i><span> Pemasukan Lain</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('transaksi_lain.tambah'))
                <li class="{{ Request::segment(2) == 'other-transaction' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/other-transaction/create') }}"><i class="fa fa-circle-o"></i> Tambah Transaksi Lain</a></li>
              @endif
              @if(canMenu('transaksi_lain.daftar'))
                <li class="{{ Request::segment(2) == 'other-transaction' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/other-transaction/' . date('Y-m-d') . '/' . date('Y-m-d') . '/20') }}"><i class="fa fa-circle-o"></i> Daftar Transaksi Lain</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Biaya Lain (pengeluaran)'))
        <li class="treeview {{ (Request::segment(2) == 'other-payment' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-minus-circle"></i><span> Pengeluaran (Biaya Lain)</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('biaya_lain.tambah'))
                <li class="{{ Request::segment(2) == 'other-payment' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/other-payment/create') }}"><i class="fa fa-circle-o"></i> Tambah Biaya Lain</a></li>
              @endif
              @if(canMenu('biaya_lain.daftar'))
                <li class="{{ Request::segment(2) == 'other-payment' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/other-payment/' . date('Y-m-d') . '/' . date('Y-m-d') . '/20') }}"><i class="fa fa-circle-o"></i> Daftar Biaya Lain</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Delivery Fee'))
        <li class="treeview {{ (Request::segment(2) == 'delivery-fee' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-car"></i><span> Delivery Fee</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('delivery_fee.tambah'))
                <li class="{{ Request::segment(2) == 'delivery-fee' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/delivery-fee/create') }}"><i class="fa fa-circle-o"></i> Tambah Delivery Fee</a></li>
              @endif
              @if(canMenu('delivery_fee.daftar'))
                <li class="{{ Request::segment(2) == 'delivery-fee' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/delivery-fee/15') }}"><i class="fa fa-circle-o"></i> Daftar Delivery Fee</a></li>
              @endif
          </ul>
        </li>
      @endif
      @php
        $kunciLaporanToko = ['laporan.pemilik', 'laporan.perbandingan_toko', 'laporan.penjualan', 'laporan.perputaran', 'laporan.reorder', 'laporan.efisiensi_belanja', 'laporan.sering_hilang'];
        $adaLaporanToko = collect($kunciLaporanToko)->contains(fn ($k) => canMenu($k));
        $adaLaporan = $adaLaporanToko || collect(['Laporan Financial', 'Akun', 'Grafik Penjualan'])->contains(fn ($i) => canInduk($i));
      @endphp
      @if($adaLaporan)
        <li class="header">LAPORAN</li>
      @endif
      @if($adaLaporanToko)
        <li class="treeview {{ Request::is('admin/reports/owner*', 'admin/reports/perbandingan-toko*', 'admin/reports/sales*', 'admin/reports/movement*', 'admin/reports/reorder*', 'admin/reports/purchase-efficiency*', 'admin/reports/lost-goods*') ? 'active' : '' }}">
          <a href="#">
            <i class="fa fa-dashboard"></i><span> Laporan Toko</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
          @if(canMenu('laporan.pemilik'))
              <li class="{{ Request::is('admin/reports/owner*') ? 'active' : '' }}"><a href="{{ route('admin.reports.owner') }}"><i class="fa fa-dashboard"></i> Ringkasan Pemilik</a></li>
          @endif
          @if(canMenu('laporan.perbandingan_toko') && \App\Services\SemuaToko::tampil())
              <li class="{{ Request::is('admin/reports/perbandingan-toko*') ? 'active' : '' }}"><a href="{{ route('admin.reports.perbandingan-toko') }}"><i class="fa fa-columns"></i> Perbandingan Toko</a></li>
          @endif
          @if(canMenu('laporan.penjualan'))
              <li class="{{ Request::is('admin/reports/sales*') ? 'active' : '' }}"><a href="{{ route('admin.reports.sales') }}"><i class="fa fa-shopping-cart"></i> Laporan Penjualan</a></li>
          @endif
          @if(canMenu('laporan.perputaran'))
              <li class="{{ Request::is('admin/reports/movement*') ? 'active' : '' }}"><a href="{{ route('admin.reports.movement') }}"><i class="fa fa-refresh"></i> Perputaran Barang</a></li>
          @endif
          @if(canMenu('laporan.reorder'))
              <li class="{{ Request::is('admin/reports/reorder*') ? 'active' : '' }}"><a href="{{ route('admin.reports.reorder') }}"><i class="fa fa-truck"></i> Rekomendasi Reorder</a></li>
          @endif
          @if(canMenu('laporan.efisiensi_belanja'))
              <li class="{{ Request::is('admin/reports/purchase-efficiency*') ? 'active' : '' }}"><a href="{{ route('admin.reports.purchase-efficiency') }}"><i class="fa fa-balance-scale"></i> Efisiensi Belanja</a></li>
          @endif
          @if(canMenu('laporan.sering_hilang'))
              <li class="{{ Request::is('admin/reports/lost-goods*') ? 'active' : '' }}"><a href="{{ route('admin.reports.lost-goods') }}"><i class="fa fa-line-chart"></i> Barang Sering Hilang</a></li>
          @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Laporan Financial'))
        <li class="treeview {{ (Request::segment(2) == 'scale' || Request::segment(2) == 'scaleLedger' || Request::segment(2) == 'journal' || Request::is('admin/reports/financial*', 'admin/mutasi-bank*')) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-balance-scale"></i><span> Laporan Keuangan</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
            @if(canMenu('laporan.jurnal'))
              <li><a href="{{ url('/' . $role . '/journal/all/all/' . date('Y-m-d') . '/' . date('Y-m-d') . '/id/asc/15') }}"><i class="fa fa-calculator"></i> Jurnal</a></li>
            @endif
            @if(canMenu('laporan.keuangan'))
              <li class="{{ Request::is('admin/reports/financial*') ? 'active' : '' }}"><a href="{{ route('admin.reports.financial') }}"><i class="fa fa-calculator"></i> Laba Rugi, Neraca Bulanan &amp; Kas</a></li>
            @endif
            @if(canMenu('laporan.neraca'))
              <li class="{{ Request::segment(2) == 'scale' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/scale/2020-01-01/' . date('Y-m-d')) }}"><i class="fa fa-circle-o"></i> Detail Neraca</a></li>
            @endif
            @if(canMenu('laporan.ledger'))
              <li class="{{ Request::segment(2) == 'scaleLedger' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/scaleLedger/2020-01-01/' . date('Y-m-d')) }}"><i class="fa fa-circle-o"></i> Grafik Ledger Neraca</a></li>
            @endif
            @if(canMenu('keuangan.mutasi_bank'))
              <li class="{{ Request::is('admin/mutasi-bank*') ? 'active' : '' }}"><a href="{{ route('admin.mutasi-bank') }}"><i class="fa fa-university"></i> Mutasi Bank</a></li>
            @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Grafik Penjualan'))
        <li class="treeview {{ (Request::segment(2) == 'salesGraph' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-bar-chart"></i><span> Grafik Penjualan</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('grafik.bulan'))
                <li class="{{ Request::segment(2) == 'salesGraph' && Request::segment(3) == 'month' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/salesGraph/month/2020-01-01/' . date('Y-m-d')) }}"><i class="fa fa-circle-o"></i> Per Bulan</a></li>
              @endif
              @if(canMenu('grafik.kategori'))
                <li class="{{ Request::segment(2) == 'salesGraph' && Request::segment(3) == 'category' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/salesGraph/category/2020-01-01/' . date('Y-m-d')) }}"><i class="fa fa-circle-o"></i> Per Kategori</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Akun'))
        <li class="treeview {{ (Request::segment(2) == 'account' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-book"></i><span> Akun</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('akun.tambah'))
                <li class="{{ Request::segment(2) == 'account' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/account/create') }}"><i class="fa fa-circle-o"></i> Tambah Akun</a></li>
              @endif
              @if(canMenu('akun.daftar'))
                <li class="{{ Request::segment(2) == 'account' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/account/15') }}"><i class="fa fa-circle-o"></i> Daftar Akun</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(collect(['Kategori & Jenis', 'Brand', 'Distributor', 'Satuan', 'Voucher'])->contains(fn ($i) => canInduk($i)))
        <li class="header">DATA MASTER</li>
      @endif
      @if(canInduk('Kategori & Jenis'))
        @php $segKategori = Request::segment(2); $segKategori3 = Request::segment(3); @endphp
        <li class="treeview {{ in_array($segKategori, ['category', 'type']) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-sitemap"></i><span> Kategori &amp; Jenis</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('kategori.rangkuman'))
                <li class="{{ $segKategori == 'category' && $segKategori3 == 'rangkuman' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/category/rangkuman') }}"><i class="fa fa-pie-chart"></i> Rangkuman Kategori</a></li>
              @endif
              @if(canMenu('kategori.daftar'))
                <li class="{{ $segKategori == 'category' && !in_array($segKategori3, ['create', 'rangkuman']) ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/category/15') }}"><i class="fa fa-circle-o"></i> Daftar Kategori</a></li>
              @endif
              @if(canMenu('kategori.tambah'))
                <li class="{{ $segKategori == 'category' && $segKategori3 == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/category/create') }}"><i class="fa fa-circle-o"></i> Tambah Kategori</a></li>
              @endif
              @if(canMenu('jenis.daftar'))
                <li class="{{ $segKategori == 'type' && $segKategori3 != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/type/name/asc/30') }}"><i class="fa fa-circle-o"></i> Daftar Jenis Barang</a></li>
              @endif
              @if(canMenu('jenis.tambah'))
                <li class="{{ $segKategori == 'type' && $segKategori3 == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/type/create') }}"><i class="fa fa-circle-o"></i> Tambah Jenis Barang</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Brand'))
        <li class="treeview {{ (Request::segment(2) == 'brand' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-html5"></i><span> Brand</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('brand.tambah'))
                <li class="{{ Request::segment(2) == 'brand' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/brand/create') }}"><i class="fa fa-circle-o"></i> Tambah Brand</a></li>
              @endif
              @if(canMenu('brand.daftar'))
                <li class="{{ Request::segment(2) == 'brand' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/brand/15') }}"><i class="fa fa-circle-o"></i> Daftar Brand</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Distributor'))
        <li class="treeview {{ (Request::segment(2) == 'distributor' ) ? 'active' : ''  }}">
          <a href="#">
              <i class="fa fa-truck"></i><span> Distributor</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('distributor.tambah'))
                <li class="{{ Request::segment(2) == 'distributor' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/distributor/create') }}"><i class="fa fa-circle-o"></i> Tambah Distributor</a></li>
              @endif
              @if(canMenu('distributor.daftar'))
                <li class="{{ Request::segment(2) == 'distributor' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/distributor/total_aset/desc/20') }}"><i class="fa fa-circle-o"></i> Daftar Distributor</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Satuan'))
        <li class="treeview {{ Request::segment(2) == 'unit' ? 'active' : ''  }}">
          <a href="#">
            <i class="fa fa-shopping-basket"></i><span> Satuan</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('satuan.tambah'))
                <li class="{{ Request::segment(2) == 'unit' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/unit/create') }}"><i class="fa fa-circle-o"></i> Tambah Satuan</a></li>
              @endif
              @if(canMenu('satuan.daftar'))
                <li class="{{ Request::segment(2) == 'unit' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/unit/all') }}"><i class="fa fa-circle-o"></i> Daftar Satuan</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(canInduk('Voucher'))
        <li class="treeview {{ Request::segment(2) == 'voucher' ? 'active' : ''  }}">
          <a href="#">
            <i class="fa fa-money"></i><span> Voucher</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
              @if(canMenu('voucher.tambah'))
                <li class="{{ Request::segment(2) == 'voucher' && Request::segment(3) == 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/voucher/create') }}"><i class="fa fa-circle-o"></i> Tambah Voucher</a></li>
              @endif
              @if(canMenu('voucher.daftar'))
                <li class="{{ Request::segment(2) == 'voucher' && Request::segment(3) != 'create' ? 'active' : ''  }}"><a href="{{ url('/' . $role . '/voucher/all') }}"><i class="fa fa-circle-o"></i> Daftar Voucher</a></li>
              @endif
          </ul>
        </li>
      @endif
      @if(isSuperadmin())
        <li class="header">PENGATURAN</li>
        <li class="{{ Request::is('admin/pegawai*') ? 'active' : '' }}"><a href="{{ route('admin.pegawai.index') }}"><i class="fa fa-users"></i> Pegawai</a></li>
        <li class="{{ Request::is('admin/absensi*') ? 'active' : '' }}"><a href="{{ route('admin.absensi.index') }}"><i class="fa fa-clock-o"></i> Absensi Pegawai</a></li>
        <li class="{{ Request::is('admin/akun-admin*') ? 'active' : '' }}"><a href="{{ route('admin.akun-admin.index') }}"><i class="fa fa-user-secret"></i> Akun Admin</a></li>
        <li class="{{ Request::is('admin/hak-akses*') ? 'active' : '' }}"><a href="{{ route('admin.menu-akses.index') }}"><i class="fa fa-lock"></i> Hak Akses Menu</a></li>
        <li class="{{ Request::is('admin/kasir-hp*') ? 'active' : '' }}"><a href="{{ route('admin.kasir-hp.index') }}"><i class="fa fa-mobile"></i> Kasir HP</a></li>
        <li class="{{ Request::is('admin/pengaturan-ai*') ? 'active' : '' }}"><a href="{{ route('admin.pengaturan-ai.index') }}"><i class="fa fa-magic"></i> Pengaturan AI</a></li>
        <li class="{{ Request::is('admin/warna-toko*') ? 'active' : '' }}"><a href="{{ route('admin.warna-toko.index') }}"><i class="fa fa-building"></i> Data Toko</a></li>
      @endif

      {{-- Alat yang dipakai sekali saat migrasi / penataan awal. Disembunyikan dalam satu grup tertutup. --}}
      @php
        $adaMigrasi = isSuperadmin() || canMenu('kategori.penataan') || canMenu('barang.ganti_nama');
        $migrasiAktif = Request::is('admin/stok-toko*', 'admin/harga-toko*', 'admin/pencocokan-barang*', 'admin/pemindahan-toko*', 'admin/penataan-kategori*')
            || (Request::segment(2) == 'good' && Request::segment(3) == 'changeNameImport');
      @endphp
      @if($adaMigrasi)
        <li class="header">JARANG DIPAKAI</li>
        <li class="treeview menu-migrasi {{ $migrasiAktif ? 'active' : '' }}">
          <a href="#">
            <i class="fa fa-wrench"></i><span> Alat Migrasi &amp; Penataan</span>
            <span class="pull-right-container">
              <i class="fa fa-angle-left pull-right"></i>
            </span>
          </a>
          <ul class="treeview-menu">
            @if(isSuperadmin())
              <li class="{{ Request::is('admin/pencocokan-barang*') ? 'active' : '' }}"><a href="{{ route('admin.pencocokan-barang.index') }}"><i class="fa fa-random"></i> Pencocokan Barang</a></li>
              <li class="{{ Request::is('admin/pemindahan-toko*') ? 'active' : '' }}"><a href="{{ route('admin.pemindahan-toko.index') }}"><i class="fa fa-truck"></i> Pemindahan Toko</a></li>
              <li class="{{ Request::is('admin/stok-toko*') ? 'active' : '' }}"><a href="{{ route('admin.stok-toko.index') }}"><i class="fa fa-cubes"></i> Stok Toko</a></li>
              <li class="{{ Request::is('admin/harga-toko*') ? 'active' : '' }}"><a href="{{ route('admin.harga-toko.index') }}"><i class="fa fa-tags"></i> Harga Toko</a></li>
            @endif
            @if(canMenu('kategori.penataan'))
              <li class="{{ Request::is('admin/penataan-kategori*') ? 'active' : '' }}"><a href="{{ url('/admin/penataan-kategori') }}"><i class="fa fa-sitemap"></i> Penataan Kategori</a></li>
            @endif
            @if(canMenu('barang.ganti_nama'))
              <li class="{{ Request::segment(2) == 'good' && Request::segment(3) == 'changeNameImport' ? 'active' : '' }}"><a href="{{ url('/' . $role . '/good/changeNameImport') }}"><i class="fa fa-pencil"></i> Ganti Nama Barang (Import)</a></li>
            @endif
          </ul>
        </li>
      @endif
    </ul>
  </section>
</aside>
