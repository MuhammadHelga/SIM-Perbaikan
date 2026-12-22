document.addEventListener('DOMContentLoaded', function () {
    const filterForm = document.getElementById('filterForm');
    if (filterForm) {
        ['periode', 'filterStatus', 'filterAcc', 'filterKategori'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.addEventListener('change', () => filterForm.requestSubmit());
        });
    }

    // "Menampilkan ... Laporan": ubah jumlah baris lewat parameter GET
    const perPage = document.getElementById('perPage');
    const perPageValue = document.getElementById('perPageValue');
    if (perPage && perPageValue && filterForm) {
        perPage.addEventListener('change', function () {
            perPageValue.value = perPage.value;
            filterForm.requestSubmit();
        });
    }

    const unitSelect = document.getElementById('unit');
    if (unitSelect) {
        unitSelect.addEventListener('change', function () {
            updateJenisPoliVisibility();
            refreshBarangOptions();
        });
    }
    const jenisBarangSelect = document.getElementById('jenis_barang');
    if (jenisBarangSelect) {
        jenisBarangSelect.addEventListener('change', function () {
            syncKategoriDariBarang();
            syncSerialOptions();
        });
    }
    const kategoriMasalahSelect = document.getElementById('kategori');
    if (kategoriMasalahSelect) {
        kategoriMasalahSelect.addEventListener('change', onKategoriMasalahChange);
    }
    const noSeriSelect = document.getElementById('no_seri');
    if (noSeriSelect) {
        noSeriSelect.addEventListener('change', onNoSeriChange);
    }
    const incidentTime = document.getElementById('waktu_kejadian');
    if (incidentTime) {
        incidentTime.addEventListener('change', function () {
            if (incidentTime.value) {
                document.getElementById('tanggal').value = incidentTime.value.slice(0, 10);
            }
        });
    }

    // Dropdown custom (dengan kotak pencarian) untuk Unit & Jenis Barang.
    initCustomSelect('unit');
    initCustomSelect('jenis_barang');
    initCustomSelect('no_seri');
    initCustomSelect('jenis_poli', { searchable: false });
    initCustomSelect('kategori', { searchable: false });

    const btnKirimKomentar = document.getElementById('btnKirimKomentar');
    if (btnKirimKomentar) btnKirimKomentar.addEventListener('click', kirimKomentar);
    const btnMulaiProses = document.getElementById('btnMulaiProses');
    if (btnMulaiProses) btnMulaiProses.addEventListener('click', function () {
        const id = currentReportId();
        if (id) postAction((window.BASE_URL || '') + '/laporan/proses/' + id);
    });
    const btnTandaiSelesai = document.getElementById('btnTandaiSelesai');
    if (btnTandaiSelesai) btnTandaiSelesai.addEventListener('click', selesaikanTiket);
    const btnBukaKembali = document.getElementById('btnBukaKembali');
    if (btnBukaKembali) btnBukaKembali.addEventListener('click', bukaKembaliTiket);

    initMonthPicker();
    initTableScrollSync();
});

function initTableScrollSync() {
    const tableScroll = document.getElementById('tableScroll');
    const tableHeadWrap = document.getElementById('tableHeadWrap');
    if (!tableScroll || !tableHeadWrap) return;

    function syncScrollbarPadding() {
        const scrollbarWidth = tableScroll.offsetWidth - tableScroll.clientWidth;
        tableHeadWrap.style.paddingRight = scrollbarWidth + 'px';
    }

    tableScroll.addEventListener('scroll', function () {
        tableHeadWrap.scrollLeft = tableScroll.scrollLeft;
    });

    syncScrollbarPadding();
    window.addEventListener('resize', syncScrollbarPadding);
    if ('ResizeObserver' in window) {
        new ResizeObserver(syncScrollbarPadding).observe(tableScroll);
    }
}

// Konfigurasi header modal laporan per mode (tambah/edit/lihat).
// Ini satu-satunya sumber teks judul, deskripsi, dan ikon — jangan set ulang di open*Modal().
const FORM_MODES = {
    create: { icon: 'note_add', title: 'Tambah Laporan Baru', desc: () => 'Input catatan kerusakan perangkat fasilitas rumah sakit' },
    edit: { icon: 'edit', title: 'Edit Laporan', desc: (id) => 'Perbarui data laporan #' + id },
    view: { icon: 'visibility', title: 'Detail Laporan', desc: (id) => 'Laporan #' + id + ' (hanya lihat)' },
};

function openTambahModal() {
    setFormMode('create');
    const form = document.getElementById('form-tambah-laporan');
    clearLaporanHistory();
    clearLaporanComments();
    clearLegacyJenisPoliOption();
    form.reset();
    document.getElementById('form-laporan-id').value = '';
    const kategori = document.getElementById('kategori');
    if (kategori) kategori.value = 'Hardware';
    updateJenisPoliVisibility();
    refreshBarangOptions();
    document.getElementById('waktu_kejadian').value = getCurrentLocalDateTime();
    setRecordedAt(null);
    form.action = (window.BASE_URL || '') + '/laporan/simpan';

    refreshAllCustomSelects();
    openModal('modal-form-laporan');
}

function openEditModal(id) {
    const row = findLaporanById(id);
    if (!row) { alert('Data laporan tidak ditemukan.'); return; }

    const role = window.CURRENT_USER_ROLE || '';
    const currentUserId = Number(window.CURRENT_USER_ID || 0);
    const canEdit = role === 'admin'
        || role === 'teknisi'
        || (role === 'pelapor' && currentUserId > 0 && Number(row.id_pelapor || 0) === currentUserId);
    if (!canEdit) {
        alert('Anda tidak memiliki izin untuk mengedit laporan ini.');
        return;
    }

    setFormMode('edit', id);
    clearLaporanHistory();
    clearLaporanComments();
    fillFormWithData(row);
    setRecordedAt(null);

    const form = document.getElementById('form-tambah-laporan');
    form.action = (window.BASE_URL || '') + '/laporan/update';

    openModal('modal-form-laporan');
}

function openDetailModal(id) {
    const row = findLaporanById(id);
    if (!row) { alert('Data laporan tidak ditemukan.'); return; }

    fillFormWithData(row);
    setFormMode('view', id);
    setRecordedAt(row.created_at || null);

    updateTicketActionButtons(row);

    openModal('modal-form-laporan');
    loadLaporanHistory(id);
    loadLaporanComments(id);
}

function clearLaporanHistory() {
    const history = document.getElementById('laporanHistory');
    const list = document.getElementById('laporanHistoryList');
    if (history) history.hidden = true;
    if (list) list.replaceChildren();
}

async function loadLaporanHistory(id) {
    const history = document.getElementById('laporanHistory');
    const list = document.getElementById('laporanHistoryList');
    if (!history || !list) return;

    history.hidden = false;
    list.replaceChildren();
    appendHistoryMessage(list, 'Memuat riwayat...');

    try {
        const response = await fetch((window.BASE_URL || '') + '/laporan/' + encodeURIComponent(id) + '/riwayat', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin'
        });
        if (!(response.headers.get('content-type') || '').includes('application/json')) {
            throw new Error(response.redirected
                ? 'Sesi login berakhir. Silakan login kembali.'
                : 'Server mengembalikan respons riwayat yang tidak valid.');
        }
        const events = await response.json();
        if (!response.ok) {
            throw new Error(events.error || 'Riwayat laporan gagal dimuat.');
        }
        if (!Array.isArray(events)) {
            throw new Error('Format riwayat laporan tidak valid.');
        }

        list.replaceChildren();
        if (events.length === 0) {
            appendHistoryMessage(list, 'Belum ada riwayat yang tercatat sejak fitur ini diaktifkan.');
            return;
        }

        events.forEach(function (event) {
            const item = document.createElement('li');
            item.className = 'laporan-history__item';

            const action = document.createElement('p');
            action.className = 'laporan-history__action';
            action.textContent = event.aksi || 'Aktivitas';

            const meta = document.createElement('p');
            meta.className = 'laporan-history__meta';
            meta.textContent = (event.actor_name || 'Pengguna') + ' · ' + formatHistoryDate(event.created_at);

            const detail = document.createElement('p');
            detail.className = 'laporan-history__detail';
            detail.textContent = event.detail || '';

            item.append(action, meta, detail);
            list.appendChild(item);
        });
    } catch (error) {
        list.replaceChildren();
        appendHistoryMessage(list, error.message || 'Riwayat laporan gagal dimuat.');
    }
}

function appendHistoryMessage(list, message) {
    const item = document.createElement('li');
    item.className = 'laporan-history__detail';
    item.textContent = message;
    list.appendChild(item);
}

function clearLaporanComments() {
    const section = document.getElementById('laporanComments');
    const list = document.getElementById('laporanKomentarList');
    const input = document.getElementById('laporanKomentarInput');
    if (section) section.hidden = true;
    if (list) list.replaceChildren();
    if (input) input.value = '';
}

function renderKomentar(list, comments) {
    list.replaceChildren();
    if (!comments || comments.length === 0) {
        appendHistoryMessage(list, 'Belum ada komentar.');
        return;
    }

    comments.forEach(function (comment) {
        const item = document.createElement('li');
        item.className = 'laporan-history__item';

        const action = document.createElement('p');
        action.className = 'laporan-history__action';
        action.textContent = comment.actor_name || 'Pengguna';

        const meta = document.createElement('p');
        meta.className = 'laporan-history__meta';
        meta.textContent = formatHistoryDate(comment.created_at);

        const detail = document.createElement('p');
        detail.className = 'laporan-history__detail';
        detail.textContent = comment.isi || '';

        item.append(action, meta, detail);
        list.appendChild(item);
    });
}

async function loadLaporanComments(id) {
    const section = document.getElementById('laporanComments');
    const list = document.getElementById('laporanKomentarList');
    if (!section || !list) return;

    section.hidden = false;
    list.replaceChildren();
    appendHistoryMessage(list, 'Memuat komentar...');

    try {
        const response = await fetch((window.BASE_URL || '') + '/laporan/' + encodeURIComponent(id) + '/komentar', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin'
        });
        if (!(response.headers.get('content-type') || '').includes('application/json')) {
            throw new Error(response.redirected
                ? 'Sesi login berakhir. Silakan login kembali.'
                : 'Server mengembalikan respons komentar yang tidak valid.');
        }
        const comments = await response.json();
        if (!response.ok) {
            throw new Error(comments.error || 'Komentar tiket gagal dimuat.');
        }
        if (!Array.isArray(comments)) {
            throw new Error('Format komentar tiket tidak valid.');
        }
        renderKomentar(list, comments);
    } catch (error) {
        list.replaceChildren();
        appendHistoryMessage(list, error.message || 'Komentar tiket gagal dimuat.');
    }
}

async function kirimKomentar() {
    const id = Number(document.getElementById('form-laporan-id').value || 0);
    const input = document.getElementById('laporanKomentarInput');
    if (!id || !input) return;

    const isi = input.value.trim();
    if (!isi) {
        alert('Komentar wajib diisi.');
        input.focus();
        return;
    }

    try {
        const response = await fetch((window.BASE_URL || '') + '/laporan/' + encodeURIComponent(id) + '/komentar', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
            },
            body: new URLSearchParams({
                csrf: window.CSRF_TOKEN || '',
                isi: isi
            })
        });
        const data = await response.json().catch(function () { return null; });
        if (!response.ok || !data || !data.ok) {
            throw new Error((data && data.error) || 'Komentar gagal dikirim.');
        }
        input.value = '';
        renderKomentar(document.getElementById('laporanKomentarList'), data.comments || []);
        showToast('Komentar berhasil dikirim.', 'success');
    } catch (error) {
        alert(error.message || 'Komentar gagal dikirim.');
    }
}

function currentReportId() {
    return Number(document.getElementById('form-laporan-id').value || 0);
}

function updateTicketActionButtons(row) {
    const status = row.status_penanganan || 'Pending';
    const labels = { Pending: 'Baru', Proses: 'Dikerjakan', Selesai: 'Selesai' };
    const btnMulai = document.getElementById('btnMulaiProses');
    const btnSelesai = document.getElementById('btnTandaiSelesai');
    const btnBuka = document.getElementById('btnBukaKembali');
    const hint = document.getElementById('laporanStatusHint');

    if (btnMulai) btnMulai.hidden = status !== 'Pending';
    if (btnSelesai) btnSelesai.hidden = status === 'Selesai';
    if (btnBuka) btnBuka.hidden = status !== 'Selesai';
    if (hint) hint.textContent = 'Status saat ini: ' + (labels[status] || status) + '.';
}

function selesaikanTiket() {
    const id = currentReportId();
    if (!id) return;
    openConfirmModal({
        icon: 'task_alt',
        title: 'Tandai Selesai',
        text: 'Tandai tiket #' + id + ' sebagai selesai? Status akan berubah menjadi Selesai dan waktu penyelesaian dicatat.',
        confirmLabel: 'Ya, Selesaikan',
        variant: 'green',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/laporan/selesai/' + id);
        }
    });
}

function bukaKembaliTiket() {
    const id = currentReportId();
    if (!id) return;
    openConfirmModal({
        icon: 'restart_alt',
        title: 'Buka Kembali Tiket',
        text: 'Buka kembali tiket #' + id + '? Status akan kembali menjadi Dikerjakan.',
        confirmLabel: 'Ya, Buka Kembali',
        variant: 'primary',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/laporan/buka/' + id);
        }
    });
}

function formatHistoryDate(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/.exec(String(value || ''));
    if (!match) return String(value || '');
    const date = new Date(
        Number(match[1]),
        Number(match[2]) - 1,
        Number(match[3]),
        Number(match[4]),
        Number(match[5]),
        Number(match[6])
    );
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
}

function getCurrentLocalDateTime() {
    const now = new Date();
    const pad = value => String(value).padStart(2, '0');
    return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate())
        + 'T' + pad(now.getHours()) + ':' + pad(now.getMinutes());
}

function setRecordedAt(value) {
    const wrapper = document.getElementById('laporanRecordedAt');
    const label = document.getElementById('laporanRecordedAtValue');
    if (!wrapper || !label) return;
    wrapper.hidden = !value;
    label.textContent = value ? formatHistoryDate(value) : '-';
}

function getLaporanData() {
    const el = document.getElementById('laporanDataJson');
    if (!el) return [];
    try { return JSON.parse(el.textContent); } catch (e) { return []; }
}

function findLaporanById(id) {
    return getLaporanData().find(r => Number(r.id) === Number(id));
}

function fillFormWithData(row) {
    document.getElementById('form-laporan-id').value = row.id;
    document.getElementById('tanggal').value = toDateInputValue(row.tanggal);
    document.getElementById('waktu_kejadian').value = toDateTimeLocalValue(row.waktu_kejadian);

    selectOptionByText('unit', row.urusan);
    updateJenisPoliVisibility();
    const jenisPoli = document.getElementById('jenis_poli');
    clearLegacyJenisPoliOption();
    const jenisPoliValue = row.jenis_poli || '';
    if (jenisPoliValue && !Array.from(jenisPoli.options).some(option => option.value === jenisPoliValue)) {
        const legacyOption = new Option(jenisPoliValue, jenisPoliValue);
        legacyOption.dataset.legacyPoli = 'true';
        jenisPoli.add(legacyOption);
    }
    jenisPoli.value = jenisPoliValue;

    const kategori = document.getElementById('kategori');
    if (kategori) kategori.value = row.kategori || 'Hardware';

    refreshBarangOptions({ preserveValue: row.barang, allowPreserveFallback: true });
    const jenisBarang = document.getElementById('jenis_barang');
    const rowBarangName = String(row.barang || '').trim();
    const rowBarangId = row.barang_id != null ? String(row.barang_id) : '';
    if (rowBarangId !== '' && Array.from(jenisBarang.options).some(opt => opt.value === rowBarangId)) {
        jenisBarang.value = rowBarangId;
    } else if (rowBarangName && !hasOptionByText(jenisBarang, rowBarangName)) {
        jenisBarang.add(new Option(row.barang, rowBarangId, false, true));
        jenisBarang.value = rowBarangId;
    } else {
        selectOptionByText('jenis_barang', row.barang);
    }

    syncSerialOptions();
    restoreSerialFromRow(row);

    document.getElementById('rincian_kerusakan').value = row.kerusakan || '';
    document.getElementById('uraian_kegiatan').value = row.uraian || '';

    refreshAllCustomSelects();
}

function toDateTimeLocalValue(value) {
    if (!value) return '';
    const match = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(String(value));
    return match ? match[1] + 'T' + match[2] : '';
}

function clearLegacyJenisPoliOption() {
    const jenisPoli = document.getElementById('jenis_poli');
    if (!jenisPoli) return;
    jenisPoli.querySelectorAll('option[data-legacy-poli="true"]').forEach(option => option.remove());
}

function updateJenisPoliVisibility() {
    const unit = document.getElementById('unit');
    const group = document.getElementById('jenis-poli-group');
    const jenisPoli = document.getElementById('jenis_poli');
    if (!unit || !group || !jenisPoli) return;

    const selectedUnit = unit.options[unit.selectedIndex];
    const isPoli = selectedUnit && selectedUnit.textContent.trim().toUpperCase() === 'POLI';
    group.style.display = isPoli ? 'flex' : 'none';
    group.setAttribute('aria-hidden', String(!isPoli));
    jenisPoli.disabled = !isPoli;
    jenisPoli.required = Boolean(isPoli);
    if (!isPoli) jenisPoli.value = '';
    refreshCustomSelect('jenis_poli');
}

function formatUnitLocation(row) {
    return [row.urusan, row.jenis_poli].filter(Boolean).join(' - ');
}

function selectOptionByText(selectId, text) {
    const select = document.getElementById(selectId);
    if (!select || !text) return;
    const match = Array.from(select.options).find(
        opt => opt.textContent.trim().toLowerCase() === String(text).trim().toLowerCase()
    );
    select.value = match ? match.value : '';
}

function getAsetData() {
    const el = document.getElementById('asetDataJson');
    if (!el) return [];
    try { return JSON.parse(el.textContent); } catch (e) { return []; }
}

const TIKET_KATEGORI_BARANG_MAP_DEFAULT = {
    'Hardware': ['Hardware', 'Printer', 'Scanner', 'CCTV'],
    'Jaringan': ['Jaringan'],
    'Aplikasi / SIMRS': ['Aplikasi'],
    'Akun & Akses': ['Aplikasi', 'Lainnya'],
    'Lainnya': ['Lainnya'],
};

function getTiketKategoriBarangMap() {
    return window.TIKET_KATEGORI_BARANG_MAP || TIKET_KATEGORI_BARANG_MAP_DEFAULT;
}

function isKategoriBarangCocok(kategoriTiket, kategoriBarang) {
    const katBarang = String(kategoriBarang || '').trim();
    if (katBarang === '') return true;
    const map = getTiketKategoriBarangMap();
    const known = new Set();
    Object.keys(map).forEach(function (key) {
        (map[key] || []).forEach(function (nama) { known.add(nama); });
    });
    if (!known.has(katBarang)) {
        return kategoriTiket === 'Hardware' || kategoriTiket === 'Lainnya';
    }
    return (map[kategoriTiket] || []).includes(katBarang);
}

function kategoriMasalahUntukBarang(kategoriBarang) {
    const order = ['Hardware', 'Jaringan', 'Aplikasi / SIMRS', 'Lainnya', 'Akun & Akses'];
    for (const kategoriTiket of order) {
        if (isKategoriBarangCocok(kategoriTiket, kategoriBarang)) return kategoriTiket;
    }
    return 'Lainnya';
}

function getBarangMasterData(select) {
    if (!select || !select._fullOptions) return [];
    return select._fullOptions
        .filter(function (opt) { return opt.value !== ''; })
        .map(function (opt) {
            return {
                id: String(opt.value),
                nama: opt.textContent.trim(),
                kategori: String(opt.dataset.kategori || '').trim(),
            };
        });
}

function onKategoriMasalahChange() {
    const kategori = document.getElementById('kategori');
    const select = document.getElementById('jenis_barang');
    if (!kategori || !select) return;

    const currentOpt = select.options[select.selectedIndex];
    let preserve = '';
    if (currentOpt && currentOpt.value !== '') {
        const katBarang = String(currentOpt.dataset.kategori || '').trim();
        if (isKategoriBarangCocok(kategori.value || 'Hardware', katBarang)) {
            preserve = currentOpt.value;
        }
    }

    refreshBarangOptions({ preserveValue: preserve, allowPreserveFallback: false });
    syncSerialOptions();
}

function syncKategoriDariBarang() {
    const jenisBarang = document.getElementById('jenis_barang');
    const kategori = document.getElementById('kategori');
    if (!jenisBarang || !kategori) return;

    const opt = jenisBarang.options[jenisBarang.selectedIndex];
    if (!opt || opt.value === '') return;

    let katBarang = String(opt.dataset.kategori || '').trim();
    if (katBarang === '') {
        const master = getBarangMasterData(jenisBarang).find(function (item) {
            return item.id === String(opt.value);
        });
        if (master) katBarang = master.kategori;
    }
    if (katBarang === '') return;

    const current = kategori.value || 'Hardware';
    if (isKategoriBarangCocok(current, katBarang)) return;

    kategori.value = kategoriMasalahUntukBarang(katBarang);
    refreshCustomSelect('kategori');
    refreshBarangOptions({ preserveValue: opt.value, allowPreserveFallback: true });
}

// Aset boleh tanpa serial (NULL). Label pakai serial, fallback ke tipe lalu "Aset #id";
// value unik agar tetap bisa dipilih di dropdown.
function asetSerialLabel(aset) {
    const sn = aset && aset.serial_number != null ? String(aset.serial_number).trim() : '';
    if (sn !== '') return sn;
    const tipe = aset && aset.tipe != null ? String(aset.tipe).trim() : '';
    return tipe !== '' ? tipe : ('Aset #' + aset.id);
}

function asetSerialValue(aset) {
    const sn = aset && aset.serial_number != null ? String(aset.serial_number).trim() : '';
    return sn !== '' ? sn : ('#' + aset.id);
}

function refreshBarangOptions(options) {
    options = options || {};
    const preserveValue = options.preserveValue != null ? String(options.preserveValue).trim() : '';
    const allowPreserveFallback = options.allowPreserveFallback !== false;

    const select = document.getElementById('jenis_barang');
    const unit = document.getElementById('unit');
    const kategoriSelect = document.getElementById('kategori');
    const hint = document.getElementById('barang-filter-hint');
    if (!select || !unit) return;

    if (!select._fullOptions) select._fullOptions = Array.from(select.options);

    const masterData = getBarangMasterData(select);
    const masterById = new Map(masterData.map(item => [item.id, item]));
    const masterByName = new Map(masterData.map(item => [item.nama.toLowerCase(), item]));
    const kategoriTiket = kategoriSelect && kategoriSelect.value ? kategoriSelect.value : 'Hardware';
    // Kategori non-perangkat memakai master barang (boleh tanpa aset).
    const useMaster = ['Aplikasi / SIMRS', 'Akun & Akses', 'Lainnya'].includes(kategoriTiket);
    const unitId = Number(unit.value || 0);

    const entries = new Map();
    if (useMaster) {
        masterData.forEach(function (item) {
            if (isKategoriBarangCocok(kategoriTiket, item.kategori)) {
                entries.set(item.id, { nama: item.nama, kategori: item.kategori });
            }
        });
    } else {
        const asets = unitId ? getAsetData().filter(a => Number(a.id_ruangan) === unitId) : [];
        asets.forEach(function (a) {
            const idBarang = String(a.id_barang);
            if (entries.has(idBarang)) return;
            const master = masterById.get(idBarang);
            const katBarang = String(a.kategori_barang || (master ? master.kategori : '') || '').trim();
            if (!isKategoriBarangCocok(kategoriTiket, katBarang)) return;
            entries.set(idBarang, { nama: a.nama_barang, kategori: katBarang });
        });
    }

    select.replaceChildren();
    const placeholder = new Option('— Tanpa aset / non-perangkat —', '');
    placeholder.selected = true;
    select.add(placeholder);

    function appendEntry(id, nama, kategori) {
        const opt = new Option(nama, id);
        if (kategori) opt.dataset.kategori = kategori;
        select.add(opt);
        return opt;
    }

    entries.forEach(function (item, id) {
        appendEntry(id, item.nama, item.kategori);
    });

    if (preserveValue !== '') {
        let target = Array.from(select.options).find(function (opt) {
            return opt.value !== '' && opt.value === preserveValue;
        });
        if (!target) {
            target = Array.from(select.options).find(function (opt) {
                return opt.value !== '' && opt.textContent.trim().toLowerCase() === preserveValue.toLowerCase();
            });
        }
        if (target) {
            select.value = target.value;
        } else if (allowPreserveFallback) {
            const master = masterById.get(preserveValue) || masterByName.get(preserveValue.toLowerCase());
            const opt = appendEntry(master ? master.id : '', preserveValue, master ? master.kategori : '');
            opt.selected = true;
            select.value = opt.value;
        }
    }
    select.disabled = false;

    if (hint) {
        if (useMaster) {
            hint.textContent = entries.size > 0
                ? 'Pilih jenis barang sesuai kategori masalah; kategori ini boleh tanpa aset.'
                : 'Belum ada master barang untuk kategori masalah ini. Tiket tetap bisa disimpan tanpa aset.';
            hint.style.display = 'block';
        } else if (entries.size > 0) {
            hint.textContent = 'Pilih jenis barang yang sesuai dengan aset di ruangan ini; biarkan tanpa aset untuk tiket non-perangkat.';
            hint.style.display = 'block';
        } else if (unitId) {
            hint.textContent = preserveValue !== ''
                ? 'Tidak ada aset dengan kategori masalah ini di ruangan; data lama tetap dipertahankan.'
                : 'Belum ada aset dengan kategori masalah ini di ruangan. Tiket tetap bisa disimpan tanpa aset.';
            hint.style.display = 'block';
        } else {
            hint.style.display = 'none';
        }
    }

    clearSerialGroup();
    refreshCustomSelect('jenis_barang');
    refreshCustomSelect('no_seri');
}

function clearSerialGroup() {
    const noSeri = document.getElementById('no_seri');
    const tipe = document.getElementById('tipe_barang');
    const asetId = document.getElementById('aset_id');
    if (noSeri) resetNoSeriSelect(noSeri);
    if (tipe) { tipe.value = ''; tipe.readOnly = false; tipe.classList.remove('is-readonly'); }
    if (asetId) asetId.value = '';
}

function resetNoSeriSelect(noSeri) {
    noSeri.replaceChildren();
    const placeholder = new Option('Pilih No Seri', '');
    placeholder.disabled = true;
    placeholder.selected = true;
    noSeri.add(placeholder);
}

function syncSerialOptions() {
    const unit = document.getElementById('unit');
    const barang = document.getElementById('jenis_barang');
    const noSeri = document.getElementById('no_seri');
    if (!noSeri) return;

    resetNoSeriSelect(noSeri);
    clearTipeGroup();
    noSeri.required = false;

    if (!unit || !barang) return;
    const unitId = Number(unit.value || 0);
    const barangId = Number(barang.value || 0);
    if (!unitId || !barangId) return;

    const asets = getAsetData().filter(a =>
        Number(a.id_ruangan) === unitId && Number(a.id_barang) === barangId
    );
    asets.forEach(a => {
        const opt = new Option(asetSerialLabel(a), asetSerialValue(a));
        opt.dataset.id_aset = String(a.id);
        opt.dataset.tipe = a.tipe || '';
        noSeri.add(opt);
    });

    // Wajib pilih serial bila ada aset; laporan lama tanpa aset tidak dipaksa.
    noSeri.required = asets.length > 0;
    refreshCustomSelect('no_seri');
}

function clearTipeGroup() {
    const tipe = document.getElementById('tipe_barang');
    const asetId = document.getElementById('aset_id');
    if (tipe) { tipe.value = ''; tipe.readOnly = false; tipe.classList.remove('is-readonly'); }
    if (asetId) asetId.value = '';
}

function onNoSeriChange() {
    const select = document.getElementById('no_seri');
    const tipe = document.getElementById('tipe_barang');
    const asetId = document.getElementById('aset_id');
    if (!select || !tipe || !asetId) return;

    const option = select.options[select.selectedIndex];
    const isAsetOption = option && option.dataset && option.dataset.id_aset;

    if (isAsetOption) {
        asetId.value = option.dataset.id_aset;
        tipe.value = option.dataset.tipe || '';
        tipe.readOnly = true;
        tipe.classList.add('is-readonly');
    } else {
        asetId.value = '';
        tipe.readOnly = false;
        tipe.classList.remove('is-readonly');
    }
}

function restoreSerialFromRow(row) {
    const noSeri = document.getElementById('no_seri');
    const tipe = document.getElementById('tipe_barang');
    const asetId = document.getElementById('aset_id');
    if (!noSeri) return;

    resetNoSeriSelect(noSeri);

    // Prioritaskan tautan lewat id_aset agar serial apa pun (termasuk "-") tetap
    // terpulihkan, tanpa bergantung pada teks serial.
    const asetIdNum = Number(row.id_aset);
    const aset = asetIdNum
        ? getAsetData().find(a => Number(a.id) === asetIdNum)
        : null;

    if (aset) {
        const opt = new Option(asetSerialLabel(aset), asetSerialValue(aset));
        opt.dataset.id_aset = String(aset.id);
        opt.dataset.tipe = aset.tipe || '';
        noSeri.add(opt);
        noSeri.value = asetSerialValue(aset);
        if (asetId) asetId.value = String(aset.id);
        if (tipe) {
            tipe.value = aset.tipe || '';
            tipe.readOnly = true;
            tipe.classList.add('is-readonly');
        }
        return;
    }

    // Laporan lama (sebelum wajib memilih aset): tampilkan serial yang tersimpan.
    const serial = row.serial_number != null ? String(row.serial_number).trim() : '';
    if (serial !== '') {
        noSeri.add(new Option(serial, serial));
        noSeri.value = serial;
    }
    if (asetId) asetId.value = '';
    if (tipe) {
        tipe.value = serial !== '' ? (row.tipe_barang || '') : '';
        tipe.readOnly = false;
        tipe.classList.remove('is-readonly');
    }
}

function hasOptionByText(select, text) {
    const needle = String(text).trim().toLowerCase();
    return Array.from(select.options).some(opt => opt.textContent.trim().toLowerCase() === needle);
}

function toDateInputValue(rawDate) {
    if (!rawDate) return '';
    const d = new Date(rawDate);
    if (isNaN(d.getTime())) return '';
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function setFormMode(mode, id) {
    // Header (ikon/judul/deskripsi) ikut berubah sesuai mode.
    const config = FORM_MODES[mode] || FORM_MODES.create;
    document.getElementById('formLaporanIcon').textContent = config.icon;
    document.getElementById('formLaporanTitle').textContent = config.title;
    document.getElementById('formLaporanDesc').textContent = config.desc(id);

    const form = document.getElementById('form-tambah-laporan');
    const isView = mode === 'view';

    form.querySelectorAll('input, select, textarea').forEach(function (field) {
        if (field.id === 'form-laporan-id') return; // hidden id, selalu aktif
        if (field.dataset && field.dataset.keepEnabled === '1') return;
        field.disabled = isView;
    });

    const isPelapor = (window.CURRENT_USER_ROLE || '') === 'pelapor';
    const unitField = document.getElementById('unit');
    if (unitField && !isView && isPelapor) {
        unitField.disabled = true;
    }

    // Uraian kegiatan = catatan petugas IT. Pelapor tidak bisa mengisinya;
    // saat melihat detail, hanya ditampilkan read-only bila sudah ada isinya.
    const uraianGroup = document.getElementById('laporanUraianGroup');
    const uraianInput = document.getElementById('uraian_kegiatan');
    if (uraianGroup && uraianInput) {
        const adaIsiUraian = uraianInput.value.trim() !== '';
        const tampilUraian = !isPelapor || (mode === 'view' && adaIsiUraian);
        uraianGroup.hidden = !tampilUraian;
        if (isPelapor && mode !== 'view') {
            uraianInput.disabled = true;
        }
    }

    const role = window.CURRENT_USER_ROLE || '';
    const ticketActions = document.getElementById('laporanTicketActions');
    if (ticketActions) {
        const canManage = mode === 'view' && (role === 'admin' || role === 'teknisi');
        ticketActions.hidden = !canManage;
    }

    document.getElementById('formLaporanActions').style.display = isView ? 'none' : 'flex';
    document.getElementById('formLaporanViewActions').style.display = isView ? 'flex' : 'none';
    const history = document.getElementById('laporanHistory');
    if (history && !isView) history.hidden = true;

    refreshAllCustomSelects();
}

function confirmDelete(id) {
    openConfirmModal({
        icon: 'delete',
        title: 'Hapus Barang',
        text: 'Yakin hapus laporan #' + id + '? Tindakan ini tidak bisa dibatalkan.',
        confirmLabel: 'Ya, Hapus',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/laporan/hapus/' + id);
        }
    });
}

function terimaBarang(id) {
    openConfirmModal({
        icon: 'inventory_2',
        title: 'Terima Barang',
        text: 'Tandai laporan #' + id + ' sebagai sudah diterima kembali dari vendor/service?',
        confirmLabel: 'Ya, Terima',
        variant: 'green',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/laporan/terima/' + id);
        }
    });
}

function kirimBarang(id) {
    openConfirmModal({
        icon: 'local_shipping',
        title: 'Kirim Barang',
        text: 'Tandai laporan #' + id + ' sebagai sudah dikirim ke vendor/service?',
        confirmLabel: 'Ya, Kirim',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/laporan/kirim/' + id);
        }
    });
}

function initMonthPicker() {
    const wrapper = document.getElementById('periodePicker');
    const trigger = document.getElementById('periodeTrigger');
    const panel = document.getElementById('periodePanel');
    const yearLabel = document.getElementById('periodeYearLabel');
    const grid = document.getElementById('periodeGrid');
    const hiddenInput = document.getElementById('periodeValue');
    const prevYearBtn = document.getElementById('periodePrevYear');
    const nextYearBtn = document.getElementById('periodeNextYear');
    const filterForm = document.getElementById('filterForm');

    if (!wrapper || !trigger || !panel || !grid || !hiddenInput) return;

    const namaBulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    const [selectedYearStr, selectedMonthStr] = hiddenInput.value.split('-');
    let selectedYear = parseInt(selectedYearStr, 10) || new Date().getFullYear();
    let selectedMonth = parseInt(selectedMonthStr, 10) || (new Date().getMonth() + 1);
    let viewYear = selectedYear;

    function renderGrid() {
        yearLabel.textContent = viewYear;
        grid.innerHTML = '';
        namaBulan.forEach(function (nama, idx) {
            const monthNum = idx + 1;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'month-picker__month';
            btn.textContent = nama.slice(0, 3);
            if (viewYear === selectedYear && monthNum === selectedMonth) {
                btn.classList.add('is-selected');
            }
            btn.addEventListener('click', function () {
                selectedYear = viewYear;
                selectedMonth = monthNum;
                applySelection();
            });
            grid.appendChild(btn);
        });
    }

    function applySelection() {
        hiddenInput.value = String(selectedYear) + '-' + String(selectedMonth).padStart(2, '0');
        trigger.textContent = namaBulan[selectedMonth - 1] + ' ' + selectedYear;
        closePanel();
        if (filterForm) filterForm.requestSubmit();
    }

    function openPanel() {
        viewYear = selectedYear;
        renderGrid();
        wrapper.classList.add('is-open');
    }

    function closePanel() {
        wrapper.classList.remove('is-open');
    }

    // Seluruh kotak (ikon + teks + chevron) bisa dipencet, bukan cuma teksnya
    const box = wrapper.querySelector('.month-picker__input') || trigger;
    box.addEventListener('click', function (e) {
        e.stopPropagation();
        wrapper.classList.contains('is-open') ? closePanel() : openPanel();
    });

    prevYearBtn.addEventListener('click', function () {
        viewYear -= 1;
        renderGrid();
    });

    nextYearBtn.addEventListener('click', function () {
        viewYear += 1;
        renderGrid();
    });

    document.addEventListener('click', function (e) {
        if (!wrapper.contains(e.target)) closePanel();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closePanel();
    });
}
