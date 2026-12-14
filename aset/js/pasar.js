/*
 * Pasar AdeMS: jendela konfirmasi, saran isian (merchant, produk, kota), peta cabang, pemilih titik peta, dan
 * pencarian tempat (nama tempat ke titik, titik ke alamat).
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

    // Pemilih titik: setiap [data-pasar-lokasi-isian] berisi isian alamat/kota, wadah peta, teks koordinat, tombol
    // Lokasi saya, Hapus titik, dan (bila diaktifkan) cari tempat serta Isi alamat dari titik, dan isian tersembunyi
    // lintang/bujur. Peta baru dibuat saat wadahnya terlihat (jendela atau lipatan dibuka).
    const pemilihTitik = (wadahLuar) => {
        const wadah = wadahLuar.querySelector('[data-pasar-pilih-titik]');
        const lintang = wadahLuar.querySelector('[data-titik=lintang]');
        const bujur = wadahLuar.querySelector('[data-titik=bujur]');
        const teksTitik = wadahLuar.querySelector('[data-pasar-titik-teks]');
        let peta = null;
        let penanda = null;

        const tulisTitik = () => {
            teksTitik.textContent = lintang.value === ''
                ? 'Ketuk peta untuk menandai lokasi.'
                : `${Number(lintang.value).toFixed(6)}, ${Number(bujur.value).toFixed(6)}`;
            const isi = wadahLuar.querySelector('[data-pasar-tempat-isi]');
            if (isi) { isi.disabled = lintang.value === ''; }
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
                if (peta) {
                    if (!penanda) {
                        penanda = L.marker([lat, lng], { draggable: true }).addTo(peta);
                        penanda.on('dragend', () => { const p = penanda.getLatLng(); aturTitik(p.lat, p.lng, false); });
                    } else {
                        penanda.setLatLng([lat, lng]);
                    }
                    if (geser) { peta.setView([lat, lng], Math.max(peta.getZoom(), 16)); }
                }
            }
            tulisTitik();
        };
        // Dipanggil sesudah wadah terlihat: buat peta (sekali), sesuaikan ukuran, tampilkan titik yang ada.
        const tampil = () => {
            if (!peta) {
                peta = L.map(wadah).setView([-2.5, 118], 4);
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
        };
        wadahLuar.querySelector('[data-pasar-hapus-titik]').addEventListener('click', () => aturTitik(null));

        // Pencarian tempat (adems/dunia): nama tempat ke titik, dan titik ke alamat. Alamat dan kota hanya diisi bila
        // masih kosong atau sebelumnya diisi otomatis; yang diketik sendiri tidak ditimpa.
        const urlTempat = wadahLuar.dataset.pasarTempat || '';
        const cari = wadahLuar.querySelector('[data-pasar-tempat-cari]');
        const daftar = wadahLuar.querySelector('[data-pasar-tempat-hasil]');
        const status = wadahLuar.querySelector('[data-pasar-tempat-status]');
        const tombolIsi = wadahLuar.querySelector('[data-pasar-tempat-isi]');
        const isian = (n) => wadahLuar.querySelector(`[data-isian=${n}]`);
        const tulisStatus = (teks, galat) => {
            if (!status) { return; }
            status.textContent = teks || '';
            status.className = 'small mt-1 ' + (galat ? 'text-danger' : 'text-body-secondary');
        };
        const tanyaTempat = async (q) => {
            const r = await fetch(`${urlTempat}?${new URLSearchParams(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            let d = null;
            try { d = await r.json(); } catch { d = null; }
            if (!r.ok || !d || !Array.isArray(d.hasil)) {
                throw new Error((d && d.galat) || 'Pencarian tempat sedang tidak bisa dipakai. Coba lagi sebentar.');
            }
            return d.hasil;
        };
        // Hasil: isian yang diisi, dan isian yang tidak ditimpa karena sudah diketik sendiri.
        const isiAlamat = (t) => {
            const terisi = [];
            const ditahan = [];
            [['alamat', t.alamat], ['kota', t.kota]].forEach(([n, nilai]) => {
                const e = isian(n);
                if (!e || !nilai) { return; }
                if (e.value.trim() !== '' && e.dataset.otomatis !== '1') { ditahan.push(n); return; }
                e.value = nilai;
                e.dataset.otomatis = '1';
                terisi.push(n);
                if (n === 'kota' && isian('kota_id')) { isian('kota_id').value = ''; }
            });
            return { terisi, ditahan };
        };
        const kalimatIsi = (t, awal) => {
            const { terisi, ditahan } = isiAlamat(t);
            if (terisi.length) {
                return `${awal}; ${terisi.join(' dan ')} diisi` + (ditahan.length ? ` (${ditahan.join(' dan ')} yang Anda ketik tidak ditimpa).` : '.');
            }
            if (ditahan.length) {
                return `${awal}; ${ditahan.join(' dan ')} sudah Anda isi sendiri, tidak ditimpa.`;
            }
            return `${awal}; alamat jalan dan kota di sini tidak dikenal. Perbesar peta dan tandai titik yang lebih tepat.`;
        };
        ['alamat', 'kota'].forEach((n) => isian(n)?.addEventListener('input', (e) => { delete e.target.dataset.otomatis; }));
        const aturTombolIsi = () => { if (tombolIsi) { tombolIsi.disabled = lintang.value === ''; } };
        const tutupDaftar = () => { if (daftar) { daftar.hidden = true; daftar.replaceChildren(); } };

        const jalankanCari = async () => {
            const teks = cari.value.trim();
            if (teks.length < 3) { tulisStatus('Tulis paling sedikit 3 huruf.', true); return; }
            tulisStatus('Mencari tempat…');
            tutupDaftar();
            const q = { cari: teks };
            if (peta) {
                const b = peta.getBounds();
                if (peta.getZoom() >= 8) { q.dekat = [b.getWest(), b.getSouth(), b.getEast(), b.getNorth()].map((n) => n.toFixed(4)).join(','); }
            }
            try {
                const hasil = await tanyaTempat(q);
                if (!hasil.length) {
                    tulisStatus('Tidak ada tempat yang cocok. Coba tulis lebih lengkap, misalnya dengan nama jalan atau kota.', true);
                    return;
                }
                tulisStatus('');
                hasil.forEach((t) => {
                    const b = el('button', 'list-group-item list-group-item-action py-2');
                    b.type = 'button';
                    b.append(el('div', 'fw-semibold', t.nama));
                    if (t.keterangan) { b.append(el('div', 'small text-body-secondary text-truncate', t.keterangan)); }
                    b.addEventListener('click', () => {
                        tutupDaftar();
                        aturTitik(t.y, t.x, true);
                        if (peta) { peta.setView([t.y, t.x], 17); }
                        tulisStatus(kalimatIsi(t, `${t.nama} dipilih`));
                    });
                    daftar.append(b);
                });
                daftar.append(el('div', 'list-group-item small text-body-secondary py-1', 'Data tempat © OpenStreetMap'));
                daftar.hidden = false;
            } catch (e) {
                tulisStatus(e.message, true);
            }
        };
        if (cari && urlTempat) {
            cari.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); jalankanCari(); }
                if (e.key === 'Escape' && !daftar.hidden) { e.preventDefault(); e.stopPropagation(); tutupDaftar(); }
            });
            wadahLuar.querySelector('[data-pasar-tempat-tombol]').addEventListener('click', jalankanCari);
        }
        if (tombolIsi && urlTempat) {
            tombolIsi.addEventListener('click', async () => {
                if (lintang.value === '') { return; }
                tombolIsi.disabled = true;
                tulisStatus('Mencari alamat…');
                try {
                    const hasil = await tanyaTempat({ y: lintang.value, x: bujur.value });
                    if (!hasil.length) {
                        tulisStatus('Alamat di titik ini tidak dikenal.', true);
                    } else {
                        tulisStatus(kalimatIsi(hasil[0], `Titik ini: ${hasil[0].nama}`));
                    }
                } catch (e) {
                    tulisStatus(e.message, true);
                }
                aturTombolIsi();
            });
        }
        // Mengosongkan bagian pencarian (jendela dibuka lagi).
        const bersihkan = () => {
            if (cari) { cari.value = ''; }
            tutupDaftar();
            tulisStatus('');
            ['alamat', 'kota'].forEach((n) => { if (isian(n)) { delete isian(n).dataset.otomatis; } });
        };
        const saya = wadahLuar.querySelector('[data-pasar-lokasi-saya]');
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

        return { tampil, aturTitik, bersihkan, lintang, bujur };
    };

    // Jendela Cabang di halaman merchant: tambah atau ubah satu cabang.
    const modal = document.getElementById('pasarLokasi');
    const titikCabang = modal?.querySelector('[data-pasar-lokasi-isian]');
    if (modal && titikCabang) {
        const form = modal.querySelector('form');
        const pemilih = pemilihTitik(titikCabang);
        modal.addEventListener('show.bs.modal', (e) => {
            const l = JSON.parse(e.relatedTarget?.dataset.lokasi || '{}');
            form.elements.kode.value = l.kode || '';
            form.elements.nama.value = l.nama || '';
            form.elements.alamat.value = l.alamat || '';
            form.elements.kota.value = l.kota || '';
            form.elements.kota_id.value = l.kota_id || '';
            modal.querySelector('.modal-title').textContent = l.kode ? 'Ubah Cabang' : 'Tambah Cabang';
            pemilih.lintang.value = l.lintang ?? '';
            pemilih.bujur.value = l.bujur ?? '';
            pemilih.bersihkan();
        });
        modal.addEventListener('shown.bs.modal', () => {
            pemilih.tampil();
            form.elements.nama.focus();
        });
    }

    // Jendela Tambah Usaha: bagian Lokasi (cabang pertama) hanya untuk merchant, peta dibuat saat lipatan dibuka.
    const bagian = document.querySelector('[data-pasar-usaha-lokasi]');
    const titikUsaha = bagian?.querySelector('[data-pasar-lokasi-isian]');
    if (bagian && titikUsaha) {
        const pemilih = pemilihTitik(titikUsaha);
        const lipat = bagian.querySelector('.collapse');
        const merchant = bagian.closest('form').elements.merchant;
        const sesuaikan = () => { bagian.hidden = !merchant.checked; };
        merchant.addEventListener('change', sesuaikan);
        sesuaikan();
        lipat.addEventListener('shown.bs.collapse', () => pemilih.tampil());
        bagian.closest('.modal')?.addEventListener('shown.bs.modal', () => {
            if (lipat.classList.contains('show')) { pemilih.tampil(); }
        });
    }
})();

// ---------------------------------------------------------------------- gambar merchant/produk
// File yang dipilih diperkecil dulu di browser (sisi terpanjang 1024 px) agar foto HP yang besar tetap muat di batas
// unggah server, lalu form dikirim. Server mengolahnya lagi menjadi WebP 512 px.
(() => {
    const form = document.querySelector('[data-pasar-gambar-form]');
    const input = form?.querySelector('input[type=file][name=gambar]');
    // "Ambil foto" memakai isian kamera tanpa nama (capture): fotonya dipindah ke isian gambar lalu diproses sama.
    const kamera = form?.querySelector('input[data-kamera]');
    if (!input) {
        return;
    }
    const SISI = 1024;
    const blob = (kanvas, jenis, mutu) => new Promise((ok) => kanvas.toBlob(ok, jenis, mutu));
    kamera?.addEventListener('change', () => {
        if (kamera.files?.length) {
            input.files = kamera.files;
            input.dispatchEvent(new Event('change'));
        }
    });
    input.addEventListener('change', async () => {
        let file = input.files?.[0];
        if (!file) {
            return;
        }
        // Potong dulu (inti Dapur 2.19 ke atas; inti lama: gambar dipakai utuh). Batal = gambar tidak jadi diganti.
        if (window.dapurPotongGambar) {
            file = await window.dapurPotongGambar(file);
            if (!file) {
                input.value = '';
                return;
            }
            const dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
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

// Isian Gambar di form Tambah/Ubah merchant dan produk: pratinjau langsung, file diperkecil di browser (1024 px) sebelum
// form dikirim, Hapus mengisi hapus_gambar = 1. Form dikirim sebagai multipart.
(() => {
    const SISI = 1024;
    const blob = (kanvas, jenis, mutu) => new Promise((ok) => kanvas.toBlob(ok, jenis, mutu));
    const perkecil = async (file) => {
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
        if (!hasil) {
            return file;
        }
        const akhiran = { 'image/webp': 'webp', 'image/png': 'png', 'image/jpeg': 'jpg' }[hasil.type] || 'img';
        return new File([hasil], 'gambar.' + akhiran, { type: hasil.type });
    };
    document.querySelectorAll('[data-pasar-isian-gambar]').forEach((wadah) => {
        const form = wadah.closest('form');
        const input = wadah.querySelector('input[name=gambar]');
        const kamera = wadah.querySelector('input[data-kamera]');
        const hapus = wadah.querySelector('input[name=hapus_gambar]');
        const tombolHapus = wadah.querySelector('[data-hapus]');
        const pratinjau = wadah.querySelector('[data-pratinjau]');
        const teksPilih = wadah.querySelector('[data-teks-pilih]');
        const awal = pratinjau.innerHTML;
        const adaAwal = wadah.hasAttribute('data-ada-awal');
        // Item menu yang hanya berarti bila ada gambar (Hapus), dan teks Pilih/Ganti gambar.
        const aturAda = (ada) => {
            wadah.querySelectorAll('[data-ada]').forEach((el) => { el.hidden = !ada; });
            teksPilih.textContent = ada ? 'Ganti gambar' : 'Pilih gambar';
        };
        let tunggu = null;
        // Gambar terakhir yang diterima: dipasang lagi bila pemotongan gambar berikutnya dibatalkan.
        let terakhir = null;
        form.enctype = 'multipart/form-data';
        const tampil = (src) => {
            if (src) {
                const g = document.createElement('img');
                g.className = 'pasar-gambar';
                g.alt = '';
                g.src = src;
                Object.assign(g.style, { width: '3.5rem', height: '3.5rem', flex: '0 0 3.5rem' });
                pratinjau.replaceChildren(g);
            } else {
                pratinjau.innerHTML = awal;
                if (adaAwal) {
                    // Gambar lama dihapus: tampilkan ikon pengganti.
                    pratinjau.innerHTML = `<span class="pasar-ikon" style="width: 3.5rem; height: 3.5rem; flex: 0 0 3.5rem"><i class="bi bi-${pratinjau.dataset.ikon}"></i></span>`;
                }
            }
        };
        input.addEventListener('change', () => {
            let file = input.files?.[0];
            if (!file) {
                return;
            }
            tunggu = (async () => {
                // Potong dulu (inti Dapur 2.19 ke atas). Batal = pilihan sebelumnya tetap.
                if (window.dapurPotongGambar) {
                    file = await window.dapurPotongGambar(file);
                    const dt = new DataTransfer();
                    if (file || terakhir) {
                        dt.items.add(file || terakhir);
                    }
                    input.files = dt.files;
                    if (!file) {
                        tunggu = null;
                        return;
                    }
                }
                try {
                    const kecil = await perkecil(file);
                    const dt = new DataTransfer();
                    dt.items.add(kecil);
                    input.files = dt.files;
                } catch {
                    // Tidak bisa dibaca browser: dikirim apa adanya, server yang memeriksa.
                }
                tampil(URL.createObjectURL(input.files[0]));
                terakhir = input.files[0];
                hapus.value = '';
                aturAda(true);
                tunggu = null;
            })();
        });
        kamera?.addEventListener('change', () => {
            if (kamera.files?.length) {
                input.files = kamera.files;
                input.dispatchEvent(new Event('change'));
            }
        });
        tombolHapus.addEventListener('click', () => {
            input.value = '';
            terakhir = null;
            hapus.value = adaAwal ? '1' : '';
            aturAda(false);
            tampil(null);
        });
        // Kirim sesudah gambar selesai diperkecil.
        form.addEventListener('submit', (e) => {
            if (tunggu) {
                e.preventDefault();
                tunggu.then(() => form.requestSubmit(e.submitter || undefined));
            }
        }, true);
    });
})();

