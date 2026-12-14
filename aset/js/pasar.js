/*
 * Pasar AdeMS: jendela konfirmasi, saran isian (merchant, produk, kota), peta cabang, dan pemilih titik peta.
 * Dimuat dengan defer, sesudah Bootstrap dan Leaflet.
 */
(() => {
    'use strict';

    // ------------------------------------------------------------------ jendela konfirmasi

    const dialogEl = document.getElementById('dapurDialog');
    if (dialogEl && window.bootstrap) {
        const ya = document.getElementById('dapurDialogYa');
        let selesai = null;
        dialogEl.style.zIndex = '1065';
        dialogEl.addEventListener('show.bs.modal', () => setTimeout(() => {
            const latar = document.querySelectorAll('.modal-backdrop');
            if (latar.length > 1) {
                latar[latar.length - 1].style.zIndex = '1060';
            }
        }));
        dialogEl.addEventListener('shown.bs.modal', () => ya.focus());
        dialogEl.addEventListener('hidden.bs.modal', () => {
            if (document.querySelector('.modal.show')) {
                document.body.classList.add('modal-open');
            }
            if (selesai) { const s = selesai; selesai = null; s(false); }
        });
        document.getElementById('dapurDialogForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const s = selesai;
            selesai = null;
            bootstrap.Modal.getOrCreateInstance(dialogEl).hide();
            s?.(true);
        });
        const dialog = ({ judul, pesan, tombol, bahaya }) => new Promise((hasil) => {
            selesai = hasil;
            document.getElementById('dapurDialogJudul').textContent = judul;
            document.getElementById('dapurDialogPesan').innerHTML = pesan;
            ya.textContent = tombol;
            ya.className = 'btn fw-semibold ' + (bahaya ? 'btn-danger' : 'btn-success');
            bootstrap.Modal.getOrCreateInstance(dialogEl).show();
        });
        document.addEventListener('click', async (e) => {
            const tombol = e.target.closest('[data-konfirmasi]');
            if (!tombol) {
                return;
            }
            e.preventDefault();
            const form = tombol.closest('form');
            const ok = await dialog({
                judul: tombol.dataset.judul || 'Konfirmasi',
                pesan: tombol.dataset.konfirmasi,
                tombol: tombol.dataset.tombol || 'Ya',
                bahaya: tombol.dataset.bahaya === '1',
            });
            if (ok && form) {
                form.submit();
            }
        });
    }

    // Form yang diminta terbuka saat halaman dimuat (mis. ?tambah=1).
    document.querySelectorAll('.modal[data-pasar-buka]').forEach((m) => window.bootstrap && bootstrap.Modal.getOrCreateInstance(m).show());

    // ------------------------------------------------------------------ saran isian

    const el = (tag, kelas, teks) => {
        const e = document.createElement(tag);
        if (kelas) { e.className = kelas; }
        if (teks !== undefined) { e.textContent = teks; }
        return e;
    };

    /**
     * Kotak isian dengan saran dari server. Memilih saran mengisi kotak dengan nama dan input tersembunyi (tujuan)
     * dengan kode; mengetik lagi mengosongkan kode. ambil(teks) -> Promise<list<{kode, nama, teks}>>.
     */
    const pasangSaran = (input, ambil, sesudahPilih, wajibPilih = true) => {
        const tujuan = document.querySelector(input.dataset.saranTujuan);
        const daftar = el('div', 'dropdown-menu pasar-saran shadow');
        daftar.setAttribute('role', 'listbox');
        input.parentElement.classList.add('position-relative');
        input.parentElement.append(daftar);
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'false');
        let hasil = [];
        let pilihan = -1;
        let jeda = null;
        let nomor = 0;

        const tutup = () => { daftar.classList.remove('show'); input.setAttribute('aria-expanded', 'false'); pilihan = -1; };
        const tandai = () => daftar.querySelectorAll('.dropdown-item').forEach((b, i) => b.classList.toggle('active', i === pilihan));
        const pilih = (s) => {
            input.value = s.nama;
            if (tujuan) { tujuan.value = s.kode; }
            input.setCustomValidity('');
            tutup();
            sesudahPilih?.(s);
        };
        const tampilkan = () => {
            daftar.replaceChildren();
            if (hasil.length === 0) {
                tutup();
                return;
            }
            hasil.forEach((s, i) => {
                const b = el('button', 'dropdown-item');
                b.type = 'button';
                b.setAttribute('role', 'option');
                if ('gambar' in s) {
                    // Gambar merchant/produk (atau ikon bila belum ada) di kiri nama.
                    b.classList.add('d-flex', 'align-items-center', 'gap-2');
                    if (s.gambar) {
                        const g = el('img', 'pasar-gambar');
                        g.src = s.gambar;
                        g.alt = '';
                        g.loading = 'lazy';
                        b.append(g);
                    } else {
                        const k = el('span', 'pasar-ikon');
                        k.append(el('i', 'bi bi-' + (s.satuan ? 'box-seam' : 'shop')));
                        b.append(k);
                    }
                    const t = el('span', 'flex-grow-1');
                    t.style.minWidth = '0';
                    t.append(document.createTextNode(s.nama));
                    if (s.teks) { t.append(el('small', '', s.teks)); }
                    b.append(t);
                    b.addEventListener('mousedown', (e) => { e.preventDefault(); pilih(s); });
                    b.addEventListener('mouseenter', () => { pilihan = i; tandai(); });
                    daftar.append(b);
                    return;
                }
                b.append(document.createTextNode(s.nama));
                if (s.teks) { b.append(el('small', '', s.teks)); }
                b.addEventListener('mousedown', (e) => { e.preventDefault(); pilih(s); });
                b.addEventListener('mouseenter', () => { pilihan = i; tandai(); });
                daftar.append(b);
            });
            daftar.classList.add('show');
            input.setAttribute('aria-expanded', 'true');
        };
        const cari = async () => {
            const n = ++nomor;
            try {
                const h = await ambil(input.value.trim());
                if (n === nomor && document.activeElement === input) {
                    hasil = h;
                    pilihan = -1;
                    tampilkan();
                }
            } catch {
                tutup();
            }
        };

        input.addEventListener('input', () => {
            if (tujuan) { tujuan.value = ''; }
            input.setCustomValidity('');
            clearTimeout(jeda);
            jeda = setTimeout(cari, 250);
            sesudahPilih?.(null);
        });
        input.addEventListener('focus', () => { if (input.value.trim() === '' || !tujuan?.value) { cari(); } });
        input.addEventListener('blur', () => setTimeout(tutup, 150));
        input.addEventListener('keydown', (e) => {
            if (!daftar.classList.contains('show')) {
                return;
            }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                pilihan = (pilihan + (e.key === 'ArrowDown' ? 1 : -1) + hasil.length) % hasil.length;
                tandai();
            } else if (e.key === 'Enter' && pilihan >= 0) {
                e.preventDefault();
                pilih(hasil[pilihan]);
            } else if (e.key === 'Escape') {
                tutup();
            }
        });
        // Teks yang diketik harus dipilih dari daftar (kecuali isian bebas seperti kota): tolak teks bebas.
        input.form?.addEventListener('submit', (e) => {
            if (wajibPilih && tujuan && input.value.trim() !== '' && tujuan.value === '') {
                e.preventDefault();
                input.setCustomValidity('Pilih dari daftar saran.');
                input.reportValidity();
            }
        });
    };

    const json = async (url) => {
        const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) { throw new Error(String(r.status)); }
        return r.json();
    };

    document.querySelectorAll('[data-pasar-saran]').forEach((input) => {
        const jenis = input.dataset.pasarSaran;
        const url = input.dataset.saranUrl;
        const lokasi = input.dataset.saranLokasi ? document.querySelector(input.dataset.saranLokasi) : null;
        const isiLokasi = async (s) => {
            if (!lokasi) { return; }
            lokasi.replaceChildren(new Option('–', ''));
            lokasi.disabled = true;
            if (!s) { return; }
            try {
                const h = await json(`${url}?${new URLSearchParams({ jenis: 'lokasi', merchant: s.kode })}`);
                h.hasil.forEach((l) => lokasi.append(new Option(l.teks ? `${l.nama} · ${l.teks}` : l.nama, l.kode)));
                lokasi.disabled = h.hasil.length === 0;
            } catch { /* cabang tidak wajib */ }
        };
        // Merek dan pembuat boleh diketik bebas; memilih merek mengisi pembuat yang masih kosong.
        const bebas = jenis === 'merek' || jenis === 'pembuat';
        const pembuat = input.dataset.saranPembuat ? document.querySelector(input.dataset.saranPembuat) : null;
        const sesudah = jenis === 'merek'
            ? (s) => { if (s && s.pembuat && pembuat && pembuat.value.trim() === '') { pembuat.value = s.pembuat; } }
            : isiLokasi;
        pasangSaran(input, async (teks) => {
            const q = { jenis, cari: teks };
            if (input.dataset.saranMerchant) { q.merchant = input.dataset.saranMerchant; }
            if (pembuat) { q.pembuat = pembuat.value.trim(); }
            const h = await json(`${url}?${new URLSearchParams(q)}`);
            return h.hasil.map((s) => ({ kode: s.kode || '', nama: s.nama, pembuat: s.pembuat || '', teks: s.teks || (s.tersedia === false ? 'belum dicatat di merchant ini' : '') }));
        }, sesudah, !bebas);
    });

    // Saran kota (dari adems/dapur-user): hasil {id, teks}; kota tetap boleh diketik bebas.
    document.querySelectorAll('[data-pasar-kota]').forEach((input) => {
        pasangSaran(input, async (teks) => {
            if (teks.length < 2) { return []; }
            const h = await json(`${input.dataset.pasarKota}?${new URLSearchParams({ cari: teks })}`);
            return (h.hasil || []).map((k) => ({ kode: String(k.id), nama: k.teks, teks: '' }));
        }, null, false);
    });

    // ------------------------------------------------------------------ peta

    if (!window.L) {
        return;
    }
    const ubin = (peta) => L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        // Halaman Dapur mengirim Referrer-Policy same-origin; server ubin OSM menolak permintaan tanpa Referer.
        referrerPolicy: 'strict-origin-when-cross-origin',
    }).addTo(peta);

    document.querySelectorAll('[data-pasar-peta]').forEach((wadah) => {
        const titik = JSON.parse(wadah.dataset.pasarPeta || '[]');
        const peta = L.map(wadah, { scrollWheelZoom: false });
        ubin(peta);
        const batas = [];
        titik.forEach((t) => {
            L.marker([t.lat, t.lng], { title: t.nama }).addTo(peta).bindPopup(el('b', '', t.nama));
            batas.push([t.lat, t.lng]);
        });
        if (batas.length === 1) {
            peta.setView(batas[0], 16);
        } else {
            peta.fitBounds(batas, { padding: [30, 30], maxZoom: 16 });
        }
    });

    const modal = document.getElementById('pasarLokasi');
    const wadahPilih = modal?.querySelector('[data-pasar-pilih-titik]');
    if (!modal || !wadahPilih) {
        return;
    }
    const form = modal.querySelector('form');
    const lintang = form.elements.lintang;
    const bujur = form.elements.bujur;
    const teksTitik = modal.querySelector('[data-pasar-titik-teks]');
    let peta = null;
    let penanda = null;

    const tulisTitik = () => {
        teksTitik.textContent = lintang.value === ''
            ? 'Ketuk peta untuk menandai lokasi.'
            : `${Number(lintang.value).toFixed(6)}, ${Number(bujur.value).toFixed(6)}`;
    };
    const aturTitik = (lat, lng, geser) => {
        if (lat === null) {
            lintang.value = '';
            bujur.value = '';
            penanda?.remove();
            penanda = null;
        } else {
            lintang.value = lat.toFixed(7);
            bujur.value = lng.toFixed(7);
            if (!penanda) {
                penanda = L.marker([lat, lng], { draggable: true }).addTo(peta);
                penanda.on('dragend', () => { const p = penanda.getLatLng(); aturTitik(p.lat, p.lng, false); });
            } else {
                penanda.setLatLng([lat, lng]);
            }
            if (geser) { peta.setView([lat, lng], Math.max(peta.getZoom(), 16)); }
        }
        tulisTitik();
    };

    modal.addEventListener('show.bs.modal', (e) => {
        const l = JSON.parse(e.relatedTarget?.dataset.lokasi || '{}');
        form.elements.kode.value = l.kode || '';
        form.elements.nama.value = l.nama || '';
        form.elements.alamat.value = l.alamat || '';
        form.elements.kota.value = l.kota || '';
        form.elements.kota_id.value = l.kota_id || '';
        modal.querySelector('.modal-title').textContent = l.kode ? 'Ubah Cabang' : 'Tambah Cabang';
        lintang.value = l.lintang ?? '';
        bujur.value = l.bujur ?? '';
    });
    modal.addEventListener('shown.bs.modal', () => {
        if (!peta) {
            peta = L.map(wadahPilih).setView([-2.5, 118], 4);
            ubin(peta);
            peta.on('click', (e) => aturTitik(e.latlng.lat, e.latlng.lng, false));
        }
        peta.invalidateSize();
        penanda?.remove();
        penanda = null;
        if (lintang.value !== '') {
            aturTitik(Number(lintang.value), Number(bujur.value), true);
        } else {
            tulisTitik();
        }
        form.elements.nama.focus();
    });
    modal.querySelector('[data-pasar-hapus-titik]').addEventListener('click', () => aturTitik(null));
    const saya = modal.querySelector('[data-pasar-lokasi-saya]');
    if (!navigator.geolocation) {
        saya.hidden = true;
    }
    saya.addEventListener('click', () => {
        saya.disabled = true;
        navigator.geolocation.getCurrentPosition((p) => {
            saya.disabled = false;
            aturTitik(p.coords.latitude, p.coords.longitude, true);
        }, () => {
            saya.disabled = false;
            teksTitik.textContent = 'Lokasi perangkat tidak bisa dibaca. Ketuk peta untuk menandai lokasi.';
        }, { enableHighAccuracy: true, timeout: 15000 });
    });
})();

// ---------------------------------------------------------------------- gambar merchant/produk
// File yang dipilih diperkecil dulu di browser (sisi terpanjang 1024 px) agar foto HP yang besar tetap muat di batas
// unggah server, lalu form dikirim. Server mengolahnya lagi menjadi WebP 512 px.
(() => {
    const form = document.querySelector('[data-pasar-gambar-form]');
    const input = form?.querySelector('input[type=file]');
    if (!input) {
        return;
    }
    const SISI = 1024;
    const blob = (kanvas, jenis, mutu) => new Promise((ok) => kanvas.toBlob(ok, jenis, mutu));
    input.addEventListener('change', async () => {
        const file = input.files?.[0];
        if (!file) {
            return;
        }
        try {
            const gambar = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const skala = Math.min(1, SISI / Math.max(gambar.width, gambar.height));
            const kanvas = document.createElement('canvas');
            kanvas.width = Math.max(1, Math.round(gambar.width * skala));
            kanvas.height = Math.max(1, Math.round(gambar.height * skala));
            kanvas.getContext('2d').drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
            let hasil = await blob(kanvas, 'image/webp', 0.9);
            if (!hasil || hasil.type !== 'image/webp') {
                hasil = await blob(kanvas, 'image/png');
            }
            if (hasil && hasil.size > 1900000) {
                hasil = await blob(kanvas, 'image/jpeg', 0.88);
            }
            if (hasil) {
                const akhiran = { 'image/webp': 'webp', 'image/png': 'png', 'image/jpeg': 'jpg' }[hasil.type] || 'img';
                const dt = new DataTransfer();
                dt.items.add(new File([hasil], 'gambar.' + akhiran, { type: hasil.type }));
                input.files = dt.files;
            }
        } catch {
            // Browser tidak bisa membaca gambar ini: kirim apa adanya, server yang memeriksa.
        }
        form.submit();
    });
})();

