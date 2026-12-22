const UNIT_LABEL = { ruangan: 'Unit/Ruangan', barang: 'Barang' };
const UNIT_ICON  = { ruangan: 'meeting_room', barang: 'inventory_2' };

document.addEventListener('DOMContentLoaded', function () {
    initUnitTableSync('ruanganScroll', 'ruanganHeadWrap');
    initUnitTableSync('barangScroll',  'barangHeadWrap');
    initUnitTableSync('asetScroll',    'asetHeadWrap');

    // Toggle "Tampilkan nonaktif" per tabel (baris nonaktif disembunyikan CSS).
    bindNonaktifToggle('toggleNonaktifRuangan', 'ruanganScroll');
    bindNonaktifToggle('toggleNonaktifBarang',  'barangScroll');
    bindNonaktifToggle('toggleNonaktifAset',    'asetScroll');
});

function bindNonaktifToggle(toggleId, scrollId) {
    const toggle = document.getElementById(toggleId);
    const scroll = document.getElementById(scrollId);
    if (!toggle || !scroll) return;
    toggle.addEventListener('change', function () {
        scroll.classList.toggle('show-inactive', toggle.checked);
    });
}

function initUnitTableSync(scrollId, headId) {
    const scroll  = document.getElementById(scrollId);
    const headWrap = document.getElementById(headId);
    if (!scroll || !headWrap) return;

    function syncPadding() {
        const gutter = scroll.offsetWidth - scroll.clientWidth;
        headWrap.style.paddingRight = gutter > 0 ? gutter + 'px' : '';
    }
    scroll.addEventListener('scroll', function () {
        headWrap.scrollLeft = scroll.scrollLeft;
    });
    syncPadding();
    window.addEventListener('resize', syncPadding);
    if (window.ResizeObserver) {
        new ResizeObserver(syncPadding).observe(scroll);
    }
}


function setUnitKategoriVisibility(show) {
    const group = document.getElementById('unit-kategori-group');
    const select = document.getElementById('unit-kategori');
    if (group) group.hidden = !show;
    if (select) {
        select.disabled = !show;
        select.required = show;
        if (!show) select.value = '';
    }
}

function openUnitModal(jenis) {
    const form = document.getElementById('form-unit');
    form.reset();
    document.getElementById('unit-id').value = '';
    form.action = (window.BASE_URL || '') + '/unit/' + jenis + '/simpan';
    setUnitKategoriVisibility(jenis === 'barang');

    document.getElementById('unitModalIcon').textContent = UNIT_ICON[jenis] || 'add_circle';
    document.getElementById('unitModalTitle').textContent = 'Tambah ' + (UNIT_LABEL[jenis] || 'Data');
    document.getElementById('unitModalDesc').textContent = 'Tambah data ' + (UNIT_LABEL[jenis] || 'data').toLowerCase() + ' baru';

    openModal('modal-unit');
}

function openUnitEdit(btn) {
    const jenis = btn.dataset.jenis;
    const form  = document.getElementById('form-unit');

    document.getElementById('unit-id').value   = btn.dataset.id || '';
    document.getElementById('unit-kode').value = btn.dataset.kode || '';
    document.getElementById('unit-nama').value = btn.dataset.nama || '';
    setUnitKategoriVisibility(jenis === 'barang');
    if (jenis === 'barang') {
        const kategoriSelect = document.getElementById('unit-kategori');
        if (kategoriSelect) kategoriSelect.value = btn.dataset.idKategori || '';
    }
    form.action = (window.BASE_URL || '') + '/unit/' + jenis + '/simpan';

    document.getElementById('unitModalIcon').textContent = 'edit';
    document.getElementById('unitModalTitle').textContent = 'Edit ' + (UNIT_LABEL[jenis] || 'Data');
    document.getElementById('unitModalDesc').textContent = 'Perbarui data ' + (UNIT_LABEL[jenis] || 'data').toLowerCase();

    openModal('modal-unit');
}

function confirmUnitDelete(jenis, id, nama) {
    openConfirmModal({
        icon: 'block',
        title: 'Nonaktifkan ' + (UNIT_LABEL[jenis] || 'Data'),
        text: 'Nonaktifkan "' + nama + '"? Data dapat diaktifkan kembali kapan saja. Data yang masih dipakai aset/laporan tidak bisa dinonaktifkan.',
        confirmLabel: 'Ya, Nonaktifkan',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/' + jenis + '/hapus/' + id);
        }
    });
}

function confirmUnitRestore(jenis, id, nama) {
    openConfirmModal({
        icon: 'restart_alt',
        title: 'Aktifkan ' + (UNIT_LABEL[jenis] || 'Data'),
        text: 'Aktifkan kembali "' + nama + '"?',
        confirmLabel: 'Ya, Aktifkan',
        variant: 'green',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/' + jenis + '/aktifkan/' + id);
        }
    });
}

function confirmUnitPurge(jenis, id, nama) {
    openConfirmModal({
        icon: 'delete_forever',
        title: 'Hapus Permanen',
        text: 'Hapus permanen "' + nama + '"? Tindakan ini tidak bisa dibatalkan. Data yang masih dipakai aset/laporan tidak bisa dihapus.',
        confirmLabel: 'Ya, Hapus Permanen',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/' + jenis + '/hapus-permanen/' + id);
        }
    });
}

// ===== Master Kategori Barang =====

function openKategoriModal() {
    resetKategoriForm();
    openModal('modal-kategori');
}

function resetKategoriForm() {
    const form = document.getElementById('form-kategori');
    if (form) form.reset();
    const idField = document.getElementById('kategori-id');
    const submitLabel = document.getElementById('kategoriSubmitLabel');
    const cancelEdit = document.getElementById('kategoriCancelEdit');
    const namaInput = document.getElementById('kategori-nama');
    if (idField) idField.value = '';
    if (submitLabel) submitLabel.textContent = 'Simpan Kategori';
    if (cancelEdit) cancelEdit.style.display = 'none';
    if (namaInput) namaInput.focus();
}

function editKategori(btn) {
    document.getElementById('kategori-id').value = btn.dataset.id || '';
    document.getElementById('kategori-nama').value = btn.dataset.nama || '';
    document.getElementById('kategori-urutan').value = btn.dataset.urutan || '';
    document.getElementById('kategoriSubmitLabel').textContent = 'Perbarui Kategori';
    document.getElementById('kategoriCancelEdit').style.display = 'inline-flex';
    document.getElementById('kategori-nama').focus();
}

function confirmKategoriDelete(id, nama) {
    openConfirmModal({
        icon: 'block',
        title: 'Nonaktifkan Kategori',
        text: 'Nonaktifkan kategori "' + nama + '"? Kategori yang masih dipakai barang tidak bisa dinonaktifkan.',
        confirmLabel: 'Ya, Nonaktifkan',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/kategori/hapus/' + id);
        }
    });
}

function confirmKategoriRestore(id, nama) {
    openConfirmModal({
        icon: 'restart_alt',
        title: 'Aktifkan Kategori',
        text: 'Aktifkan kembali kategori "' + nama + '"?',
        confirmLabel: 'Ya, Aktifkan',
        variant: 'green',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/kategori/aktifkan/' + id);
        }
    });
}

function confirmKategoriPurge(id, nama) {
    openConfirmModal({
        icon: 'delete_forever',
        title: 'Hapus Permanen Kategori',
        text: 'Hapus permanen kategori "' + nama + '"? Tindakan ini tidak bisa dibatalkan.',
        confirmLabel: 'Ya, Hapus Permanen',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/kategori/hapus-permanen/' + id);
        }
    });
}

// ===== Aset Barang (unit fisik per ruangan) =====

function openAsetModal() {
    const form = document.getElementById('form-aset');
    form.reset();
    document.getElementById('aset-id').value = '';
    form.action = (window.BASE_URL || '') + '/unit/aset/simpan';

    document.getElementById('asetModalIcon').textContent = 'devices';
    document.getElementById('asetModalTitle').textContent = 'Tambah Aset Barang';
    document.getElementById('asetModalDesc').textContent = 'Daftarkan unit fisik barang di suatu ruangan';

    openModal('modal-aset');
}

function openAsetEdit(btn) {
    const form = document.getElementById('form-aset');

    document.getElementById('aset-id').value          = btn.dataset.id || '';
    document.getElementById('aset-ruangan').value     = btn.dataset.idRuangan || '';
    document.getElementById('aset-barang').value      = btn.dataset.idBarang || '';
    document.getElementById('aset-serial').value      = btn.dataset.serial || '';
    document.getElementById('aset-tipe').value        = btn.dataset.tipe || '';
    document.getElementById('aset-keterangan').value  = btn.dataset.keterangan || '';
    form.action = (window.BASE_URL || '') + '/unit/aset/simpan';

    document.getElementById('asetModalIcon').textContent = 'edit';
    document.getElementById('asetModalTitle').textContent = 'Edit Aset Barang';
    document.getElementById('asetModalDesc').textContent = 'Perbarui data unit fisik barang';

    openModal('modal-aset');
}

function confirmAsetDelete(id, label) {
    openConfirmModal({
        icon: 'block',
        title: 'Nonaktifkan Aset Barang',
        text: 'Nonaktifkan aset "' + label + '"? Aset tidak muncul lagi di pilihan form laporan, tetapi riwayatnya tetap utuh.',
        confirmLabel: 'Ya, Nonaktifkan',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/aset/hapus/' + id);
        }
    });
}

function confirmAsetRestore(id, label) {
    openConfirmModal({
        icon: 'restart_alt',
        title: 'Aktifkan Aset Barang',
        text: 'Aktifkan kembali aset "' + label + '"? Aset akan muncul lagi di pilihan form laporan.',
        confirmLabel: 'Ya, Aktifkan',
        variant: 'green',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/aset/aktifkan/' + id);
        }
    });
}

function confirmAsetPurge(id, label) {
    openConfirmModal({
        icon: 'delete_forever',
        title: 'Hapus Permanen',
        text: 'Hapus permanen aset "' + label + '"? Tindakan ini tidak bisa dibatalkan. Aset yang masih dipakai laporan tidak bisa dihapus.',
        confirmLabel: 'Ya, Hapus Permanen',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/unit/aset/hapus-permanen/' + id);
        }
    });
}
