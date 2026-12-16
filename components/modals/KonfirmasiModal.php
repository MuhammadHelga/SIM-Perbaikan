<?php
/**
 * Modal konfirmasi global (dikendalikan openConfirmModal/closeModal di app.js).
 */
?>
<div class="modal-overlay" id="modal-konfirmasi">
    <div class="confirm-card">
        <div class="confirm-card__icon">
            <span class="material-symbols-outlined" id="confirmIcon"><!-- diisi JS --></span>
        </div>
        <h3 class="confirm-card__title" id="confirmTitle"><!-- diisi JS --></h3>
        <p class="confirm-card__text" id="confirmText"><!-- diisi JS --></p>
        <div class="confirm-card__actions">
            <button type="button" class="confirm-btn confirm-btn--cancel" onclick="closeModal('modal-konfirmasi')">Batal</button>
            <button type="button" class="confirm-btn confirm-btn--primary" id="confirmActionBtn"><!-- diisi JS --></button>
        </div>
    </div>
</div>
