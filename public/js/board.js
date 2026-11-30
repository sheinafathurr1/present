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

    /* ---------- Gulir otomatis untuk TV ----------
     *
     * Bila daftar lebih panjang dari layar: diam sebentar di atas (kop & jam terbaca),
     * turun pelan-pelan, diam di bawah, lalu kembali ke atas. Hanya di layar lebar
     * (TV/monitor) agar tidak mengganggu yang membuka dari HP. Berhenti sementara bila
     * ada yang memakai mouse, keyboard, atau layar sentuh.
     *
     * Bisa dipaksa lewat alamat: /kehadiran?gulir=nyala (mis. TV berdiri/portrait)
     * atau dimatikan: /kehadiran?gulir=mati.
     */
    var mode = new URLSearchParams(window.location.search).get('gulir');
    var wide = window.matchMedia('(min-width: 1100px)');
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    var note = document.querySelector('[data-scroll-note]');
    var noteText = note && note.querySelector('[data-scroll-text]');
    var track = document.querySelector('[data-scroll-track]');
    var progress = track && track.querySelector('[data-scroll-progress]');

    var PAUSE_TOP = 8000;      // ms diam di atas
    var PAUSE_BOTTOM = 6000;   // ms diam di bawah
    var IDLE = 30000;          // ms tanpa sentuhan sebelum bergulir lagi
    var SPEED = 32;            // piksel per detik
    var JUMP_EVERY = 8000;     // bila animasi dikurangi: lompat per layar tiap sekian ms

    var phase = 'top';
    var phaseSince = 0;
    var lastInput = -Infinity;
    var carry = 0;
    var prev = null;
    var running = false;
    var shown = '';

    function enabled() {
        if (mode === 'mati') return false;
        return mode === 'nyala' || wide.matches;
    }

    function room() {
        return document.documentElement.scrollHeight - window.innerHeight;
    }

    function showNote(text) {
        if (!note || shown === text) return;
        shown = text;
        note.hidden = text === '';
        if (noteText) noteText.textContent = text;
    }

    ['wheel', 'touchstart', 'keydown', 'pointerdown'].forEach(function (type) {
        window.addEventListener(type, function () { lastInput = performance.now(); }, { passive: true });
    });

    // Garis tipis di tepi bawah layar: sejauh mana daftar sudah digulir (tidak menutupi isi).
    function showTrack(visible) {
        if (!track) return;
        if (track.hidden === visible) track.hidden = !visible;
        if (visible && progress) progress.style.transform = 'scaleX(' + Math.min(1, window.scrollY / Math.max(1, room())) + ')';
    }

    function frame(now) {
        if (!enabled()) { running = false; prev = null; showNote(''); showTrack(false); return; }
        var dt = prev === null ? 0 : Math.min(now - prev, 100);
        prev = now;

        if (room() <= 40) {
            showNote('');
            showTrack(false);
            phase = 'top';
            phaseSince = now;
        } else if (now - lastInput < IDLE) {
            showNote('Gulir otomatis berhenti sebentar');
            showTrack(true);
            phaseSince = now;
        } else {
            showNote('');
            showTrack(true);
            if (phase === 'top' && now - phaseSince >= PAUSE_TOP) {
                phase = 'down';
                phaseSince = now;
            } else if (phase === 'down') {
                if (calm.matches) {
                    if (now - phaseSince >= JUMP_EVERY) {
                        window.scrollTo(0, Math.min(room(), window.scrollY + Math.round(window.innerHeight * 0.7)));
                        phaseSince = now;
                    }
                } else {
                    carry += SPEED * dt / 1000;
                    var step = Math.floor(carry);
                    if (step >= 1) { window.scrollBy(0, step); carry -= step; }
                }
                if (window.scrollY >= room() - 1) { phase = 'bottom'; phaseSince = now; }
            } else if (phase === 'bottom' && now - phaseSince >= PAUSE_BOTTOM) {
                window.scrollTo({ top: 0, behavior: calm.matches ? 'auto' : 'smooth' });
                phase = 'top';
                phaseSince = now;
            }
        }
        window.requestAnimationFrame(frame);
    }

    function start() {
        if (running || !enabled()) return;
        running = true;
        phase = window.scrollY > 0 ? 'down' : 'top';
        phaseSince = performance.now();
        window.requestAnimationFrame(frame);
    }

    start();
    if (wide.addEventListener) wide.addEventListener('change', start);
})();
