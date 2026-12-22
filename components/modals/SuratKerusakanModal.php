<?php
/**
 * components/modals/SuratKerusakanModal.php
 * Modal surat pengantar kerusakan barang.
 * Dibuka oleh openSuratModal(id) di laporan.js.
 * Fitur:
 *   - Form isian surat (pelapor dari dropdown user, keterangan tambahan)
 *   - TTD digital berupa QR/barcode (dibuat di client via JS)
 *   - Checklist persetujuan TTD digital
 *   - Tombol Cetak muncul setelah centang
 *
 * CATATAN: ikon/judul/deskripsi header surat diatur oleh setSuratMode() di
 * public/assets/js/laporan.js lewat konstanta SURAT_MODES (mode 'form' & 'preview').
 * Nilai di bawah adalah default sebelum JS berjalan — ubah teksnya di sana.
 *
 * $userList (opsional, disuntik route laporan): daftar user terdaftar untuk
 * dropdown nama pelapor. Hanya user role IT/teknis yang ditampilkan; jabatan
 * terkunci mengikuti data user terpilih.
 */
$suratUserList = array_values(array_filter(
    $userList ?? [],
    static fn(array $u): bool => in_array($u['role'] ?? '', ['admin', 'teknisi'], true)
));
?>
<!-- ===== OVERLAY SURAT KERUSAKAN ===== -->
<div class="modal-overlay" id="modal-surat-kerusakan">
    <div class="surat-modal-card">

        <!-- Header -->
        <div class="surat-modal-header">
            <div class="surat-modal-header__icon">
                <span class="material-symbols-outlined" id="suratModalHeaderIcon"><!-- diisi JS --></span>
            </div>
            <div class="surat-modal-header__text">
                <h2 id="suratModalHeaderTitle"><!-- diisi JS --></h2>
                <p id="suratModalHeaderDesc"><!-- diisi JS --></p>
            </div>
            <!-- Badge reprint (hidden by default) -->
            <div id="suratReprintBadge" class="surat-reprint-badge" style="display:none;"></div>
            <button type="button" class="modal-close" onclick="closeSuratModal()" aria-label="Tutup">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <!-- Body: Form Isian -->
        <div class="surat-modal-body" id="suratFormSection">
            <div class="surat-form-grid">

                <!-- Info laporan (readonly, diisi JS) -->
                <div class="surat-info-box">
                    <span class="material-symbols-outlined">info</span>
                    <div>
                        <strong>Laporan #<span id="suratLaporanId">—</span></strong>
                        <span id="suratInfoDetail"></span>
                    </div>
                </div>

                <div class="surat-row-2">
                    <div class="surat-group">
                        <label for="suratNamaPelapor">Nama Pelapor <span class="req">*</span></label>
                        <div class="surat-input-wrap">
                            <span class="material-symbols-outlined">person</span>
                            <select id="suratNamaPelapor" onchange="onSuratPelaporChange()">
                                <option value="" disabled>— Pilih pelapor —</option>
                                <?php foreach ($suratUserList as $su): ?>
                                    <option value="<?= htmlspecialchars($su['nama'], ENT_QUOTES) ?>"
                                            data-jabatan="<?= htmlspecialchars($su['jabatan'] ?? '', ENT_QUOTES) ?>"
                                            data-id="<?= htmlspecialchars(!empty($su['username']) ? $su['username'] : (string)$su['id'], ENT_QUOTES) ?>">
                                        <?= htmlspecialchars($su['nama'] !== '' ? $su['nama'] : $su['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="surat-group">
                        <label for="suratJabatan">Jabatan / Bagian <span class="req">*</span></label>
                        <div class="surat-input-wrap">
                            <span class="material-symbols-outlined">badge</span>
                            <input type="text" id="suratJabatan" placeholder="Terisi otomatis dari data user" readonly>
                        </div>
                    </div>
                </div>

                <div class="surat-row-2">
                    <div class="surat-group">
                        <label for="suratTglSurat">Tanggal Surat <span class="req">*</span></label>
                        <div class="surat-input-wrap">
                            <span class="material-symbols-outlined">calendar_today</span>
                            <input type="date" id="suratTglSurat" onchange="refreshSuratQrs()">
                        </div>
                    </div>
                    <div class="surat-group">
                        <label for="suratNomor">Nomor Surat</label>
                        <div class="surat-input-wrap">
                            <span class="material-symbols-outlined">tag</span>
                            <input type="text" id="suratNomor" placeholder="cth: 001/IT/X/2026">
                        </div>
                    </div>
                </div>

                <div class="surat-group">
                    <label for="suratKeterangan">Keterangan Tambahan</label>
                    <textarea id="suratKeterangan" rows="3" placeholder="Catatan tambahan untuk surat (opsional)"></textarea>
                </div>

                <fieldset class="surat-checklist-group">
                    <legend>Jenis Pekerjaan</legend>
                    <div class="surat-checklist-options">
                        <?php foreach (['Instalasi', 'Uji Fungsi', 'Training', 'Kalibrasi', 'Perbaikan', 'Pemeliharaan'] as $jenisPekerjaan): ?>
                            <label><input type="checkbox" name="suratJenisPekerjaan" value="<?= htmlspecialchars($jenisPekerjaan, ENT_QUOTES) ?>" onchange="renderSuratPreview()"> <?= htmlspecialchars($jenisPekerjaan) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <fieldset class="surat-checklist-group">
                    <legend>Tindak Lanjut</legend>
                    <div class="surat-checklist-options">
                        <?php foreach (['Penggantian spare part', 'Pengajuan barang baru', 'Dikirim ke vendor untuk perbaikan'] as $tindakLanjut): ?>
                            <label><input type="checkbox" name="suratTindakLanjut" value="<?= htmlspecialchars($tindakLanjut, ENT_QUOTES) ?>" onchange="renderSuratPreview()"> <?= htmlspecialchars($tindakLanjut) ?></label>
                        <?php endforeach; ?>
                        <label><input type="checkbox" name="suratTindakLanjut" value="Lainnya" onchange="onSuratTindakLanjutChange()"> Lainnya</label>
                    </div>
                </fieldset>

                <div class="surat-group surat-lainnya-group" id="suratTindakLanjutLainnyaGroup" hidden>
                    <label for="suratTindakLanjutLainnya">Tindak Lanjut Lainnya</label>
                    <div class="surat-input-wrap">
                        <span class="material-symbols-outlined">edit_note</span>
                        <input type="text" id="suratTindakLanjutLainnya" maxlength="120" placeholder="Tulis tindak lanjut lainnya..." oninput="renderSuratPreview()">
                    </div>
                </div>
            </div>

            <!-- Hidden Canvas for QR Generator -->
            <canvas id="suratQrCanvas" width="360" height="360" style="display:none;"></canvas>

            <!-- Checklist Persetujuan -->
            <div class="surat-approval-box" id="suratApprovalBox">
                <label class="surat-approval-label" for="suratApprovalCheck">
                    <input type="checkbox" id="suratApprovalCheck" onchange="onSuratApprovalChange()">
                    <div class="surat-approval-text">
                        <strong>Saya menyetujui penggunaan tanda tangan digital (TTE)</strong>
                        <span>Dengan mencentang ini, saya menyatakan data pada surat ini benar.</span>
                    </div>
                </label>
            </div>
        </div>

        <!-- Body 2: Tampilan Surat Jadi (Dokumen Resmi Siap Cetak) -->
        <div class="surat-modal-body" id="suratDocumentPreviewSection" style="display: none;">
            <div class="surat-paper-wrapper">
                <iframe id="suratPreviewFrame" class="surat-preview-frame" title="Pratinjau Surat Kerusakan"></iframe>
            </div>
        </div>

        <!-- Footer aksi: tetap di bawah kartu, tidak ikut tergulung -->
        <div class="surat-modal-footer">
            <button type="button" class="surat-btn surat-btn--outline" onclick="closeSuratModal()">
                <span class="material-symbols-outlined">close</span> <span id="suratFooterCloseLabel">Batal</span>
            </button>
            <button type="button" class="surat-btn surat-btn--outline" id="suratBtnEdit" onclick="editSuratTersimpan()" style="display:none;">
                <span class="material-symbols-outlined">edit</span> Edit Surat
            </button>
            <button type="button" class="surat-btn surat-btn--print" id="suratBtnCetak" disabled onclick="cetakSurat()">
                <span class="material-symbols-outlined">print</span> <span id="suratBtnCetakLabel">Cetak Surat</span>
            </button>
        </div>

    </div>
</div>

<!-- ===== FRAME CETAK SURAT (hidden, khusus @media print) ===== -->
<div id="suratCetakFrame" class="surat-cetak-frame" aria-hidden="true">
    <!-- Diisi JS saat cetak -->
</div>
