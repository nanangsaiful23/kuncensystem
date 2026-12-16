{{-- Pindah laci ke kasir lain (kasir berganti), khusus superadmin. $tkBuka = tanggal belum ditutup kasir. --}}
@php
  $tkPindahan = $tk['pindahan'] ?? collect();
  $tkBolehUbah = ($tk['bolehPindah'] ?? false) && $tkBuka;
@endphp
@if($tkPindahan->isNotEmpty() || $tkBolehUbah)
  <details class="tk-pindah" @if($tkPindahan->isNotEmpty() || $errors->has('pindah_laci')) open @endif style="margin:0 0 14px; border:1px solid #c9dbe9; border-radius:6px; padding:10px 12px; background:#f4f9fd">
    <summary style="cursor:pointer"><b>Pindah laci</b>
      <span class="tk-muted">&middot; kasir berganti, laci fisiknya tetap: sisa kemarin dan uang masuk/keluar laci lama dihitung di kasir baru</span></summary>

    @if($tkPindahan->isNotEmpty())
      <table class="table table-condensed" style="margin:8px 0 0; max-width:720px; background:#fff">
        <thead><tr><th>Laci asal</th><th>Dihitung di</th><th>Oleh</th>@if($tkBolehUbah)<th></th>@endif</tr></thead>
        <tbody>
          @foreach($tkPindahan as $m)
            <tr>
              <td>{{ \App\Services\TutupKasir::namaLaci($m->from_key) }}</td>
              <td>{{ \App\Services\TutupKasir::namaLaci($m->to_key) }}</td>
              <td>{{ $m->creatorName() }} <span class="tk-muted">{{ $m->created_at?->format('d/m H:i') }}</span></td>
              @if($tkBolehUbah)
                <td>
                  <form method="POST" action="{{ url('admin/cash-closing/move-drawer/' . $m->id . '/cancel') }}" style="margin:0"
                        onsubmit="return confirm('Batalkan pindah laci ini?')">
                    @csrf
                    <button type="submit" class="btn btn-default btn-xs btn-flat">Batal</button>
                  </form>
                </td>
              @endif
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif

    @if($tkBolehUbah)
      <form method="POST" action="{{ url('admin/cash-closing/move-drawer') }}" class="form-inline" style="margin-top:10px"
            onsubmit="return confirm('Pindahkan laci ini? Uangnya dihitung di kasir tujuan untuk tanggal ini.')">
        @csrf
        <input type="hidden" name="move_date" value="{{ $tk['tanggal'] }}">
        <label class="tk-muted" style="font-weight:normal">Laci</label>
        <select name="from_key" class="form-control" required>
          @foreach($tk['laci'] as $l)
            <option value="{{ $l['key'] }}" @selected(old('from_key') === $l['key'])>{{ $l['nama'] }}{{ $l['sisa'] ? ' (sisa ' . showRupiah($l['sisa']) . ')' : '' }}</option>
          @endforeach
        </select>
        <label class="tk-muted" style="font-weight:normal">pindah ke</label>
        <select name="to_key" class="form-control" required>
          <option value="">— pilih kasir —</option>
          @foreach($tk['pilihanLaci'] ?? [] as $k => $nama)
            <option value="{{ $k }}" @selected(old('to_key') === $k)>{{ $nama }}</option>
          @endforeach
        </select>
        <button type="submit" class="btn btn-primary btn-flat">Pindahkan</button>
      </form>
      <p class="tk-muted" style="margin:6px 0 0">Berlaku untuk tanggal {{ displayDate($tk['tanggal']) }} saja. Setelah tutup kasir,
         sisa laci tercatat di kasir tujuan, jadi besok otomatis ikut kasir itu.</p>
    @endif
  </details>
@endif
