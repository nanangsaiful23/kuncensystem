{{-- Detail loading: same layout as the create and edit pages (layout/good-loading/style) --}}
<?php
    $details = $good_loading->detailsWithDeleted();
    $isSupervisor = canMenu('info.harga_beli');
    // 12500.00 -> "12.500", 2.50 -> "2,5"
    $num = function ($v) {
        $s = number_format((float) $v, 2, ',', '.');
        return rtrim(rtrim($s, '0'), ',');
    };
    $type = $good_loading->type ?? 'normal';
    $parity = [];
    $logs = \App\Models\ActionLog::untuk('good_loading_id', $good_loading->id);
    if ($good_loading->payment == 'cash') {
        $paymentText = $good_loading->payment;
    } else {
        $pay = $good_loading->getPayment();
        $paymentText = $pay == null ? '-' : $pay->code . ' - ' . $pay->name;
    }
?>
<div class="content-wrapper">
  @include('layout' . '.error')

  <section class="content" style="padding:0">
  @include('layout.good-loading.style')

  <div class="loading-shell">

    <div class="search-bar">
        <h5 class="page-title">{{ $default['page_name'] }}
            <small>ID {{ $good_loading->id }} &middot; {{ optional($good_loading->distributor)->name }} &middot; {{ displayDate($good_loading->loading_date) }}</small>
        </h5>
        @if($type === 'internal')
            <span class="type-badge internal">Loading internal</span>
        @elseif($type === 'transaction-internal')
            <span class="type-badge transaction-internal">Loading &amp; transaksi internal</span>
        @endif
        <span class="kbd-hint">Klik barcode untuk riwayat loading barang &middot; baris merah = barang sudah dihapus</span>
    </div>

    <div class="loading-body">

        <div class="panel-table">
            <div class="panel-table-header">
                <h6><i class="fa fa-list-ul"></i> Daftar Barang</h6>
                <span class="badge-count">{{ $details->count() }} item &middot; qty {{ $num($details->sum('quantity')) }}</span>
            </div>
            <div class="panel-table-scroll">
                <table class="tbl-items">
                    <thead>
                        <tr>
                            <th class="col-no">#</th>
                            <th class="col-name">Nama Barang</th>
                            <th class="col-barcode">Barcode</th>
                            <th class="col-exp">Expired</th>
                            <th class="col-qty">Jml</th>
                            <th class="col-unit">Satuan</th>
                            <th class="col-qty">Jml Real</th>
                            @if($isSupervisor)
                                <th class="col-price">Harga Beli</th>
                                <th class="col-price">Total</th>
                            @endif
                            <th class="col-stock">Stok Sblm</th>
                            <th class="col-price">Harga Jual</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($details as $k => $detail)
                        <?php
                            $good = $detail->good;
                            $parity[$good->id] = $parity[$good->id] ?? (count($parity) % 2 ? 'even' : 'odd');
                            $unit = $detail->good_unit->unit;
                        ?>
                        <tr class="group-{{ $parity[$good->id] }}@if($good->deleted_at != null) row-deleted @endif">
                            <td class="col-no td-no">{{ $k + 1 }}</td>
                            <td class="col-name">
                                <div class="cell-txt">{{ $good->getFullName() }}
                                    @if($good->deleted_at != null)<small class="deleted-tag">barang dihapus</small>@endif
                                </div>
                            </td>
                            <td class="col-barcode">
                                <a class="cell-txt sm cell-link" href="{{ url($role . '/good/' . $good->id . '/loading/2023-01-01/' . date('Y-m-d') . '/10') }}" target="_blank">{{ $good->code }}</a>
                            </td>
                            <td class="col-exp"><div class="cell-txt sm">{{ $detail->expiry_date ?: '-' }}</div></td>
                            <td class="col-qty td-num"><div class="cell-txt">{{ $num($detail->quantity) }}</div></td>
                            <td class="col-unit"><div class="cell-txt">{{ $unit->name }}<small>{{ $unit->code }}</small></div></td>
                            <td class="col-qty td-num"><div class="cell-txt">{{ $num($detail->real_quantity) }}<small>{{ $unit->base }}</small></div></td>
                            @if($isSupervisor)
                                <td class="col-price td-num"><div class="cell-txt">{{ showRupiah($detail->price) }}</div></td>
                                <td class="col-price td-num"><div class="cell-txt">{{ showRupiah($detail->quantity * $detail->price) }}</div></td>
                            @endif
                            <td class="col-stock"><div class="cell-txt sm">{{ checkNull($detail->last_stock) }}</div></td>
                            <td class="col-price td-num">
                                <div class="cell-txt">{{ showRupiah($detail->selling_price) }}
                                    @if(canMenu('info.laba'))
                                        <?php $profit = roundMoney($detail->selling_price) - $detail->price; ?>
                                        <small class="{{ $profit > 0 ? 'profit-up' : 'profit-down' }}">Untung {{ showRupiah($profit) }} ({{ calculateProfit($detail->price, roundMoney($detail->selling_price)) }}%)</small>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel-sidebar">
            <div class="sidebar-card" style="flex:1;overflow-y:auto;">
                <p class="card-title"><i class="fa fa-file-text-o"></i> Detail Pembelian</p>
                <div class="field-row">
                    <label>PIC</label>
                    <div class="field-val">{{ optional($good_loading->actor())->name }}<small>{{ $good_loading->created_at }}</small></div>
                </div>
                <div class="field-row">
                    <label>Distributor</label>
                    <div class="field-val">{{ optional($good_loading->distributor)->name }}</div>
                </div>
                <div class="field-row">
                    <label>Tanggal Pembelian</label>
                    <div class="field-val">{{ displayDate($good_loading->loading_date) }}</div>
                </div>
                <div class="field-row">
                    <label>Jenis Pembayaran</label>
                    <div class="field-val">{{ $paymentText }}</div>
                </div>
                @if($good_loading->payment == '1111' && \App\Models\GoodLoading::punyaKolomLaci())
                <div class="field-row">
                    <label>Diambil dari laci/kasir</label>
                    <div class="field-val{{ $good_loading->cash_drawer ? '' : ' empty' }}">{{ $good_loading->cash_drawer ? \App\Services\TutupKasir::namaLaci($good_loading->cash_drawer) : 'Belum dipilih (ubah loading untuk memilih)' }}</div>
                </div>
                @endif
                <div class="field-row">
                    <label>PIC Check Barang</label>
                    <div class="field-val{{ $good_loading->checker ? '' : ' empty' }}">{{ $good_loading->checker ?: '-' }}</div>
                </div>
                <div class="field-row">
                    <label>Catatan</label>
                    <div class="field-val{{ $good_loading->note ? '' : ' empty' }}">{{ $good_loading->note ?: '-' }}</div>
                </div>
                @if($isSupervisor)
                <div class="total-price-display">
                    <div class="lbl">Total Harga</div>
                    <div class="val">{{ showRupiah($good_loading->total_item_price) }}</div>
                    @if($good_loading->potonganNota() > 0)
                        <div class="sub">Potongan nota {{ showRupiah($good_loading->potonganNota()) }}</div>
                    @endif
                </div>
                @endif

                <div class="detail-actions">
                    @if(canMenu('aksi.loading.edit'))
                        <a href="{{ url($role . '/good-loading/' . $good_loading->id . '/edit') }}" class="btn-submit edit"><i class="fa fa-pencil"></i> Ubah Loading</a>
                    @endif
                    <a href="{{ url($role . '/good-loading/' . $good_loading->id . '/print') }}" class="btn-submit secondary"><i class="fa fa-print"></i> Print</a>
                    @if(canMenu('barang.print_barcode'))
                        <a href="{{ url($role . '/good/printBarcode?loading=' . $good_loading->id) }}" target="_blank" class="btn-submit secondary"><i class="fa fa-barcode"></i> Cetak Barcode</a>
                    @endif
                </div>

                @if($logs->isNotEmpty())
                <div class="detail-log">
                    <p class="card-title"><i class="fa fa-history"></i> Riwayat Perubahan</p>
                    @foreach($logs as $log)
                        <div class="detail-log-item"><strong>{{ $log->teks() }}</strong>@if($log->note) &mdash; {{ $log->note }}@endif</div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>
    </div>
  </div>
  </section>
</div>
