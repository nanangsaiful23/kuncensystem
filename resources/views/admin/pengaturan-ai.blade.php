@extends('layout.user', ['role' => 'admin', 'title' => 'Pengaturan AI', 'default' => ['page_name' => 'Pengaturan AI']])

@section('content')
<style>
  .ai-wrap { padding: 15px; max-width: 980px; }
  .ai-card { background: #fff; border: 1px solid #ddd; border-radius: 6px; padding: 15px; margin-bottom: 15px; }
  .ai-card h4 { margin-top: 0; }
  .ai-row { display: flex; gap: 12px; flex-wrap: wrap; }
  .ai-row > .form-group { flex: 1 1 260px; }
  .ai-muted { color: #888; font-size: 12px; }
  .ai-status { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 12px; font-weight: 600; }
  .ai-status.ok { background: #dcfce7; color: #166534; }
  .ai-status.belum { background: #fef3c7; color: #92400e; }
  .ai-table { width: 100%; border-collapse: collapse; font-size: 13px; }
  .ai-table th, .ai-table td { padding: 6px 8px; border-bottom: 1px solid #eee; text-align: left; vertical-align: top; }
  .ai-table td.num, .ai-table th.num { text-align: right; }
  .ai-gagal { color: #b91c1c; }
  #model-list { max-height: 220px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 4px; display: none; margin-top: 6px; }
  #model-list a { display: block; padding: 5px 10px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
  #model-list a:hover { background: #eff6ff; text-decoration: none; }
</style>

<div class="content-wrapper">
<div class="ai-wrap">
  <h3 style="margin-top:0">Pengaturan AI</h3>
  <p>
    AI dipakai untuk <b>membaca foto nota distributor</b> di Tambah Loading Barang (tombol "Isi dari Foto Nota").
    AI hanya membaca isi nota; pencocokan ke barang tetap lewat alias distributor, dan form tetap dicek lalu disimpan oleh admin.
    Foto nota <b>tidak disimpan</b> di server.
  </p>

  @if(session('ai_ok'))
    <div class="alert alert-success">{{ session('ai_ok') }}</div>
  @endif
  @if(session('ai_error'))
    <div class="alert alert-danger">{{ session('ai_error') }}</div>
  @endif
  @if($errors->any())
    <div class="alert alert-danger">{{ implode(' ', $errors->all()) }}</div>
  @endif
  @if(! $tabelAda)
    <div class="alert alert-warning">
      Tabel <code>ai_settings</code> belum ada dan gagal dibuat otomatis (akun database mungkin tidak boleh membuat tabel).
      Jalankan sekali file <code>docs/sql/2026-12-03-pengaturan-ai.sql</code> di phpMyAdmin.
    </div>
  @endif

  <div class="ai-card">
    Status:
    @if($siap)
      <span class="ai-status ok">Siap dipakai</span>
      {{ $aktif->labelPenyedia() }} · model <code>{{ $aktif->model }}</code>
    @else
      <span class="ai-status belum">Belum aktif</span>
      <span class="ai-muted">Isi API key, pilih model, centang "Pakai penyedia ini", lalu Simpan.</span>
    @endif
  </div>

  <form method="POST" action="{{ route('admin.pengaturan-ai.update') }}" class="ai-card" autocomplete="off">
    {{ csrf_field() }}
    <h4>Penyedia</h4>
    <div class="ai-row">
      <div class="form-group">
        <label>Penyedia AI</label>
        <select name="provider" id="ai-provider" class="form-control">
          @foreach(\App\Models\AiSetting::PENYEDIA as $key => $p)
            <option value="{{ $key }}" @selected($setting->provider === $key) @disabled(! $p['siap'])>
              {{ $p['label'] }}{{ $p['siap'] ? '' : ' — menyusul' }}
            </option>
          @endforeach
        </select>
        <span class="ai-muted">Key tiap penyedia disimpan terpisah, jadi bisa berganti tanpa mengetik ulang.</span>
      </div>
      <div class="form-group">
        <label>API key</label>
        <input type="password" name="api_key" id="ai-key" class="form-control" autocomplete="new-password"
               placeholder="{{ $setting->kunciTersamar() ? 'Tersimpan: ' . $setting->kunciTersamar() . ' (kosongkan = tetap)' : 'Tempel API key di sini' }}">
        @if($setting->adaKunciRusak())
          <span class="ai-gagal" style="font-size:12px">Key tersimpan tidak bisa dibuka (APP_KEY berganti). Isi ulang.</span>
        @elseif($setting->provider === 'gemini')
          <span class="ai-muted">Buat key di Google AI Studio (menu "Get API key"). Disimpan terenkripsi.</span>
        @endif
        @if($setting->kunciTersamar())
          <div class="checkbox" style="margin:4px 0 0"><label><input type="checkbox" name="hapus_key" value="1"> hapus key tersimpan</label></div>
        @endif
      </div>
    </div>

    <div class="ai-row">
      <div class="form-group">
        <label>Model utama</label>
        <div class="input-group">
          <input type="text" name="model" id="ai-model" class="form-control" value="{{ old('model', $setting->model) }}" placeholder="mis. gemini-3.5-flash-lite">
          <span class="input-group-btn">
            <button type="button" class="btn btn-default" id="ai-ambil-model"><i class="fa fa-list"></i> Ambil daftar model</button>
          </span>
        </div>
        <span class="ai-muted">Tombol ini sekaligus tes koneksi & key. Untuk nota, model <b>flash-lite</b> biasanya sudah akurat, paling cepat & murah.</span>
        <div id="ai-model-pesan" class="ai-muted" style="margin-top:4px"></div>
        <div id="model-list"></div>
      </div>
      <div class="form-group">
        <label>Model cadangan <span class="ai-muted">(opsional)</span></label>
        <input type="text" name="fallback_model" id="ai-cadangan" class="form-control" value="{{ old('fallback_model', $setting->fallback_model) }}" placeholder="mis. model flash lain">
        <span class="ai-muted">Dipakai otomatis kalau model utama sedang ramai (503) atau terlalu lama. Pilih dari daftar model, lalu klik "jadikan cadangan".</span>
      </div>
    </div>

    <div class="ai-row">
      <div class="form-group">
        <label>Tingkat berpikir</label>
        <select name="thinking" class="form-control">
          @foreach(\App\Models\AiSetting::BERPIKIR as $k => $label)
            <option value="{{ $k }}" @selected(old('thinking', $setting->thinking ?: \App\Models\AiSetting::BERPIKIR_BAWAAN) === $k)>{{ $label }}</option>
          @endforeach
        </select>
        <span class="ai-muted">Membaca nota tidak perlu "berpikir" lama. Makin rendah makin cepat & murah; naikkan hanya kalau hasilnya sering salah.</span>
      </div>
      <div class="form-group" style="flex:0 1 200px">
        <label>Batas waktu per percobaan (detik)</label>
        <input type="number" name="timeout" class="form-control" min="15" max="300" value="{{ old('timeout', $setting->timeout ?: \App\Models\AiSetting::TIMEOUT_BAWAAN) }}">
        <span class="ai-muted">Disarankan 45–60. Nota biasa terbaca dalam beberapa detik; kalau lama, biasanya model sedang ramai, jadi lebih baik cepat pindah ke model cadangan.</span>
      </div>
    </div>

    <div class="form-group">
      <a href="#" onclick="$('#ai-lanjutan').toggle();return false;" class="ai-muted"><i class="fa fa-cog"></i> Lanjutan</a>
      <div id="ai-lanjutan" style="{{ $setting->base_url ? '' : 'display:none;' }}margin-top:6px">
        <label>Base URL (kosongkan untuk alamat resmi)</label>
        <input type="text" name="base_url" id="ai-base-url" class="form-control" value="{{ old('base_url', $setting->base_url) }}"
               placeholder="{{ $setting->provider === 'gemini' ? \App\Services\Ai\GeminiAi::BASE_URL : '' }}">
      </div>
    </div>

    <div class="checkbox">
      <label><input type="checkbox" name="is_active" value="1" @checked($setting->is_active || ! $aktif)> <b>Pakai penyedia ini</b> untuk fitur AI</label>
    </div>
    <button type="submit" class="btn btn-primary" @disabled(! $tabelAda)><i class="fa fa-save"></i> Simpan</button>
  </form>

  @if($tabelAda)
  <div class="ai-card">
    <h4>Pemakaian 30 hari terakhir</h4>
    @if($ringkasan->isEmpty())
      <p class="ai-muted">Belum ada pemakaian.</p>
    @else
      <table class="ai-table">
        <thead><tr><th>Penyedia / model</th><th class="num">Panggilan</th><th class="num">Berhasil</th><th class="num">Token masuk</th><th class="num">Token keluar</th><th class="num">Rata-rata token / nota</th><th class="num">Rata-rata detik</th></tr></thead>
        <tbody>
          @foreach($ringkasan as $r)
            <tr>
              <td>{{ \App\Models\AiSetting::PENYEDIA[$r->provider]['label'] ?? $r->provider }}<br><code>{{ $r->model }}</code></td>
              <td class="num">{{ number_format($r->panggilan, 0, ',', '.') }}</td>
              <td class="num">{{ number_format($r->berhasil, 0, ',', '.') }}</td>
              <td class="num">{{ number_format($r->token_masuk, 0, ',', '.') }}</td>
              <td class="num">{{ number_format($r->token_keluar, 0, ',', '.') }}</td>
              <td class="num">{{ $r->rata_token !== null ? number_format($r->rata_token, 0, ',', '.') : '-' }}</td>
              <td class="num">{{ $r->rata_detik ?? '-' }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
      <p class="ai-muted" style="margin-top:6px">Biaya = token × tarif model di paket API Anda. Token keluar termasuk token "berpikir" model.</p>
    @endif

    <h4 style="margin-top:15px">30 panggilan terakhir</h4>
    @if($logs->isEmpty())
      <p class="ai-muted">Belum ada.</p>
    @else
      <table class="ai-table">
        <thead><tr><th>Waktu</th><th>Oleh</th><th>Model</th><th class="num">Foto</th><th class="num">Token</th><th class="num">Detik</th><th>Hasil</th></tr></thead>
        <tbody>
          @foreach($logs as $l)
            <tr>
              <td>{{ $l->created_at ? $l->created_at->format('d-m-Y H:i') : '' }}</td>
              <td>{{ $l->admin->name ?? '-' }}</td>
              <td><code>{{ $l->model }}</code></td>
              <td class="num">{{ $l->images }}</td>
              <td class="num">{{ $l->total_tokens !== null ? number_format($l->total_tokens, 0, ',', '.') : '-' }}</td>
              <td class="num">{{ number_format($l->duration_ms / 1000, 1, ',', '.') }}</td>
              <td>@if($l->status === 'ok') <span style="color:#166534">berhasil</span> @else <span class="ai-gagal">{{ $l->error }}</span> @endif</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
  </div>
  @endif
</div>
</div>
@endsection

@section('js-addon')
<script>
$(function(){
  $('#ai-provider').on('change', function(){
    window.location = "{{ route('admin.pengaturan-ai.index') }}?provider=" + encodeURIComponent(this.value);
  });

  $('#ai-ambil-model').on('click', function(){
    var $btn = $(this), $pesan = $('#ai-model-pesan'), $list = $('#model-list');
    $btn.prop('disabled', true).find('i').attr('class', 'fa fa-spinner fa-spin');
    $pesan.removeClass('ai-gagal').text('Menghubungi penyedia...');
    $list.hide().empty();
    $.ajax({
      url: "{{ route('admin.pengaturan-ai.models') }}", method: 'POST',
      data: { _token: "{{ csrf_token() }}", provider: $('#ai-provider').val(), api_key: $('#ai-key').val(), base_url: $('#ai-base-url').val() }
    }).done(function(res){
      var m = res.models || [];
      $pesan.text(m.length ? 'Terhubung. ' + m.length + ' model bisa dipakai; klik untuk memilih.' : 'Terhubung, tapi tidak ada model yang bisa dipakai.');
      $.each(m, function(_, x){
        $('<a href="#">').text(x.label).attr('data-id', x.id)
          .append($('<span class="pull-right ai-muted" style="margin-left:8px">').append($('<u class="ai-cadangan">').text('jadikan cadangan')))
          .appendTo($list);
      });
      if (m.length) $list.show();
    }).fail(function(xhr){
      var msg = (xhr.responseJSON && (xhr.responseJSON.message || '')) || ('Gagal (' + xhr.status + ')');
      $pesan.addClass('ai-gagal').text(msg);
    }).always(function(){
      $btn.prop('disabled', false).find('i').attr('class', 'fa fa-list');
    });
  });

  $('#model-list').on('click', 'a', function(e){
    e.preventDefault();
    if ($(e.target).hasClass('ai-cadangan')) {
      $('#ai-cadangan').val($(this).data('id'));
      $('#ai-model-pesan').text('Model cadangan: ' + $(this).data('id') + '. Jangan lupa Simpan.');
      return;
    }
    $('#ai-model').val($(this).data('id'));
    $('#model-list').hide();
    $('#ai-model-pesan').text('Model dipilih: ' + $(this).data('id') + '. Jangan lupa Simpan.');
  });
});
</script>
@endsection
