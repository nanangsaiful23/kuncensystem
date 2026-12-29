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

  /* Nama menu yang dua baris: baris kedua sejajar dengan teks, bukan di bawah ikon */
  .treeview-menu > li > a { padding-left: 35px; text-indent: -20px; }
  .treeview-menu > li > a .fa, .treeview-menu > li > a .pull-right-container { text-indent: 0; }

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

{{-- Isi sidebar: App\Services\MenuSidebar. Akses menu per role: config/menu_akses.php + halaman Hak Akses Menu (canMenu). --}}
<aside class="main-sidebar" style="border-right: 0.5px; border: solid #DDDDDD;">
  <section class="sidebar" id="side-menu">
    <ul class="sidebar-menu" data-widget="tree">
      @foreach(\App\Services\MenuSidebar::untuk($role) as $bagian)
        <li class="header">{{ $bagian['judul'] }}</li>
        @if($loop->first && \App\Services\MenuAkses::lihatSebagai())
          <li style="background:#fff3cd; padding:8px 12px; font-size:12px; white-space:normal">
            Melihat sebagai <b>{{ \App\Services\MenuAkses::roles()[\App\Services\MenuAkses::lihatSebagai()] }}</b>.
            <a href="{{ route('admin.menu-akses.lihat-sebagai', 'selesai') }}" style="display:inline; padding:0; color:#0056b3; text-decoration:underline">Kembali ke superadmin</a>
          </li>
        @endif
        @foreach($bagian['isi'] as $baris)
          @if(isset($baris['anak']))
            <li class="treeview {{ $baris['kelas'] ?? '' }} {{ ! empty($baris['aktif']) ? 'active' : '' }}">
              <a href="#">
                <i class="fa {{ $baris['ikon'] }}"></i> <span>{{ $baris['label'] }}</span>
                <span class="pull-right-container"><i class="fa fa-angle-left pull-right"></i></span>
              </a>
              <ul class="treeview-menu">
                @foreach($baris['anak'] as $menu)
                  @include('layout.sidebar-menu', ['menu' => $menu])
                @endforeach
              </ul>
            </li>
          @else
            @include('layout.sidebar-menu', ['menu' => $baris])
          @endif
        @endforeach
      @endforeach
    </ul>
  </section>
</aside>
