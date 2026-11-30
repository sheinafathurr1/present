/*
 * Halaman publik daftar hadir: jam berjalan & pembaruan otomatis tiap menit
 * (tanpa memuat ulang seluruh halaman, cocok untuk TV di ruang guru/lobi).
 */
(function () {
    'use strict';

    var board = document.querySelector('[data-board]');
    if (!board) return;

    var clock = document.querySelector('[data-clock]');
    // Jam mengikuti waktu server, walaupun jam/zona waktu perangkat tidak tepat.
    var offset = (Number(board.dataset.now) || Date.now()) - Date.now();
    var format = null;
    try {
        format = new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone: board.dataset.tz || undefined });
    } catch (e) { /* zona waktu tidak dikenal: pakai jam perangkat */ }

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function timeText(date) {
        if (format && format.formatToParts) {
            var parts = {};
            format.formatToParts(date).forEach(function (part) { parts[part.type] = part.value; });
            return parts.hour + '.' + parts.minute; // format jam Indonesia: 07.45
        }
        return pad(date.getHours()) + '.' + pad(date.getMinutes());
    }

    function tick() {
        if (clock) clock.textContent = timeText(new Date(Date.now() + offset));
    }
    tick();
    setInterval(tick, 5000);

    var every = (Number(board.dataset.refresh) || 60) * 1000;
    var last = Date.now();
    var busy = false;

    function refresh() {
        if (busy || !window.fetch || !window.DOMParser) return;
        busy = true;
        fetch(window.location.href, { cache: 'no-store', credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (response) {
                if (response.status === 404) { window.location.reload(); }
                if (!response.ok) throw new Error(String(response.status));
                return response.text();
            })
            .then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-board]');
                if (!fresh) throw new Error('isi kosong');
                // Sudah berganti hari: muat ulang seluruh halaman (tanggal & profil ikut baru).
                if (fresh.dataset.date !== board.dataset.date) { window.location.reload(); return; }
                // Ingat status lama tiap baris untuk menandai yang berubah.
                var before = {};
                board.querySelectorAll('[data-key]').forEach(function (row) { before[row.dataset.key] = row.dataset.status; });

                // Isinya HTML halaman ini sendiri dari server (nama dll. sudah di-escape oleh Blade);
                // skrip tidak pernah dijalankan lewat innerHTML.
                board.innerHTML = fresh.innerHTML;

                // Yang baru presensi/izin: capnya "dicapkan" dan barisnya disorot sebentar.
                board.querySelectorAll('[data-key]').forEach(function (row) {
                    var old = before[row.dataset.key];
                    if (old !== undefined && old !== row.dataset.status) {
                        row.classList.add('is-baru');
                        var stamp = row.querySelector('.cap');
                        if (stamp) stamp.classList.add('is-baru');
                    }
                });
                offset = (Number(fresh.dataset.now) || Date.now()) - Date.now();
                last = Date.now();
                tick();
            })
            .catch(function () {
                var note = board.querySelector('[data-updated-note]');
                if (note) note.textContent = 'Tidak tersambung ke server — mencoba lagi…';
                last = Date.now() - every + 20000; // coba lagi sekitar 20 detik lagi
            })
            .then(function () { busy = false; });
    }

    setInterval(function () {
        if (!document.hidden && Date.now() - last >= every) refresh();
    }, 5000);
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && Date.now() - last >= 20000) refresh();
    });
})();
