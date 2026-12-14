@if($t->status === 'dikirim')
  <span class="ts-badge ts-dikirim">{{ (int) $t->to_store_id === $toko ? 'Menunggu diterima' : 'Dikirim' }}</span>
@elseif($t->status === 'diterima')
  <span class="ts-badge ts-diterima">Diterima</span>
@else
  <span class="ts-badge ts-batal">Batal</span>
@endif
