function openSubnetModal() {
    const form = document.getElementById('form-subnet');
    form.reset();
    document.getElementById('subnet-id').value = '';
    form.action = (window.BASE_URL || '') + '/subnet/simpan';

    document.getElementById('subnetModalIcon').textContent = 'account_tree';
    document.getElementById('subnetModalTitle').textContent = 'Tambah Subnet';
    document.getElementById('subnetModalDesc').textContent = 'Tambah data subnet jaringan baru';

    openModal('modal-subnet');
}

function openSubnetEdit(btn) {
    const form = document.getElementById('form-subnet');

    document.getElementById('subnet-id').value         = btn.dataset.id || '';
    document.getElementById('subnet-cidr').value       = btn.dataset.cidr || '';
    document.getElementById('subnet-prefix').value     = btn.dataset.prefix || '';
    document.getElementById('subnet-gateway').value    = btn.dataset.gateway || '';
    document.getElementById('subnet-mask').value       = btn.dataset.mask || '';
    document.getElementById('subnet-keterangan').value = btn.dataset.keterangan || '';
    form.action = (window.BASE_URL || '') + '/subnet/simpan';

    document.getElementById('subnetModalIcon').textContent = 'edit';
    document.getElementById('subnetModalTitle').textContent = 'Edit Subnet';
    document.getElementById('subnetModalDesc').textContent = 'Perbarui data subnet';

    openModal('modal-subnet');
}

function confirmSubnetDelete(id, cidr) {
    openConfirmModal({
        icon: 'delete',
        title: 'Hapus Subnet',
        text: 'Yakin hapus subnet "' + cidr + '"? Subnet yang masih dipakai alokasi IP tidak akan terhapus.',
        confirmLabel: 'Ya, Hapus',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/subnet/hapus/' + id);
        }
    });
}

