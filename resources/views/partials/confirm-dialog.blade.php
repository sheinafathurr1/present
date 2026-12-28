{{--
    Dialog konfirmasi pengganti kotak bawaan browser ("sd.caatis.click says …").
    Dipakai oleh form[data-confirm] dan window.presensiConfirm() di public/js/app.js:
      data-confirm="Judul pertanyaan?"  data-confirm-text="Penjelasan singkat."
      data-confirm-ok="Label tombol"    data-confirm-tone="danger|warning"
--}}
<dialog class="confirm" closedby="any" aria-labelledby="konfirmasi-judul" aria-describedby="konfirmasi-teks" data-confirm-dialog data-tone="danger">
    <form method="dialog" class="confirm__body">
        <span class="confirm__icon" aria-hidden="true">
            <span class="confirm__icon-danger"><x-icon name="trash" :size="24" /></span>
            <span class="confirm__icon-warning"><x-icon name="alert" :size="24" /></span>
        </span>
        <h1 id="konfirmasi-judul" class="confirm__title" data-confirm-title>Lanjutkan?</h1>
        <p id="konfirmasi-teks" class="confirm__text" data-confirm-text></p>
        <div class="confirm__actions">
            {{-- Fokus awal di tombol aman, agar Enter tidak langsung menghapus. --}}
            <button type="submit" value="batal" class="btn btn--secondary" data-confirm-cancel autofocus>Batal</button>
            <button type="submit" value="ya" class="btn btn--danger" data-confirm-ok>Ya, lanjutkan</button>
        </div>
    </form>
</dialog>
