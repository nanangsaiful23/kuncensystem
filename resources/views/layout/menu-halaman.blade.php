{{-- Tab dan tombol di atas halaman: @include('layout.menu-halaman', ['menu' => 'brand']).
     Isinya dari App\Services\MenuSidebar, hanya yang boleh dibuka akun ini. --}}
@php $mh = \App\Services\MenuSidebar::halaman($menu, $role ?? 'admin'); @endphp
@if($mh['tab'] || $mh['tombol'])
  <style>
    .mh-bar { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 12px; }
    .mh-tab { padding: 7px 14px; border: 1px solid #d5d5d5; border-radius: 4px; background: #fff; }
    .mh-tab:hover { background: #f1f1f1; }
    .mh-tab.aktif { font-weight: 600; background: {{ $mudaToko ?? '#89CFFD' }}; border-color: transparent; }
    .mh-tombol { margin-left: auto; display: flex; flex-wrap: wrap; gap: 6px; }
  </style>
  <div class="mh-bar">
    @foreach($mh['tab'] as $t)
      <a class="mh-tab {{ $t['aktif'] ? 'aktif' : '' }}" href="{{ $t['url'] }}">{{ $t['label'] }}</a>
    @endforeach
    @if($mh['tombol'])
      <div class="mh-tombol">
        @foreach($mh['tombol'] as $t)
          <a class="btn btn-primary" href="{{ $t['url'] }}"><i class="fa fa-plus"></i> {{ $t['label'] }}</a>
        @endforeach
      </div>
    @endif
  </div>
@endif
