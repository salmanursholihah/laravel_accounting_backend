{{-- Dialog Void (Tahap 7). Butuh: $voidUrl (alamat POST), $docLabel, $docNomor, $blockers (list dari DocumentDetailService::blockers). --}}
@php $terhalang = count($blockers) > 0; @endphp
<dialog id="dlg-void" class="dlg" aria-labelledby="dlg-void-judul">
    <form method="POST" action="{{ $voidUrl }}">
        @csrf
        <h3 id="dlg-void-judul" style="margin:0 0 .6rem">Batalkan {{ $docLabel }} {{ $docNomor }}?</h3>
        <p class="hint" style="margin-top:0">
            Dampak: jurnal pembalik dibuat, stok kembali ke nilai asal, dan dokumen sumber terkait kembali berstatus Open/Partial.
            Tanggal jurnal pembalik mengikuti tanggal dokumen bila periodenya terbuka, atau tanggal hari ini bila periodenya terkunci.
        </p>

        @if ($terhalang)
            <div class="alert alert-err" role="alert">
                <b>Tidak bisa dibatalkan:</b> masih ada dokumen turunan yang aktif. Void dokumen berikut lebih dulu.
                <ul style="margin:.4rem 0 0 1.1rem;padding:0">
                    @foreach ($blockers as $b)
                        <li>{{ $b['label'] }}
                            @if ($b['url'])<a href="{{ $b['url'] }}">{{ $b['nomor'] ?: '(belum bernomor)' }}</a>@else{{ $b['nomor'] ?: '(belum bernomor)' }}@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="field">
            <label class="label" for="void-alasan">Alasan <span aria-hidden="true">*</span></label>
            <textarea id="void-alasan" name="alasan" class="input" rows="3" maxlength="400" required @if ($terhalang) disabled @endif style="width:100%"></textarea>
        </div>
        <div class="actions" style="justify-content:flex-end">
            <button type="button" class="btn" data-tutup-dialog>Batal</button>
            <button type="submit" class="btn btn-danger" @if ($terhalang) disabled @endif>Void</button>
        </div>
    </form>
</dialog>
<script>
    (function () {
        var dlg = document.getElementById('dlg-void');
        if (!dlg) { return; }
        document.querySelectorAll('[data-buka-void]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
            });
        });
        dlg.querySelector('[data-tutup-dialog]').addEventListener('click', function () { dlg.close(); });
    })();
</script>
