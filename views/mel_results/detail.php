<?php
require_once __DIR__ . '/../layouts/header.php';
$isStaff    = AuthHelper::isMelRole($currentUser['role_id']);
$isPL       = ((int)$currentUser['role_id'] === 3);
$isDirector = ((int)$currentUser['role_id'] === 4);
$isReviewer = ($isPL || $isDirector);
$canEdit    = $isStaff && in_array($result['status'], ['Draf', 'Direvisi', 'Ditolak'], true);
$canDecide  = ($isPL && $result['status'] === 'Menunggu PL') || ($isDirector && $result['status'] === 'Diajukan');

$rawSummary = $result['result_summary'] ?? '';
$parsedCapaian = $parsedKendala = $parsedStrategi = $parsedTindakLanjut = '';
if (preg_match('/Capaian:\s*(.*?)(?=\n\s*Kendala:|$)/is', $rawSummary, $m)) $parsedCapaian = trim($m[1]);
if (preg_match('/Kendala:\s*(.*?)(?=\n\s*Strategi:|$)/is', $rawSummary, $m)) $parsedKendala = trim($m[1]);
if (preg_match('/Strategi:\s*(.*?)(?=\n\s*Tindak Lanjut:|$)/is', $rawSummary, $m)) $parsedStrategi = trim($m[1]);
if (preg_match('/Tindak Lanjut:\s*(.*)/is', $rawSummary, $m)) $parsedTindakLanjut = trim($m[1]);
if ($parsedCapaian === '' && $parsedKendala === '' && $parsedStrategi === '' && $parsedTindakLanjut === '') {
    $parsedCapaian = $rawSummary;
}
?>

<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
    <a href="<?= BASE_URL ?>/mel-results" class="btn btn-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar Rekap MEL
    </a>
    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
        <?php if ($result['status'] === 'Disetujui'): ?>
            <span style="font-size: 0.85rem; font-weight: 700; color: #15803d;">Status: Disetujui</span>
        <?php elseif (in_array($result['status'], ['Direvisi', 'Ditolak'], true)): ?>
            <span style="font-size: 0.85rem; font-weight: 700; color: #b91c1c;">Status: Perlu Revisi</span>
        <?php elseif ($result['status'] === 'Draf'): ?>
            <span style="font-size: 0.85rem; font-weight: 700; color: #475569;">Status: Draf</span>
        <?php elseif ($result['status'] === 'Menunggu PL'): ?>
            <span style="font-size: 0.85rem; font-weight: 700; color: #b45309;">Status: Menunggu PL</span>
        <?php else: ?>
            <span style="font-size: 0.85rem; font-weight: 700; color: #b45309;">Status: Menunggu Direktur</span>
        <?php endif; ?>

        <?php if ($isStaff || $isReviewer): ?>
            <a href="<?= BASE_URL ?>/mel-results/export-pdf?id=<?= $result['mel_result_id'] ?>" target="_blank" class="btn btn-secondary btn-sm" title="Cetak / Unduh PDF">
                <i class="fa-solid fa-file-pdf" style="color: #dc2626;"></i> PDF
            </a>
            <a href="<?= BASE_URL ?>/mel-results/export-excel?id=<?= $result['mel_result_id'] ?>" class="btn btn-secondary btn-sm" title="Export Excel">
                <i class="fa-solid fa-file-excel" style="color: #15803d;"></i> Excel
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($isStaff && in_array($result['status'], ['Direvisi', 'Ditolak'], true) && !empty($result['approval_notes'])): ?>
    <div style="background: #fff1f2; border: 1px solid #fecdd3; border-left: 4px solid #dc2626; border-radius: var(--radius-sm); padding: 14px 16px; margin-bottom: 16px;">
        <div style="font-size: 0.84rem; font-weight: 700; color: #991b1b; margin-bottom: 4px;">
            <i class="fa-solid fa-circle-exclamation"></i> Catatan Revisi dari Direktur (<?= htmlspecialchars($result['approver_name'] ?? 'Direktur') ?> — <?= date('d M Y', strtotime($result['approval_date'])) ?>):
        </div>
        <div style="font-size: 0.88rem; color: #1e293b;"><?= nl2br(htmlspecialchars($result['approval_notes'])) ?></div>
    </div>
<?php elseif ($isStaff && $result['status'] === 'Disetujui' && !empty($result['approval_date'])): ?>
    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-left: 4px solid #16a34a; border-radius: var(--radius-sm); padding: 12px 16px; margin-bottom: 16px; font-size: 0.86rem; color: #166534;">
        <i class="fa-solid fa-stamp"></i> Rekap ini telah <strong>Disetujui</strong> oleh <?= htmlspecialchars($result['approver_name'] ?? 'Direktur') ?> pada <?= date('d F Y', strtotime($result['approval_date'])) ?>.
    </div>
<?php endif; ?>

<style>
.rekap-detail-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 20px;
}
@media (min-width: 992px) {
    .rekap-detail-grid.is-reviewer {
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
        align-items: start;
    }
    .rekap-sticky-panel {
        position: sticky;
        top: 85px;
        align-self: start;
        height: fit-content;
    }
}
</style>

<div class="rekap-detail-grid <?= $isReviewer ? 'is-reviewer' : '' ?>">
    <!-- Konten Utama Rekap -->
    <div>
        <!-- BAGIAN A: HASIL REKAP OTOMATIS -->
        <div class="card" style="margin-bottom: 18px;">
            <div class="card-header">
                <h2 class="card-title"><i class="fa-solid fa-database" style="color: var(--primary-dark);"></i> A. Hasil Rekap Otomatis</h2>
            </div>

            <!-- Informasi Proyek & Periode -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 14px; padding-bottom: 14px; border-bottom: 1px dashed var(--border-color); margin-bottom: 14px;">
                <div>
                    <div style="font-size: 0.76rem; color: var(--text-muted);">Proyek</div>
                    <div style="font-weight: 700; color: #0f172a;"><?= htmlspecialchars($result['project_name']) ?></div>
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($result['project_code']) ?></div>
                </div>
                <div>
                    <div style="font-size: 0.76rem; color: var(--text-muted);">Periode Proyek</div>
                    <div style="font-weight: 600; color: #1e293b;">
                        <?php if (!empty($result['project_start_date']) || !empty($result['project_end_date'])): ?>
                            <?= !empty($result['project_start_date']) ? date('d M Y', strtotime($result['project_start_date'])) : '-' ?>
                            s/d
                            <?= !empty($result['project_end_date']) ? date('d M Y', strtotime($result['project_end_date'])) : '-' ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <div style="font-size: 0.76rem; color: var(--text-muted);">Periode Rekap & Tanggal Dibuat</div>
                    <div style="font-weight: 600; color: #1e293b;">Periode: <?= htmlspecialchars($result['periode_rekap'] ?? '-') ?></div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">Dibuat: <?= date('d F Y', strtotime($result['submission_date'])) ?> oleh <?= htmlspecialchars($result['submitter_name']) ?></div>
                </div>
            </div>

            <!-- Anggota Terlibat -->
            <div style="padding-bottom: 14px; border-bottom: 1px dashed var(--border-color); margin-bottom: 14px;">
                <div style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted); margin-bottom: 6px;">Anggota yang Terlibat</div>
                <?php if (!empty($members)): ?>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                        <?php foreach ($members as $m): ?>
                            <span class="badge badge-info" style="font-weight: 500;">
                                <?= htmlspecialchars($m['name']) ?><?= !empty($m['member_role']) ? ' (' . htmlspecialchars($m['member_role']) . ')' : '' ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <span style="font-size: 0.82rem; color: var(--text-muted);">Tidak ada data anggota proyek.</span>
                <?php endif; ?>
            </div>

            <!-- Daftar Kegiatan & Periode -->
            <div style="padding-bottom: 14px; border-bottom: 1px dashed var(--border-color); margin-bottom: 14px;">
                <div style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted); margin-bottom: 8px;">Kegiatan Proyek</div>
                <?php if (!empty($activities)): ?>
                    <div style="overflow-x: auto;">
                        <table class="table" style="font-size: 0.82rem; margin-bottom: 0;">
                            <thead>
                                <tr>
                                    <th>Nama Kegiatan</th>
                                    <th>Periode Kegiatan</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activities as $act): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($act['activity_name']) ?></strong></td>
                                        <td>
                                            <?php if (!empty($act['start_date']) || !empty($act['end_date'])): ?>
                                                <?= !empty($act['start_date']) ? date('d M Y', strtotime($act['start_date'])) : '-' ?>
                                                s/d
                                                <?= !empty($act['end_date']) ? date('d M Y', strtotime($act['end_date'])) : '-' ?>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge badge-info"><?= htmlspecialchars($act['status'] ?? '-') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="color: var(--text-muted); font-size: 0.82rem;">Belum ada kegiatan tercatat.</p>
                <?php endif; ?>
            </div>

            <!-- Capaian Indikator -->
            <div style="padding-bottom: 14px; border-bottom: 1px dashed var(--border-color); margin-bottom: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; flex-wrap: wrap; gap: 6px;">
                    <span style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">Capaian Indikator Aktual</span>
                    <?php if ($avgProgress !== null): ?>
                        <span class="badge badge-success">Rata-rata Capaian Terukur: <?= $avgProgress ?>%</span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($indicators)): ?>
                    <div style="overflow-x: auto;">
                        <table class="table" style="font-size: 0.82rem; margin-bottom: 0;">
                            <thead>
                                <tr>
                                    <th>Indikator & Jenis</th>
                                    <th style="text-align: center;">Target</th>
                                    <th style="text-align: center;">Realisasi</th>
                                    <th style="text-align: center;">Persentase Capaian</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($indicators as $ind):
                                    $isQual    = ($ind['activity_type'] ?? 'Kuantitatif') === 'Kualitatif';
                                    $targetVal = (float)($ind['target_value'] ?? 0);
                                    $realVal   = (float)($ind['total_realization'] ?? 0);
                                    $unit      = htmlspecialchars($ind['unit'] ?? '');
                                    $pct       = MELResult::computePercentage($ind['activity_type'] ?? 'Kuantitatif', $targetVal, $realVal);
                                ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 600; color: #1e293b;"><?= htmlspecialchars($ind['indicator_name']) ?></div>
                                            <div style="font-size: 0.72rem; color: var(--text-muted);">
                                                <?= htmlspecialchars($ind['activity_name']) ?> &bull; <strong><?= htmlspecialchars($ind['activity_type'] ?? 'Kuantitatif') ?></strong>
                                            </div>
                                        </td>
                                        <td style="text-align: center; font-weight: 600;">
                                            <?php if ($isQual): ?>
                                                <span style="font-size: 0.75rem; color: #b45309;"><?= htmlspecialchars($ind['target_description'] ?: 'Kualitatif') ?></span>
                                            <?php elseif ($targetVal > 0): ?>
                                                <?= number_format($targetVal, 0, ',', '.') ?> <span style="font-size: 0.72rem; color: var(--text-muted);"><?= $unit ?></span>
                                            <?php else: ?>
                                                <span style="color: var(--text-muted);">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center; font-weight: 700; color: #2e4a16;">
                                            <?php if ($isQual): ?>
                                                <span style="font-size: 0.75rem; color: #64748b;"><?= htmlspecialchars($ind['eval_result'] ?? '-') ?></span>
                                            <?php else: ?>
                                                <?= number_format($realVal, 0, ',', '.') ?> <span style="font-size: 0.72rem; color: var(--text-muted);"><?= $unit ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($pct !== null):
                                                $color = $pct >= 80 ? '#16a34a' : ($pct >= 50 ? '#b45309' : '#dc2626');
                                            ?>
                                                <div style="font-weight: 700; color: <?= $color ?>;"><?= $pct ?>%</div>
                                                <div style="background: #f1f5f9; border-radius: 4px; height: 5px; margin-top: 3px; overflow: hidden;">
                                                    <div style="background: <?= $color ?>; width: <?= min(100, $pct) ?>%; height: 100%;"></div>
                                                </div>
                                            <?php else: ?>
                                                <span style="font-size: 0.75rem; color: #475569;"><?= htmlspecialchars($ind['eval_result'] ?: ($ind['eval_notes'] ?: '-')) ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="color: var(--text-muted); font-size: 0.82rem;">Belum ada data indikator.</p>
                <?php endif; ?>
            </div>

            <!-- Catatan Evaluasi Project Leader -->
            <div>
                <div style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted); margin-bottom: 8px;">Catatan Evaluasi Project Leader</div>
                <?php if (!empty($evaluations)): ?>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($evaluations as $ev): ?>
                            <div style="padding: 10px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-sm);">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 3px;">
                                    <strong style="font-size: 0.82rem; color: #0f172a;"><?= htmlspecialchars($ev['activity_name']) ?> — <?= htmlspecialchars($ev['indicator_name']) ?></strong>
                                    <span class="badge badge-info"><?= htmlspecialchars($ev['result'] ?? '-') ?></span>
                                </div>
                                <div style="font-size: 0.82rem; color: #334155;"><?= nl2br(htmlspecialchars($ev['notes'] ?? '-')) ?></div>
                                <div style="font-size: 0.72rem; color: var(--text-muted); margin-top: 3px;">
                                    <?= htmlspecialchars($ev['evaluator_name']) ?> &bull; <?= date('d M Y', strtotime($ev['evaluation_date'])) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <span style="font-size: 0.82rem; color: var(--text-muted);">Belum ada catatan evaluasi dari Project Leader.</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- BAGIAN B: RINGKASAN CAPAIAN & KENDALA (OPSIONAL) -->
        <div class="card">
            <div class="card-header">
                <h2 class="card-title"><i class="fa-solid fa-file-lines" style="color: var(--primary-dark);"></i> B. Ringkasan Capaian & Kendala <span style="font-size: 0.78rem; font-weight: 400; color: var(--text-muted);">(Opsional)</span></h2>
            </div>

            <?php if ($canEdit): ?>
                <form action="<?= BASE_URL ?>/mel-results/resubmit" method="POST">
                    <input type="hidden" name="mel_result_id" value="<?= $result['mel_result_id'] ?>">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; margin-bottom: 16px;">
                        <div class="form-group">
                            <label class="form-label">Ringkasan Capaian</label>
                            <textarea name="summary_capaian" class="form-control" rows="4" placeholder="Opsional: catatan ringkasan capaian proyek..."><?= htmlspecialchars($parsedCapaian) ?></textarea>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kendala Pelaksanaan</label>
                            <textarea name="summary_kendala" class="form-control" rows="4" placeholder="Opsional: catat kendala pelaksanaan jika ada..."><?= htmlspecialchars($parsedKendala) ?></textarea>
                        </div>
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                        <?php if ($result['status'] === 'Draf'): ?>
                            <button type="submit" name="action_type" value="save_draft" class="btn btn-secondary">
                                <i class="fa-solid fa-floppy-disk"></i> Simpan Draf
                            </button>
                        <?php endif; ?>
                        <button type="submit" name="action_type" value="send_to_director" class="btn btn-primary">
                            <i class="fa-solid fa-paper-plane"></i> <?= $result['status'] === 'Draf' ? 'Kirim ke Project Leader' : 'Kirim Ulang ke Project Leader' ?>
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                    <?php foreach ([['Ringkasan Capaian', $parsedCapaian, '#2e4a16', '#f4faeb'], ['Kendala Pelaksanaan', $parsedKendala, '#b45309', '#fffbeb']] as [$label, $val, $hcol, $bg]): ?>
                        <div style="background: <?= $bg ?>; border-radius: var(--radius-sm); padding: 12px; border-left: 3px solid <?= $hcol ?>;">
                            <div style="font-size: 0.75rem; font-weight: 700; color: <?= $hcol ?>; margin-bottom: 5px;"><?= $label ?></div>
                            <div style="font-size: 0.85rem; color: #334155; line-height: 1.5;"><?= nl2br(htmlspecialchars($val !== '' ? $val : '—')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isReviewer): ?>
        <!-- Kolom Kanan Khusus Project Leader & Direktur: Riwayat & Keputusan -->
        <div class="rekap-sticky-panel">
            <div class="card" style="border: 2px solid <?= $result['status'] === 'Disetujui' ? 'var(--primary)' : 'var(--border-color)' ?>;">
                <div class="card-header">
                    <h2 class="card-title"><i class="fa-solid fa-signature" style="color: var(--primary-dark);"></i> <?= $isPL ? 'Persetujuan Project Leader' : 'Pengesahan Direktur' ?></h2>
                </div>

                <?php if (!empty($approvalHistory)): ?>
                    <div style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px;">
                        <?php foreach ($approvalHistory as $hist):
                            $isOk = in_array($hist['decision'], ['Disetujui', 'Disetujui PL'], true);
                        ?>
                            <div style="background: <?= $isOk ? '#f4faeb' : '#fff1f2' ?>; border: 1px solid <?= $isOk ? '#b5ce88' : '#fecdd3' ?>; border-radius: var(--radius-sm); padding: 12px 14px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                    <span class="badge <?= $isOk ? 'badge-success' : 'badge-danger' ?>">
                                        <i class="fa-solid fa-stamp"></i> <?= htmlspecialchars($hist['decision']) ?>
                                    </span>
                                    <span style="font-size: 0.78rem; color: var(--text-muted);"><?= date('d M Y', strtotime($hist['approval_date'])) ?></span>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);">
                                    Oleh: <strong><?= htmlspecialchars($hist['approver_name']) ?></strong> (<?= htmlspecialchars($hist['approver_role']) ?>)
                                </div>
                                <?php if (!empty($hist['notes'])): ?>
                                    <div style="background: #fff; padding: 8px 10px; border-radius: 6px; border: 1px solid #e2e8f0; font-size: 0.84rem; color: #1e293b; margin-top: 6px;">
                                        <?= nl2br(htmlspecialchars($hist['notes'])) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div style="padding: 14px; background: #fefce8; border: 1px solid #fef08a; border-radius: var(--radius-sm); margin-bottom: 16px; font-size: 0.86rem; color: #854d0e;">
                        <i class="fa-solid fa-clock" style="color: #ca8a04;"></i> Rekap ini menunggu pemeriksaan dan keputusan.
                    </div>
                <?php endif; ?>

                <?php if ($canDecide): ?>
                    <div style="margin-top: 10px; padding-top: 16px; border-top: 1px dashed var(--border-color);">
                        <h3 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 12px;"><i class="fa-solid fa-pen-nib"></i> <?= $isPL ? 'Keputusan Project Leader' : 'Keputusan Direktur' ?></h3>
                        <form action="<?= BASE_URL ?>/mel-results/approve" method="POST" id="reviewerDecisionForm">
                            <input type="hidden" name="mel_result_id" value="<?= $result['mel_result_id'] ?>">
                            <input type="hidden" name="decision" id="reviewerDecisionInput" value="Disetujui">

                            <div class="form-group" style="margin-bottom: 14px;">
                                <label class="form-label">Catatan <span id="notesRequiredMark" style="color: #dc2626; display: none;">* (Wajib untuk revisi)</span></label>
                                <textarea name="notes" id="reviewerNotesInput" class="form-control" rows="4" placeholder="Tulis catatan persetujuan atau arahan perbaikan jika meminta revisi..."></textarea>
                            </div>

                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                <button type="submit" onclick="return submitReviewerDecision('Disetujui')" class="btn btn-primary" style="background: #16a34a; border-color: #16a34a;">
                                    <i class="fa-solid fa-check"></i> Setujui
                                </button>
                                <button type="submit" onclick="return submitReviewerDecision('Direvisi')" class="btn btn-secondary" style="background: #fff1f2; color: #b91c1c; border-color: #fecdd3;">
                                    <i class="fa-solid fa-rotate-left"></i> Minta Revisi
                                </button>
                            </div>
                        </form>
                    </div>

                    <script>
                    function submitReviewerDecision(decision) {
                        document.getElementById('reviewerDecisionInput').value = decision;
                        const notesEl = document.getElementById('reviewerNotesInput');
                        const markEl  = document.getElementById('notesRequiredMark');
                        if (decision === 'Direvisi') {
                            markEl.style.display = 'inline';
                            if (!notesEl.value.trim()) {
                                alert('Catatan perbaikan wajib diisi jika meminta revisi.');
                                notesEl.focus();
                                return false;
                            }
                        }
                        return true;
                    }
                    </script>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php
require_once __DIR__ . '/../layouts/footer.php';
?>
