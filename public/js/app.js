/*
 * Presensi guru & staf — skrip umum (tanpa framework, tanpa build).
 */
(function () {
    'use strict';

    /* ---------- Menu (laci di HP) ---------- */

    var sidebar = document.getElementById('sidebar');
    var toggles = document.querySelectorAll('[data-sidebar-toggle]');
    var backdrop = document.querySelector('[data-sidebar-backdrop]');
    var lastToggle = null;

    function setSidebar(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('is-open', open);
        toggles.forEach(function (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); });
        if (backdrop) backdrop.hidden = !open;
        if (open) {
            var first = sidebar.querySelector('a, button');
            if (first) first.focus();
        } else if (lastToggle) {
            lastToggle.focus();
        }
    }

    toggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            lastToggle = toggle;
            setSidebar(!sidebar.classList.contains('is-open'));
        });
    });
    if (backdrop) backdrop.addEventListener('click', function () { setSidebar(false); });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) setSidebar(false);
    });

    /* ---------- Konfirmasi, cetak, fokus ringkasan galat ---------- */

    // Dialog konfirmasi sendiri (partials/confirm-dialog), pengganti window.confirm().
    // window.presensiConfirm({ title, text, ok, tone }) → Promise<boolean>.
    var confirmDialog = document.querySelector('[data-confirm-dialog]');
    var confirmResolve = null;

    window.presensiConfirm = function (options) {
        options = typeof options === 'string' ? { title: options } : (options || {});
        var tone = options.tone === 'warning' ? 'warning' : 'danger';

        // Browser lama tanpa <dialog>: tetap ditanyakan dengan kotak bawaan.
        if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
            return Promise.resolve(window.confirm([options.title, options.text].filter(Boolean).join('\n\n')));
        }
        if (confirmDialog.open) return Promise.resolve(false);

        confirmDialog.dataset.tone = tone;
        confirmDialog.querySelector('[data-confirm-title]').textContent = options.title || 'Lanjutkan?';
        confirmDialog.querySelector('[data-confirm-text]').textContent = options.text || '';
        var ok = confirmDialog.querySelector('[data-confirm-ok]');
        ok.textContent = options.ok || 'Ya, lanjutkan';
        ok.className = 'btn ' + (tone === 'danger' ? 'btn--danger' : 'btn--primary');
        confirmDialog.querySelector('[data-confirm-cancel]').textContent = options.cancel || 'Batal';

        confirmDialog.returnValue = '';
        confirmDialog.showModal();

        return new Promise(function (resolve) { confirmResolve = resolve; });
    };

    if (confirmDialog) {
        // Esc, tombol kembali HP, atau ketuk di luar dialog = Batal (returnValue kosong).
        confirmDialog.addEventListener('close', function () {
            var yes = confirmDialog.returnValue === 'ya';
            confirmDialog.returnValue = '';
            if (confirmResolve) {
                var resolve = confirmResolve;
                confirmResolve = null;
                resolve(yes);
            }
        });

        // Safari belum mengenal closedby="any": tutup bila ditekan & dilepas di luar kotak dialog.
        if (!('closedBy' in HTMLDialogElement.prototype)) {
            var outside = function (event) {
                var box = confirmDialog.getBoundingClientRect();
                return event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
            };
            var pressedOutside = false;
            confirmDialog.addEventListener('pointerdown', function (event) { pressedOutside = outside(event); });
            confirmDialog.addEventListener('pointerup', function (event) {
                if (pressedOutside && outside(event)) confirmDialog.close();
            });
        }
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === '1') {
                delete form.dataset.confirmed;
                return;
            }
            event.preventDefault();
            var submitter = event.submitter && event.submitter.form === form ? event.submitter : null;

            window.presensiConfirm({
                title: form.dataset.confirm,
                text: form.dataset.confirmText,
                ok: form.dataset.confirmOk,
                tone: form.dataset.confirmTone,
            }).then(function (yes) {
                if (!yes) return;
                form.dataset.confirmed = '1';
                if (form.requestSubmit) form.requestSubmit(submitter || undefined); else form.submit();
            });
        });
    });

    document.querySelectorAll('[data-print]').forEach(function (button) {
        button.addEventListener('click', function () { window.print(); });
    });

    // Unduh isi tabel sebagai CSV (dibuat di browser, tidak lewat server).
    document.querySelectorAll('[data-download-table]').forEach(function (button) {
        button.addEventListener('click', function () {
            var table = document.querySelector(button.dataset.downloadTable);
            if (!table) return;
            var cell = function (node) {
                var text = node.textContent.replace(/\s+/g, ' ').trim();
                if (/^[=+\-@]/.test(text)) text = "'" + text;  // jangan dibaca sebagai rumus oleh Excel
                return '"' + text.replace(/"/g, '""') + '"';
            };
            var lines = Array.prototype.map.call(table.querySelectorAll('tr'), function (tr) {
                return Array.prototype.map.call(tr.querySelectorAll('th, td'), cell).join(';');
            });
            var link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' }));
            link.download = button.dataset.filename || 'data.csv';
            document.body.appendChild(link);
            link.click();
            setTimeout(function () { URL.revokeObjectURL(link.href); link.remove(); }, 0);
        });
    });

    /* ---------- Rentang tanggal: pilihan cepat ---------- */

    document.querySelectorAll('[data-date-range]').forEach(function (range) {
        var from = range.querySelector('input[name="dari"]');
        var to = range.querySelector('input[name="sampai"]');
        var chips = range.querySelectorAll('[data-range-from]');
        var sync = function () {
            chips.forEach(function (chip) {
                chip.setAttribute('aria-pressed', chip.dataset.rangeFrom === from.value && chip.dataset.rangeTo === to.value ? 'true' : 'false');
            });
            to.min = from.value || '';
        };
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                from.value = chip.dataset.rangeFrom;
                to.value = chip.dataset.rangeTo;
                sync();
            });
        });
        from.addEventListener('change', sync);
        to.addEventListener('change', sync);
        sync();
    });

    // Ekspor: pilihan jenis hanya untuk "semua guru & staf".
    var exportPerson = document.querySelector('[data-export-person]');
    if (exportPerson) {
        var everyone = document.querySelector('[data-for-everyone]');
        var notePerson = document.querySelector('[data-note-person]');
        var noteEveryone = document.querySelector('[data-note-everyone]');
        var toggleExport = function () {
            var all = exportPerson.value === '';
            everyone.hidden = !all;
            everyone.querySelector('select').disabled = !all;
            notePerson.hidden = all;
            noteEveryone.hidden = !all;
        };
        exportPerson.addEventListener('change', toggleExport);
        toggleExport();
    }

    var summary = document.querySelector('[data-autofocus]');
    if (summary) summary.focus();

    // Formulir filter: kirim otomatis saat pilihan diubah.
    document.querySelectorAll('[data-autosubmit]').forEach(function (input) {
        input.addEventListener('change', function () { input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit(); });
    });

    /* ---------- Dashboard: perbarui berkala ---------- */

    var refresh = document.querySelector('[data-auto-refresh]');
    if (refresh) {
        var seconds = Number(refresh.dataset.autoRefresh) || 120;
        var loadedAt = Date.now();
        setInterval(function () {
            if (!document.hidden && Date.now() - loadedAt >= seconds * 1000) window.location.reload();
        }, 15000);
    }

    /* ---------- Pengaturan: ambil titik sekolah dari lokasi HP ---------- */

    var locate = document.querySelector('[data-locate]');
    if (locate) {
        var latInput = document.getElementById('f-school_lat');
        var lngInput = document.getElementById('f-school_lng');
        var status = document.querySelector('[data-locate-status]');
        var mapLink = document.querySelector('[data-map-link]');

        var updateMap = function () {
            if (!mapLink) return;
            var ok = latInput.value && lngInput.value;
            mapLink.hidden = !ok;
            if (ok) mapLink.href = 'https://www.google.com/maps?q=' + encodeURIComponent(latInput.value + ',' + lngInput.value);
        };
        latInput.addEventListener('input', updateMap);
        lngInput.addEventListener('input', updateMap);
        updateMap();

        locate.addEventListener('click', function () {
            if (!window.isSecureContext || !('geolocation' in navigator)) {
                status.textContent = 'Lokasi hanya bisa dibaca lewat alamat https:// di browser yang mendukung.';
                return;
            }
            locate.disabled = true;
            status.textContent = 'Membaca lokasi… tunggu sampai akurasinya kecil.';

            var best = null;
            var watch = navigator.geolocation.watchPosition(function (position) {
                if (!best || position.coords.accuracy < best.coords.accuracy) best = position;
                latInput.value = best.coords.latitude.toFixed(7);
                lngInput.value = best.coords.longitude.toFixed(7);
                status.textContent = 'Terbaca dengan akurasi ± ' + Math.round(best.coords.accuracy) + ' m' +
                    (best.coords.accuracy > 20 ? ' — tunggu sebentar agar lebih akurat…' : '. Simpan pengaturan bila sudah sesuai.');
                updateMap();
            }, function (error) {
                status.textContent = error.code === 1
                    ? 'Akses lokasi ditolak. Izinkan lokasi untuk situs ini lalu coba lagi.'
                    : 'Lokasi belum terbaca. Pastikan GPS menyala lalu coba lagi.';
                navigator.geolocation.clearWatch(watch);
                locate.disabled = false;
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: 30000 });

            // Ambil bacaan terbaik selama 20 detik.
            setTimeout(function () {
                navigator.geolocation.clearWatch(watch);
                locate.disabled = false;
                if (best) status.textContent = 'Lokasi diisi (akurasi ± ' + Math.round(best.coords.accuracy) + ' m). Simpan pengaturan bila sudah sesuai.';
            }, 20000);
        });
    }

    /* ---------- Pengajuan izin ---------- */

    var leaveForm = document.querySelector('[data-leave-form]');
    if (leaveForm) {
        var start = leaveForm.querySelector('#f-start_date');
        var end = leaveForm.querySelector('#f-end_date');
        var syncEnd = function () {
            end.min = start.value || end.min;
            if (end.value && start.value && end.value < start.value) end.value = start.value;
        };
        start.addEventListener('change', syncEnd);
        syncEnd();

        // Foto dari kamera HP bisa beberapa MB: perkecil dulu sebelum diunggah.
        var file = leaveForm.querySelector('input[type="file"]');
        var fileStatus = leaveForm.querySelector('[data-file-status]');
        if (file && window.DataTransfer && window.URL && document.createElement('canvas').toBlob) {
            file.addEventListener('change', function () {
                var picked = file.files && file.files[0];
                if (!picked || !/^image\/(jpeg|png|webp|heic|heif)$/i.test(picked.type) || picked.size < 900 * 1024) return;

                var img = new Image();
                var url = URL.createObjectURL(picked);
                img.onload = function () {
                    var max = 1600;
                    var scale = Math.min(1, max / Math.max(img.width, img.height));
                    var canvas = document.createElement('canvas');
                    canvas.width = Math.round(img.width * scale);
                    canvas.height = Math.round(img.height * scale);
                    canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                    URL.revokeObjectURL(url);
                    canvas.toBlob(function (blob) {
                        if (!blob || blob.size >= picked.size) return;
                        try {
                            var smaller = new File([blob], picked.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
                            var transfer = new DataTransfer();
                            transfer.items.add(smaller);
                            file.files = transfer.files;
                            if (fileStatus) fileStatus.textContent = 'Foto diperkecil menjadi ' + Math.round(blob.size / 1024) + ' KB.';
                        } catch (e) { /* biarkan file asli */ }
                    }, 'image/jpeg', 0.82);
                };
                img.onerror = function () { URL.revokeObjectURL(url); };
                img.src = url;
            });
        }
    }

    /* ---------- Koreksi presensi: jam hanya untuk Hadir/Terlambat ---------- */

    var correction = document.querySelector('[data-correction-form]');
    if (correction) {
        var times = correction.querySelector('[data-times]');
        var sync = function () {
            var checked = correction.querySelector('input[name="status"]:checked');
            var present = checked && (checked.value === 'hadir' || checked.value === 'terlambat');
            times.hidden = !present;
            times.querySelectorAll('input').forEach(function (input) { input.disabled = !present; });
        };
        correction.querySelectorAll('input[name="status"]').forEach(function (radio) { radio.addEventListener('change', sync); });
        sync();
    }

    /* ---------- Kalender hari libur ---------- */

    // Di layar kecil (kalender bisa digeser), langsung buka bulan ini.
    var calGrid = document.querySelector('[data-cal-grid]');
    var calCurrent = calGrid && calGrid.querySelector('[data-cal-current]');
    if (calCurrent && calGrid.scrollWidth > calGrid.clientWidth) {
        calGrid.scrollLeft = calCurrent.offsetLeft - calGrid.offsetLeft - 16;
    }

    document.querySelectorAll('[data-cal-day]').forEach(function (day) {
        day.addEventListener('click', function () {
            var date = day.dataset.calDay;

            // Tanggal libur: tampilkan keterangannya di daftar.
            if (day.hasAttribute('data-holiday')) {
                var item = document.getElementById('libur-' + date);
                if (item) {
                    item.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    item.classList.remove('is-flash');
                    void item.offsetWidth;
                    item.classList.add('is-flash');
                }
                return;
            }

            // Tanggal kosong: isi formulir libur sekolah.
            var startDate = document.getElementById('f-date');
            var endDate = document.getElementById('f-end_date');
            var name = document.getElementById('f-name');
            if (!startDate) return;
            if (startDate.value && !endDate.value && date > startDate.value) {
                endDate.value = date;          // klik kedua: tanggal akhir rentang
            } else {
                startDate.value = date;
                endDate.value = '';
            }
            document.getElementById('form-libur').scrollIntoView({ behavior: 'smooth', block: 'center' });
            name.focus({ preventScroll: true });
        });
    });

    /* ---------- Profil sekolah: pratinjau logo & salin tautan ---------- */

    var logoInput = document.querySelector('[data-logo-input]');
    var logoPreview = document.querySelector('[data-logo-preview]');
    if (logoInput && logoPreview && window.URL) {
        logoInput.addEventListener('change', function () {
            var picked = logoInput.files && logoInput.files[0];
            if (!picked || !/^image\//.test(picked.type)) return;
            var img = document.createElement('img');
            img.alt = 'Pratinjau logo baru (belum disimpan)';
            img.src = URL.createObjectURL(picked);
            logoPreview.replaceChildren(img);
            logoPreview.classList.add('is-new');
        });
    }

    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var source = document.querySelector(button.dataset.copy);
            var status = button.closest('.share-link') && button.closest('.share-link').querySelector('[data-copy-status]');
            if (!source) return;
            var done = function () { if (status) status.textContent = 'Tautan disalin.'; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(source.value).then(done, function () { source.select(); });
            } else {
                source.select();
                try { if (document.execCommand('copy')) done(); } catch (e) { /* biarkan terpilih untuk disalin manual */ }
            }
        });
    });

    /* ---------- Aplikasi di HP (PWA): service worker ---------- */

    var swMeta = document.querySelector('meta[name="presensi-sw"]');
    if (swMeta && 'serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(swMeta.content, { scope: '/' }).catch(function () { /* tetap jalan tanpa PWA */ });
        });
    }

    /* ---------- Ajakan memasang aplikasi ---------- */

    var installBoxes = document.querySelectorAll('[data-install]');
    var installPrompt = null;
    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var LATER_KEY = 'presensi-pasang-nanti';

    function laterUntil() {
        try { return Number(window.localStorage.getItem(LATER_KEY) || 0); } catch (e) { return 0; }
    }

    function showInstall(mode) {
        installBoxes.forEach(function (box) {
            var dismissible = box.hasAttribute('data-install-dismissible');
            // Banner yang bisa ditutup hanya tampil bila memang bisa dipasang & tidak sedang ditunda.
            if (dismissible && (mode === 'none' || mode === 'done' || laterUntil() > Date.now())) {
                box.hidden = true;
                return;
            }
            box.hidden = false;
            var part = function (selector, visible) { var el = box.querySelector(selector); if (el) el.hidden = !visible; };
            part('[data-install-button]', mode === 'prompt');
            part('[data-install-ios]', mode === 'ios');
            part('[data-install-done]', mode === 'done');
            part('[data-install-generic]', mode === 'none');
            part('[data-install-text]', mode !== 'done');
        });
    }

    if (installBoxes.length) {
        showInstall(standalone ? 'done' : (ios ? 'ios' : 'none'));

        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            installPrompt = event;
            showInstall('prompt');
        });
        window.addEventListener('appinstalled', function () { showInstall('done'); });

        installBoxes.forEach(function (box) {
            var button = box.querySelector('[data-install-button]');
            if (button) {
                button.addEventListener('click', function () {
                    if (!installPrompt) return;
                    installPrompt.prompt();
                    installPrompt.userChoice.then(function (choice) {
                        installPrompt = null;
                        showInstall(choice.outcome === 'accepted' ? 'done' : 'none');
                    });
                });
            }
            var later = box.querySelector('[data-install-dismiss]');
            if (later) {
                later.addEventListener('click', function () {
                    try { window.localStorage.setItem(LATER_KEY, String(Date.now() + 30 * 24 * 3600 * 1000)); } catch (e) { /* abaikan */ }
                    box.hidden = true;
                });
            }
        });
    }

    /* ---------- Halaman tanpa koneksi: coba lagi ---------- */

    document.querySelectorAll('[data-reload]').forEach(function (button) {
        button.addEventListener('click', function () { window.location.reload(); });
    });
})();
