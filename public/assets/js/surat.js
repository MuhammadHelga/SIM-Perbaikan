/**
 * Modal surat kerusakan + cetak (TTE) untuk halaman laporan.
 * Pratinjau (iframe) dirender dari buildSuratHtml() yang sama dengan hasil cetak.
 */
document.addEventListener('DOMContentLoaded', function () {
    initCustomSelect('suratNamaPelapor', { forceSearch: true });
});

// ============================================================
// SURAT KERUSAKAN MODAL
// ============================================================

let _suratCurrentId = null;
let _suratIsReprint = false;
let _suratQrPelapor = '';
let _suratQrKabag = '';

const SURAT_JENIS_PEKERJAAN = ['Instalasi', 'Uji Fungsi', 'Training', 'Kalibrasi', 'Perbaikan', 'Pemeliharaan'];
const SURAT_TINDAK_LANJUT = ['Penggantian spare part', 'Pengajuan barang baru', 'Dikirim ke vendor untuk perbaikan'];

function suratSelectionValues(value) {
    if (Array.isArray(value)) return value;
    if (typeof value !== 'string' || value === '') return [];
    const parsed = JSON.parse(value);
    if (!Array.isArray(parsed)) throw new TypeError('Data checklist surat harus berupa daftar pilihan.');
    return parsed;
}

function setSuratChecklist(name, values) {
    const selected = new Set(suratSelectionValues(values));
    document.querySelectorAll(`input[name="${name}"]`).forEach(function (input) {
        input.checked = selected.has(input.value);
    });
}

function getSuratChecklist(name) {
    return Array.from(document.querySelectorAll(`input[name="${name}"]:checked`))
        .map(function (input) { return input.value; });
}

/**
 * Buat string teks TTE multi-baris standar RS Al-Huda
 * Contoh hasil scan HP:
 *   Dikeluarkan di RUMAH SAKIT AL- HUDA,
 *   Kabupaten/Kota BANYUWANGI
 *   Ditandatangani secara elektronik oleh Dovin Wulandari
 *   Petugas Laboratorium
 */
function buildTteQrText(nama, jabatan) {
    const instansi = window.SURAT_INSTANSI || {};
    const namaRs = instansi.nama || 'RUMAH SAKIT AL- HUDA';
    const kotaRs = instansi.kota || 'Kabupaten/Kota BANYUWANGI';
    const cleanNama = (nama || 'Petugas').trim();
    const cleanJabatan = (jabatan || 'Petugas Unit IT').trim();

    return [
        `Dikeluarkan di ${namaRs},`,
        kotaRs,
        `Ditandatangani secara elektronik oleh`,
        `Nama: ${cleanNama}`,
        `Jabatan: ${cleanJabatan}`
    ].join('\n');
}

function buildSuratVerifyUrl(id, token, signerKabag) {
    const origin = String(window.location.origin || '').replace(/\/$/, '');
    const base = String(window.BASE_URL || '').replace(/\/$/, '');
    let url = `${origin}${base}/surat/verifikasi/${encodeURIComponent(String(id))}`
        + `?token=${encodeURIComponent(String(token || ''))}`;
    if (signerKabag) url += '&signer=kabag';
    return url;
}

function refreshSuratQrs(callback) {
    const id = _suratCurrentId;
    const row = findLaporanById(id);
    if (!row) {
        if (callback) callback();
        return;
    }

    const verifyToken = row.verify_token ? String(row.verify_token) : '';
    const namaPelapor = (document.getElementById('suratNamaPelapor') ? document.getElementById('suratNamaPelapor').value.trim() : '') || (row.nama_pelapor || '');
    const jabatanPelapor = (document.getElementById('suratJabatan') ? document.getElementById('suratJabatan').value.trim() : '') || (row.jabatan_pelapor || 'Petugas Unit IT');
    // QR utama mengarah ke halaman verifikasi bertoken; teks TTE lama hanya fallback
    // untuk laporan lama yang belum punya token verifikasi.
    const qrTextPelapor = verifyToken
        ? buildSuratVerifyUrl(id, verifyToken, false)
        : buildTteQrText(namaPelapor, jabatanPelapor);

    const isAcc = (row.acc_status || '') === 'diacc';
    const signer2 = window.SURAT_SIGNER2 || {};
    const kabagName = isAcc ? (row.nama_kabag || signer2.nama || '') : '';
    const kabagJabatan = isAcc ? (row.jabatan_kabag || signer2.jabatan || 'Kabag. Fasilitas dan Keselamatan') : '';
    const qrTextKabag = isAcc && kabagName
        ? (verifyToken ? buildSuratVerifyUrl(id, verifyToken, true) : buildTteQrText(kabagName, kabagJabatan))
        : '';

    const host = window.location.origin;
    const logoUrl = `${host}${window.BASE_URL || ''}/assets/images/logo_alhuda_kop.png`;
    const qrCanvas = document.getElementById('suratQrCanvas');

    if (qrCanvas && typeof window.drawQrWithLogo === 'function') {
        window.drawQrWithLogo(qrCanvas, qrTextPelapor, logoUrl, function (pDataUrl) {
            _suratQrPelapor = pDataUrl || qrCanvas.toDataURL('image/png');
            if (isAcc && qrTextKabag) {
                window.drawQrWithLogo(qrCanvas, qrTextKabag, logoUrl, function (kDataUrl) {
                    _suratQrKabag = kDataUrl || qrCanvas.toDataURL('image/png');
                    renderSuratPreview();
                    if (callback) callback();
                });
            } else {
                _suratQrKabag = '';
                renderSuratPreview();
                if (callback) callback();
            }
        });
    } else {
        renderSuratPreview();
        if (callback) callback();
    }
}

// Konfigurasi header modal surat per mode:
//   form    → form isian surat (sebelum TTE diterbitkan)
//   preview → dokumen surat jadi ber-TTE, siap dicetak
// Ini satu-satunya sumber teks/ikon header surat — jangan set ulang di tempat lain.
const SURAT_MODES = {
    form: {
        icon: 'edit_note',
        title: 'Form Surat Kerusakan',
        desc: 'Isi form di bawah untuk menerbitkan QR Code TTE dan surat kerusakan',
        badge: null,
    },
    preview: {
        icon: 'description',
        title: 'Surat Kerusakan Resmi (TTE)',
        desc: 'Dokumen surat pengantar kerusakan ber-TTE yang siap dicetak',
        badge: 'Surat Terbit (TTE)',
    },
};

/**
 * Atur tampilan modal surat sesuai mode ('form' atau 'preview'):
 * header, badge, section yang tampil, dan status tombol cetak.
 */
function setSuratMode(mode) {
    const config = SURAT_MODES[mode] || SURAT_MODES.form;
    const isPreview = mode === 'preview';

    const setText = (id, text) => {
        const el = document.getElementById(id);
        if (el) el.textContent = text;
    };
    setText('suratModalHeaderIcon', config.icon);
    setText('suratModalHeaderTitle', config.title);
    setText('suratModalHeaderDesc', config.desc);
    // Label tombol tutup footer: "Batal" (form) / "Tutup" (pratinjau).
    setText('suratFooterCloseLabel', isPreview ? 'Tutup' : 'Batal');

    const badge = document.getElementById('suratReprintBadge');
    if (badge) {
        badge.textContent = config.badge || '';
        badge.style.display = config.badge ? 'flex' : 'none';
    }

    const approval = document.getElementById('suratApprovalCheck');
    if (approval) approval.checked = true;

    const btnCetak = document.getElementById('suratBtnCetak');
    if (btnCetak) btnCetak.disabled = false;

    const formSection = document.getElementById('suratFormSection');
    const previewSection = document.getElementById('suratDocumentPreviewSection');
    if (formSection) formSection.style.display = isPreview ? 'none' : 'block';
    if (previewSection) previewSection.style.display = isPreview ? 'block' : 'none';
}

function openSuratModal(id, isReprint = false) {
    const row = findLaporanById(id);
    if (!row) { alert('Data laporan tidak ditemukan.'); return; }

    _suratCurrentId = id;

    // Jika nama_pelapor sudah tersimpan di DB ATAU tombol "Lihat Surat" diklik,
    // langsung tampilkan Dokumen Surat Jadi (TTE Preview) tanpa minta isi nama lagi.
    const hasSavedSurat = Boolean(row.nama_pelapor && String(row.nama_pelapor).trim() !== '');
    const shouldShowPreview = Boolean(isReprint || hasSavedSurat);
    _suratIsReprint = shouldShowPreview;

    // Isi info laporan
    document.getElementById('suratLaporanId').textContent = id;
    document.getElementById('suratInfoDetail').textContent =
        ' — ' + (row.barang || '?') + ' | ' + (formatUnitLocation(row) || '?');

    // Tanggal surat & nomor
    const today = new Date();
    const todayStr = today.toISOString().slice(0, 10);
    const tglSuratVal = row.tgl_surat || todayStr;
    document.getElementById('suratTglSurat').value = tglSuratVal;

    const bulanRomawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    const bln = bulanRomawi[today.getMonth()];
    const thn = today.getFullYear();
    const nomorVal = row.nomor_surat || `${String(id).padStart(3, '0')}/IT/${bln}/${thn}`;
    document.getElementById('suratNomor').value = nomorVal;

    // Pelapor: pilih dari dropdown user terdaftar; jabatan terkunci mengikuti data user
    const namaVal = (row.nama_pelapor && String(row.nama_pelapor).trim() !== '') ? row.nama_pelapor : '';
    let jabVal = row.jabatan_pelapor || '';

    const pelaporSelect = document.getElementById('suratNamaPelapor');
    if (pelaporSelect) {
        // Buang opsi "(tidak terdaftar)" sisa laporan sebelumnya agar tidak menumpuk.
        Array.from(pelaporSelect.options).forEach(function (o) {
            if (o.dataset.temp === '1') o.remove();
        });

        let matched = false;
        for (const opt of pelaporSelect.options) {
            if (opt.value !== '' && opt.value === namaVal) {
                pelaporSelect.value = opt.value;
                matched = true;
                break;
            }
        }
        // Nama tersimpan tapi sudah tidak ada di daftar user (mis. user dihapus):
        // sisipkan opsi sementara agar nilai lama tetap tampil saat reprint.
        if (!matched && namaVal !== '') {
            const tmp = document.createElement('option');
            tmp.value = namaVal;
            tmp.textContent = namaVal + ' (tidak terdaftar)';
            tmp.setAttribute('data-jabatan', jabVal);
            tmp.setAttribute('data-id', '-');
            tmp.dataset.temp = '1';
            pelaporSelect.appendChild(tmp);
            pelaporSelect.value = namaVal;
            matched = true;
        }
        if (!matched) pelaporSelect.value = '';

        const opt = pelaporSelect.selectedOptions && pelaporSelect.selectedOptions[0];
        const jabFromUser = (opt && opt.getAttribute('data-jabatan')) || '';
        document.getElementById('suratJabatan').value = jabFromUser || jabVal;
        jabVal = document.getElementById('suratJabatan').value;

        // Sinkronkan tampilan custom searchable select dengan nilai terbaru.
        refreshCustomSelect('suratNamaPelapor');
    } else {
        document.getElementById('suratJabatan').value = jabVal;
    }
    document.getElementById('suratKeterangan').value = row.keterangan_tambahan || '';
    setSuratChecklist('suratJenisPekerjaan', row.jenis_pekerjaan);
    setSuratChecklist('suratTindakLanjut', row.tindak_lanjut);

    // Render QR Code TTE standar RS Al-Huda (Opsi 1: Plain Text)
    _suratQrPelapor = '';
    _suratQrKabag = '';
    renderSuratPreview();
    refreshSuratQrs();

    // Sesuaikan header modal & tampilan section
    setSuratMode(shouldShowPreview ? 'preview' : 'form');

    openModal('modal-surat-kerusakan');
}

/**
 * Render pratinjau surat ke iframe memakai buildSuratHtml() — sumber yang SAMA
 * dengan cetak, sehingga pratinjau & hasil cetak selalu identik.
 */
function renderSuratPreview() {
    const frame = document.getElementById('suratPreviewFrame');
    if (!frame) return;

    // Sekali pasang: tinggi iframe mengikuti isi surat agar TIDAK ada scroll
    // di dalam iframe (scroll tunggal ditangani oleh .surat-modal-body).
    if (!frame.dataset.autosize) {
        frame.dataset.autosize = '1';
        frame.addEventListener('load', function () {
            let doc;
            try { doc = frame.contentDocument; } catch (e) { return; }
            if (!doc || !doc.body) return;

            const fit = function () {
                frame.style.height = (doc.documentElement.scrollHeight + 2) + 'px';
            };
            fit();

            // Isi bertambah setelah gambar (logo) selesai dimuat.
            const logo = doc.querySelector('.kop-logo');
            if (logo && !logo.complete) logo.addEventListener('load', fit);

            if (window.ResizeObserver) {
                if (frame._ro) frame._ro.disconnect();
                frame._ro = new ResizeObserver(fit);
                frame._ro.observe(doc.body);
            }
            setTimeout(fit, 200);
        });
    }

    const id = _suratCurrentId;
    const row = findLaporanById(id);
    if (!row) return;

    const fieldValue = (elemId) => {
        const el = document.getElementById(elemId);
        return el ? el.value.trim() : '';
    };

    const nomor = fieldValue('suratNomor');
    const tglSurat = document.getElementById('suratTglSurat') ? document.getElementById('suratTglSurat').value : '';
    const namaPelapor = fieldValue('suratNamaPelapor') || (row.nama_pelapor || '');
    const jabatan = fieldValue('suratJabatan') || (row.jabatan_pelapor || '');
    const keterangan = fieldValue('suratKeterangan');
    const jenisPekerjaan = getSuratChecklist('suratJenisPekerjaan');
    const tindakLanjut = getSuratChecklist('suratTindakLanjut');
    const canvas = document.getElementById('suratQrCanvas');
    const qrImg = _suratQrPelapor || (canvas ? canvas.toDataURL('image/png') : '');
    const qrImgKabag = _suratQrKabag;

    frame.srcdoc = buildSuratHtml({
        nomor, namaPelapor, jabatan, keterangan,
        jenisPekerjaan, tindakLanjut, qrImg, qrImgKabag, row, id
    });
}

function closeSuratModal() {
    closeModal('modal-surat-kerusakan');
    _suratCurrentId = null;
    _suratIsReprint = false;
    _suratQrPelapor = '';
    _suratQrKabag = '';

    // Reset pilihan pelapor ke placeholder + sinkronkan custom select.
    const pelaporSelect = document.getElementById('suratNamaPelapor');
    if (pelaporSelect) {
        pelaporSelect.value = '';
        refreshCustomSelect('suratNamaPelapor');
    }
    const jabatanInput = document.getElementById('suratJabatan');
    if (jabatanInput) jabatanInput.value = '';
}

function onSuratApprovalChange() {
    const checked = document.getElementById('suratApprovalCheck').checked;
    const btnCetak = document.getElementById('suratBtnCetak');
    if (btnCetak) btnCetak.disabled = !checked;
}

/**
 * Saat pelapor dipilih dari dropdown: jabatan terkunci mengikuti data user.
 */
function onSuratPelaporChange() {
    const select = document.getElementById('suratNamaPelapor');
    const jabatanInput = document.getElementById('suratJabatan');
    if (!select || !jabatanInput) return;

    const opt = select.selectedOptions && select.selectedOptions[0];
    jabatanInput.value = (opt && opt.getAttribute('data-jabatan')) || '';

    // Re-generate QR Code pelapor mengikuti nama pelapor yang baru dipilih
    refreshSuratQrs();
}

/**
 * Konfirmasi & ACC surat oleh Kabag: aktifkan TTD + QR Kabag pada surat.
 */
function accSurat(id) {
    const row = findLaporanById(id);
    const nama = row ? (row.nama_pelapor || '') : '';
    const jabatanKabag = (window.SURAT_SIGNER2 || {}).jabatan || 'Kabag. Fasilitas dan Keselamatan';
    openConfirmModal({
        icon: 'task_alt',
        title: 'ACC Surat Kerusakan',
        text: `Setujui surat pengantar kerusakan${nama ? ' milik ' + nama : ''}? Setelah di-ACC, surat akan menampilkan tanda tangan dan QR Code ${jabatanKabag}.`,
        confirmLabel: 'ACC Sekarang',
        variant: 'green',
        onConfirm: () => {
            postAction((window.BASE_URL || '') + '/laporan/acc/' + id);
        }
    });
}



/**
 * Cetak surat kerusakan:
 * 1. Validasi form
 * 2. Bangun HTML surat dengan QR Code Berlogo
 * 3. Buka window print baru
 * 4. Kirim POST /laporan/surat/{id} untuk simpan & update status
 */
function cetakSurat() {
    let namaPelapor = document.getElementById('suratNamaPelapor') ? document.getElementById('suratNamaPelapor').value.trim() : '';
    let jabatan = document.getElementById('suratJabatan') ? document.getElementById('suratJabatan').value.trim() : '';
    let tglSurat = document.getElementById('suratTglSurat') ? document.getElementById('suratTglSurat').value : '';
    const nomor = document.getElementById('suratNomor') ? document.getElementById('suratNomor').value.trim() : '';
    const keterangan = document.getElementById('suratKeterangan') ? document.getElementById('suratKeterangan').value.trim() : '';
    const jenisPekerjaan = getSuratChecklist('suratJenisPekerjaan');
    const tindakLanjut = getSuratChecklist('suratTindakLanjut');
    const isReprint = _suratIsReprint;

    const suratRow = findLaporanById(_suratCurrentId);
    if (!namaPelapor && suratRow) namaPelapor = suratRow.nama_pelapor || '';
    if (!jabatan && suratRow) jabatan = suratRow.jabatan_pelapor || '';

    if (!namaPelapor) { alert('Nama Pelapor wajib diisi.'); if (document.getElementById('suratNamaPelapor')) document.getElementById('suratNamaPelapor').focus(); return; }
    if (!jabatan) { alert('Jabatan/Bagian wajib diisi.'); if (document.getElementById('suratJabatan')) document.getElementById('suratJabatan').focus(); return; }
    if (!tglSurat) { alert('Tanggal Surat wajib diisi.'); if (document.getElementById('suratTglSurat')) document.getElementById('suratTglSurat').focus(); return; }
    namaPelapor = namaPelapor || 'Petugas Unit IT';
    jabatan = jabatan || 'Penanggung Jawab / Staf IT';
    tglSurat = tglSurat || new Date().toISOString().slice(0, 10);

    const id = _suratCurrentId;
    const row = findLaporanById(id);
    if (!row) return;

    const tglFmt = formatTglIndo(tglSurat);

    const canvas = document.getElementById('suratQrCanvas');
    const qrImg = _suratQrPelapor || (canvas ? canvas.toDataURL('image/png') : '');

    const html = buildSuratHtml({
        nomor, namaPelapor, jabatan, keterangan,
        jenisPekerjaan, tindakLanjut, qrImg, qrImgKabag: _suratQrKabag, row, id
    });

    const pw = window.open('', '_blank', 'width=900,height=700');
    if (!pw) { alert('Pop-up diblokir browser. Izinkan pop-up untuk mencetak.'); return; }
    pw.document.write(html);
    pw.document.close();
    pw.onload = function () {
        pw.focus();
        pw.print();
    };

    postAction((window.BASE_URL || '') + '/laporan/surat/' + id, {
        nama_pelapor: namaPelapor,
        jabatan_pelapor: jabatan,
        nomor_surat: nomor,
        tgl_surat: tglSurat,
        keterangan: keterangan,
        jenis_pekerjaan: JSON.stringify(jenisPekerjaan),
        tindak_lanjut: JSON.stringify(tindakLanjut),
        mode: isReprint ? 'reprint' : 'kirim'
    });
    // Modal tetap bisa ditutup user atau setelah postAction redirect; biar tetap responsif, tutup duluan opsional
    closeSuratModal();
}

function buildSuratHtml({ nomor, namaPelapor, jabatan, keterangan, jenisPekerjaan, tindakLanjut, qrImg, qrImgKabag, row, id }) {
    const esc = (s) => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const logoSrc = `${window.location.origin}${window.BASE_URL || ''}/assets/images/logo_alhuda_kop.png`;

    // Penandatangan kedua — label/jabatan dari config/pengaturan.php (fallback);
    // nama mengikuti user Kabag yang meng-ACC surat.
    const signer2 = window.SURAT_SIGNER2 || {};
    const signer2Label = signer2.label || '';
    const signer2Jabatan = signer2.jabatan || '';
    const signer2Nama = signer2.nama || '';

    // Kolom kanan (Kabag): QR + nama hanya bila surat sudah di-ACC.
    const isAcc = (row.acc_status || '') === 'diacc';
    const kabagJabatan = isAcc ? (row.jabatan_kabag || signer2Jabatan) : signer2Jabatan;
    const kabagName = isAcc ? (row.nama_kabag || signer2Nama) : '';

    const checklist = (options, selected) => options.map(function (option) {
        const checked = selected.includes(option);
        return `<span class="check-option"><span class="check-box${checked ? ' checked' : ''}">${checked ? '&#10003;' : ''}</span>${esc(option)}</span>`;
    }).join('');
    const dateOnly = (value) => value ? String(value).slice(0, 10) : '';
    const actionDate = (value) => value ? formatTglIndo(dateOnly(value)) : '—';

    return `<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Surat Kerusakan #${id}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; color: #111; background: #fff; padding: 10mm 12mm; }
  .sheet { width: 100%; border: 1px solid #777; padding: 6px; }
  .kop { min-height: 46px; display: grid; grid-template-columns: 42px minmax(0, 1fr) 42px; align-items: center; padding: 0 8px 5px; text-align: center; }
  .kop-logo { grid-column: 1; justify-self: center; width: 36px; height: 36px; object-fit: contain; }
  .kop-text { grid-column: 2; font-size: 11pt; font-weight: 700; }
  .judul { text-align: center; padding: 5px 0 9px; border-bottom: 1px solid #777; margin-bottom: 6px; }
  .judul .nomor { font-size: 9pt; margin-top: 3px; }
  .dates { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 14px; margin: 5px 2px 8px; }
  .date-row { display: grid; grid-template-columns: 142px 10px 1fr; }
  .data-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 8px; margin-bottom: 7px; }
  .data-row { display: grid; grid-template-columns: 98px 10px 1fr; padding: 2px 0; }
  .section { border: 1px solid #777; margin-top: 4px; }
  .section-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
  .section-pair .section { min-width: 0; }
  .section-title { font-weight: 700; padding: 3px 5px; border-bottom: 1px solid #777; }
  .section-content { min-height: 38px; padding: 4px; white-space: pre-wrap; }
  .section-content.actions { min-height: 58px; }
  .section-content.note { min-height: 30px; }
  .job-types { display: grid; grid-template-columns: repeat(2, 1fr); gap: 3px 6px; padding: 5px; }
  .followups { display: grid; grid-template-columns: 1fr; gap: 3px 6px; padding: 5px; }
  .check-option { display: flex; align-items: center; gap: 4px; min-height: 12px; }
  .check-box { width: 13px; height: 13px; border: 1px solid #555; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 13px; font-size: 11px; line-height: 1; }
  .ttd-section { display: flex; justify-content: space-between; margin: 8px 12px 0; gap: 20px; align-items: flex-start; }
  .ttd-block { width: 42%; text-align: center; }
  .ttd-title { margin-bottom: 3px; }
  .ttd-jabatan { min-height: 16px; }
  .qr-wrap { height: 58px; display: flex; align-items: center; justify-content: center; }
  .qr-wrap img { display: block; width: 54px; height: 54px; }
  .ttd-pending { height: 58px; display: flex; align-items: center; justify-content: center; font-size: 8pt; font-style: italic; }
  .ttd-name { font-weight: 700; text-decoration: underline; }
  .footer-note { margin-top: 8px; font-size: 7.5pt; color: #555; text-align: center; }
  @media screen { body { padding: 12px; } }
  @media print {
    @page { size: 210mm 148mm; margin: 0; }
    html, body { width: 210mm; height: 148mm; margin: 0; padding: 0; }
    body { font-size: 9pt; }
    .sheet { width: 202mm; min-height: 140mm; margin: 4mm auto; padding: 6mm; }
  }
</style>
</head>
<body>

<main class="sheet">
<div class="kop">
  <img src="${logoSrc}" class="kop-logo" alt="Logo RS Al-Huda" />
  <div class="kop-text">FORM SERVICE IT RS AL HUDA BANYUWANGI</div>
</div>
<div class="judul">
  <div class="nomor">Nomor: ${esc(nomor) || '—'}</div>
</div>

<div class="dates">
  <div class="date-row"><span>Tanggal Pelaporan</span><span>:</span><span>${esc(formatTglIndo(dateOnly(row.tanggal)))}</span></div>
  <div class="date-row"><span>Tanggal Mulai Pekerjaan</span><span>:</span><span>${esc(actionDate(row.first_response_at))}</span></div>
  <div class="date-row"><span>Tanggal Selesai Pekerjaan</span><span>:</span><span>${esc(actionDate(row.resolved_at))}</span></div>
  <div class="date-row"><span>&nbsp;</span><span></span><span></span></div>
</div>

<div class="data-grid">
  <div class="data-row"><span>Nama Alat</span><span>:</span><span>${esc(row.barang) || '—'}</span></div>
  <div class="data-row"><span>Nomor Seri</span><span>:</span><span>${esc(row.serial_number) || '—'}</span></div>
  <div class="data-row"><span>Merk / Type</span><span>:</span><span>${esc(row.tipe_barang) || '—'}</span></div>
  <div class="data-row"><span>Ruang / Unit</span><span>:</span><span>${esc(formatUnitLocation(row)) || '—'}</span></div>
</div>

<div class="section-pair">
  <section class="section">
    <div class="section-title">Kerusakan:</div>
    <div class="section-content">${esc(row.kerusakan) || '—'}</div>
  </section>

  <section class="section">
    <div class="section-title">Tindakan Teknisi:</div>
    <div class="section-content actions">${esc(row.uraian) || '—'}</div>
  </section>
</div>

<section class="section">
  <div class="section-title">Keterangan:</div>
  <div class="section-content note">${esc(keterangan) || '—'}</div>
</section>

<div class="section-pair">
  <section class="section">
    <div class="section-title">Jenis Pekerjaan:</div>
    <div class="job-types">${checklist(SURAT_JENIS_PEKERJAAN, jenisPekerjaan || [])}</div>
  </section>

  <section class="section">
    <div class="section-title">Tindak Lanjut:</div>
    <div class="followups">${checklist(SURAT_TINDAK_LANJUT, tindakLanjut || [])}</div>
  </section>
</div>

<div class="ttd-section">
  <div class="ttd-block">
    <div class="ttd-title">Mengetahui,</div>
    <div class="ttd-jabatan">${esc(jabatan)}</div>
    <div class="qr-wrap">
      <img src="${qrImg}" alt="QR Code TTD Petugas IT" />
    </div>
    <div class="ttd-name">${esc(namaPelapor)}</div>
  </div>
  <div class="ttd-block">
    <div class="ttd-title">${esc(signer2Label)}</div>
    <div class="ttd-jabatan">${esc(kabagJabatan)}</div>
    ${isAcc && qrImgKabag
            ? `<div class="qr-wrap"><img src="${qrImgKabag}" alt="QR Code TTD Kabag" /></div>`
            : `<div class="ttd-pending">Menunggu persetujuan ${esc(signer2Jabatan)}</div>`}
    ${kabagName ? `<div class="ttd-name">${esc(kabagName)}</div>` : ''}
  </div>
</div>

<div class="footer-note">
  <span>Dokumen ini diterbitkan secara digital oleh SIM-Perbaikan RS Al-Huda. Scan QR Code untuk verifikasi tanda tangan.</span>
</div>
</main>

</body>
</html>`;
}

function formatTglIndo(tgl) {
    if (!tgl) return '—';
    const bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const d = new Date(tgl);
    if (isNaN(d.getTime())) return tgl;
    return d.getDate() + ' ' + bulan[d.getMonth()] + ' ' + d.getFullYear();
}

// ──────────────────────────────────────────────────────────────
// Barcode Code 128 — render ke <canvas>
// Implementasi minimal: hanya subset ASCII printable (Code 128B)
// ──────────────────────────────────────────────────────────────
function drawBarcode128(canvas, text) {
    const ctx = canvas.getContext('2d');
    const W = canvas.width;
    const H = canvas.height;
    ctx.clearRect(0, 0, W, H);

    // Code 128B patterns (nilai 0–106)
    // Setiap entry = 11 bit bar/space: 1=bar, 0=space
    const CODE128B_PATTERNS = [
        [2, 1, 2, 2, 2, 2], [2, 2, 2, 1, 2, 2], [2, 2, 2, 2, 2, 1], [1, 2, 1, 2, 2, 3], [1, 2, 1, 3, 2, 2],
        [1, 3, 1, 2, 2, 2], [1, 2, 2, 2, 1, 3], [1, 2, 2, 3, 1, 2], [1, 3, 2, 2, 1, 2], [2, 2, 1, 2, 1, 3],
        [2, 2, 1, 3, 1, 2], [2, 3, 1, 2, 1, 2], [1, 1, 2, 2, 3, 2], [1, 2, 2, 1, 3, 2], [1, 2, 2, 2, 3, 1],
        [1, 1, 3, 2, 2, 2], [1, 2, 3, 1, 2, 2], [1, 2, 3, 2, 2, 1], [2, 2, 3, 2, 1, 1], [2, 2, 1, 1, 3, 2],
        [2, 2, 1, 2, 3, 1], [2, 1, 3, 2, 1, 2], [2, 2, 3, 1, 1, 2], [3, 1, 2, 1, 3, 1], [3, 1, 1, 2, 2, 2],
        [3, 2, 1, 1, 2, 2], [3, 2, 1, 2, 2, 1], [3, 1, 2, 2, 1, 2], [3, 2, 2, 1, 1, 2], [3, 2, 2, 2, 1, 1],
        [2, 1, 2, 1, 2, 3], [2, 1, 2, 3, 2, 1], [2, 3, 2, 1, 2, 1], [1, 1, 1, 3, 2, 3], [1, 3, 1, 1, 2, 3],
        [1, 3, 1, 3, 2, 1], [1, 1, 2, 3, 1, 3], [1, 3, 2, 1, 1, 3], [1, 3, 2, 3, 1, 1], [2, 1, 1, 3, 1, 3],
        [2, 3, 1, 1, 1, 3], [2, 3, 1, 3, 1, 1], [1, 1, 2, 1, 3, 3], [1, 1, 2, 3, 3, 1], [1, 3, 2, 1, 3, 1],
        [1, 1, 3, 1, 2, 3], [1, 1, 3, 3, 2, 1], [1, 3, 3, 1, 2, 1], [3, 1, 3, 1, 2, 1], [2, 1, 1, 3, 3, 1],
        [2, 3, 1, 1, 3, 1], [2, 1, 3, 1, 1, 3], [2, 1, 3, 3, 1, 1], [2, 1, 3, 1, 3, 1], [3, 1, 1, 1, 2, 3],
        [3, 1, 1, 3, 2, 1], [3, 3, 1, 1, 2, 1], [3, 1, 2, 1, 1, 3], [3, 1, 2, 3, 1, 1], [3, 3, 2, 1, 1, 1],
        [3, 1, 4, 1, 1, 1], [2, 2, 1, 4, 1, 1], [4, 3, 1, 1, 1, 1], [1, 1, 1, 2, 2, 4], [1, 1, 1, 4, 2, 2],
        [1, 2, 1, 1, 2, 4], [1, 2, 1, 4, 2, 1], [1, 4, 1, 1, 2, 2], [1, 4, 1, 2, 2, 1], [1, 1, 2, 2, 1, 4],
        [1, 1, 2, 4, 1, 2], [1, 2, 2, 1, 1, 4], [1, 2, 2, 4, 1, 1], [1, 4, 2, 1, 1, 2], [1, 4, 2, 2, 1, 1],
        [2, 4, 1, 2, 1, 1], [2, 2, 1, 1, 1, 4], [4, 1, 3, 1, 1, 1], [2, 4, 1, 1, 1, 2], [1, 3, 4, 1, 1, 1],
        [1, 1, 1, 2, 4, 2], [1, 2, 1, 1, 4, 2], [1, 2, 1, 2, 4, 1], [1, 1, 4, 2, 1, 2], [1, 2, 4, 1, 1, 2],
        [1, 2, 4, 2, 1, 1], [4, 1, 1, 2, 1, 2], [4, 2, 1, 1, 1, 2], [4, 2, 1, 2, 1, 1], [2, 1, 2, 1, 4, 1],
        [2, 1, 4, 1, 2, 1], [4, 1, 2, 1, 2, 1], [1, 1, 1, 1, 4, 3], [1, 1, 1, 3, 4, 1], [1, 3, 1, 1, 4, 1],
        [1, 1, 4, 1, 1, 3], [1, 1, 4, 3, 1, 1], [4, 1, 1, 1, 1, 3], [4, 1, 1, 3, 1, 1], [1, 1, 3, 1, 4, 1],
        [1, 1, 4, 1, 3, 1], [3, 1, 1, 1, 4, 1], [4, 1, 1, 1, 3, 1], [2, 1, 1, 4, 1, 2], [2, 1, 1, 2, 1, 4],
        [2, 1, 1, 2, 3, 2], [2, 3, 3, 1, 1, 1], [1, 1, 2, 1, 1, 4]
    ];

    const START_B = 104;
    const STOP = 106;

    // Encode chars
    const chars = text.split('').map(c => c.charCodeAt(0) - 32);
    let checksum = START_B;
    chars.forEach((v, i) => { checksum += v * (i + 1); });
    checksum = checksum % 103;

    const allCodes = [START_B, ...chars, checksum, STOP];

    // Calculate total modules
    let totalModules = allCodes.reduce((s, code) => {
        const p = CODE128B_PATTERNS[code] || CODE128B_PATTERNS[0];
        return s + p.reduce((a, b) => a + b, 0);
    }, 0) + 2; // 2 quiet zones

    const moduleW = W / (totalModules + 4);

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);

    let x = moduleW * 2; // quiet zone start
    allCodes.forEach((code, ci) => {
        const p = CODE128B_PATTERNS[code] || CODE128B_PATTERNS[0];
        p.forEach((width, idx) => {
            const isBar = idx % 2 === 0;
            const barW = width * moduleW;
            if (isBar) {
                ctx.fillStyle = '#111';
                ctx.fillRect(Math.round(x), 0, Math.round(barW), H);
            }
            x += barW;
        });
    });
}
