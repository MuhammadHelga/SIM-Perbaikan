function openUserModal() {
    const form = document.getElementById('form-user');
    form.reset();
    document.getElementById('user-id').value = '';
    form.action = (window.BASE_URL || '') + '/user/simpan';

    const passwordInput = document.getElementById('user-password');
    passwordInput.required = true;
    passwordInput.placeholder = 'Minimal 6 karakter';
    document.getElementById('userPasswordHint').textContent = '';

    document.getElementById('userModalIcon').textContent = 'person_add';
    document.getElementById('userModalTitle').textContent = 'Tambah User';
    document.getElementById('userModalDesc').textContent = 'Buat akun user baru';

    openModal('modal-user');
}

function openUserEdit(btn) {
    const form = document.getElementById('form-user');

    document.getElementById('user-id').value       = btn.dataset.id || '';
    document.getElementById('user-nama').value     = btn.dataset.nama || '';
    document.getElementById('user-jabatan').value  = btn.dataset.jabatan || '';
    document.getElementById('user-username').value = btn.dataset.username || '';
    document.getElementById('user-role').value     = btn.dataset.role || 'teknisi';
    document.getElementById('user-ruangan').value  = btn.dataset.idRuangan || '';
    form.action = (window.BASE_URL || '') + '/user/simpan';

    const passwordInput = document.getElementById('user-password');
    passwordInput.required = false;
    passwordInput.placeholder = 'Kosongkan jika tidak diganti';
    document.getElementById('userPasswordHint').textContent =
        'Biarkan kosong jika password tidak ingin diganti. Isi hanya bila ingin mengganti password.';

    document.getElementById('userModalIcon').textContent = 'edit';
    document.getElementById('userModalTitle').textContent = 'Edit User';
    document.getElementById('userModalDesc').textContent = 'Perbarui data user';

    openModal('modal-user');
}

function confirmUserDelete(id, username) {
    openConfirmModal({
        icon: 'delete',
        title: 'Hapus User',
        text: 'Yakin hapus user "' + username + '"?',
        confirmLabel: 'Ya, Hapus',
        variant: 'red',
        onConfirm: function () {
            postAction((window.BASE_URL || '') + '/user/hapus/' + id);
        }
    });
}

