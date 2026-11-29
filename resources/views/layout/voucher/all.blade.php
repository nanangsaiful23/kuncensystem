<div class="content-wrapper">

  @include('layout' . '.alert-message', ['type' => $default['type'], 'data' => $default['data'], 'color' => $default['color']])

  <section class="content">
    <div class="row">
      <div class="col-xs-12">
        <div class="box">
          <div class="box-header">
            <h3 class="box-title"> {{ $default['page_name'] }}</h3>
            <a href="{{ url($role . '/voucher/create') }}" class="btn btn-sm pull-right" style="background:#0F766E; color:white"><i class="fa fa-plus"></i> Tambah Voucher</a>
          </div>
          <div class="box-body" style="overflow-x:scroll; color: black !important">
            <table id="example1" class="table table-bordered table-striped">
              <thead>
              <tr>
                <th>Kode</th>
                <th>Nama</th>
                <th>Potongan</th>
                <th>Syarat</th>
                <th>Berlaku</th>
                <th class="center">Terpakai</th>
                <th>Status</th>
                <th class="center">Detail</th>
                <th class="center">Ubah</th>
                @if($role == 'admin')
                  <th class="center">Hapus</th>
                @endif
              </tr>
              </thead>
              <tbody id="table-good">
                @foreach($vouchers as $voucher)
                  <?php
                    $pakai = $used[strtoupper($voucher->code)] ?? 0;
                    $today = date('Y-m-d');
                    if (! $voucher->is_valid) {
                        [$status, $warna] = ['Nonaktif', '#94A3B8'];
                    } elseif ($voucher->end_period && $today > $voucher->end_period) {
                        [$status, $warna] = ['Berakhir', '#94A3B8'];
                    } elseif ($voucher->start_period && $today < $voucher->start_period) {
                        [$status, $warna] = ['Belum mulai', '#D97706'];
                    } elseif ($voucher->quota > 0 && $pakai >= $voucher->quota) {
                        [$status, $warna] = ['Kuota habis', '#DC2626'];
                    } else {
                        [$status, $warna] = ['Berlaku', '#059669'];
                    }
                  ?>
                  <tr>
                    <td><b>{{ $voucher->code }}</b></td>
                    <td>{{ $voucher->name }}</td>
                    <td>{{ $voucher->label() }}</td>
                    <td>{{ $voucher->rulesText() ?: '-' }}</td>
                    <td style="white-space:nowrap">{{ $voucher->start_period ? displayDate($voucher->start_period) : '-' }}<br>s/d {{ $voucher->end_period ? displayDate($voucher->end_period) : '-' }}</td>
                    <td class="center">{{ $pakai }}{{ $voucher->quota > 0 ? ' / ' . $voucher->quota : '' }}</td>
                    <td><span class="label" style="background: {{ $warna }}">{{ $status }}</span></td>
                    <td class="center"><a href="{{ url($role . '/voucher/' . $voucher->id . '/detail') }}"><i class="fa fa-hand-o-right tosca" aria-hidden="true"></i></a></td>
                    <td class="center"><a href="{{ url($role . '/voucher/' . $voucher->id . '/edit') }}"><i class="fa fa-file orange" aria-hidden="true"></i></a></td>
                    @if($role == 'admin')
                      <td class="center">
                        <button type="button" class="no-btn center" data-toggle="modal" data-target="#modal-danger-{{$voucher->id}}"><i class="fa fa-times" aria-hidden="true" style="color: red !important"></i></button>

                        @include('layout' . '.delete-modal', ['id' => $voucher->id, 'data' => $voucher->name, 'formName' => 'delete-form-' . $voucher->id])

                        <form id="delete-form-{{$voucher->id}}" action="{{ url($role . '/voucher/' . $voucher->id . '/delete') }}" method="POST" style="display: none;">
                          {{ csrf_field() }}
                          {{ method_field('DELETE') }}
                        </form>
                      </td>
                    @endif
                  </tr>
                @endforeach
                @if(count($vouchers) == 0)
                  <tr><td colspan="10" class="center">Belum ada voucher.</td></tr>
                @endif
              </tbody>
            </table>
            @if($pagination != 'all')
              {{ $vouchers->render() }}
            @endif
          </div>
        </div>
      </div>
    </div>
  </section>
</div>
