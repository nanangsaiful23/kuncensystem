{{-- Satu menu di sidebar ($menu dari App\Services\MenuSidebar::untuk). --}}
<li class="{{ ! empty($menu['aktif']) ? 'active' : '' }}">
  <a href="{{ $menu['url'] }}" @if($menu['tabBaru']) target="_blank" @endif>
    <i class="fa {{ $menu['ikon'] }}"></i> <span>{{ $menu['label'] }}</span>
    @if($menu['lencana'])
      <span class="pull-right-container"><span class="label label-warning pull-right" title="{{ $menu['ketLencana'] }}">{{ $menu['lencana'] }}</span></span>
    @endif
  </a>
</li>
