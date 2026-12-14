<?php
require_once __DIR__ . '/../layouts/header.php';
$isDirector = ((int)$currentUser['role_id'] === 4);
$isPL       = ((int)$currentUser['role_id'] === 3);
$isReviewer = ($isDirector || $isPL);
$exportQuery = http_build_query(array_filter([
    'search'     => $_GET['search'] ?? '',
    'project_id' => $_GET['project_id'] ?? '',
    'status'     => $_GET['status'] ?? '',
    'periode'    => $_GET['periode'] ?? '',
]));

$renderStatusBadge = static function (string $status): string {
    if ($status === 'Disetujui') {
        return '<span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Disetujui</span>';
    }
    if (in_array($status, ['Direvisi', 'Ditolak'], true)) {
        return '<span class="badge badge-danger" style="background: #fff1f2; color: #b91c1c; border: 1px solid #fecdd3;"><i class="fa-solid fa-rotate-left"></i> Perlu Revisi</span>';
    }
    if ($status === 'Draf') {
        return '<span class="badge" style="background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;"><i class="fa-solid fa-file-pen"></i> Draf</span>';
    }
    if ($status === 'Menunggu PL') {
        return '<span class="badge badge-warning"><i class="fa-solid fa-user-clock"></i> Menunggu PL</span>';
    }
    return '<span class="badge badge-warning"><i class="fa-solid fa-hourglass-half"></i> Menunggu Direktur</span>';
};
?>

<div class="card">
    <div class="card-header" style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px;">
        <div>
            <h2 class="card-title">
                <i class="fa-solid fa-chart-bar" style="color: var(--primary-dark);"></i>
                <?= $isDirector ? 'Pemeriksaan & Pengesahan Rekap MEL' : ($isPL ? 'Pemeriksaan Rekap MEL (Project Leader)' : 'Penyusunan Rekap MEL') ?>
            </h2>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">
                <?= $isDirector
                    ? 'Daftar Rekap MEL yang telah disetujui Project Leader untuk diperiksa dan disahkan.'
                    : ($isPL
                        ? 'Daftar Rekap MEL proyek Anda dari Staf MEL untuk diperiksa sebelum diteruskan ke Direktur.'
                        : 'Susun rekap capaian proyek berdasarkan data aktual, periksa hasilnya, lalu kirimkan ke Project Leader.') ?>
            </div>
        </div>

        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <form action="<?= BASE_URL ?>/mel-results" method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <div style="position: relative;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.85rem;"></i>
                    <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Cari proyek atau pengirim..." class="form-control" style="padding-left: 32px; width: 210px; height: 38px;">
                </div>

                <select name="project_id" class="form-control" style="width: 195px; height: 38px;" onchange="this.form.submit()">
                    <option value="">Semua Proyek</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?= (int)$p['project_id'] ?>" <?= ((int)($_GET['project_id'] ?? 0) === (int)$p['project_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($p['project_code'] . ' — ' . mb_substr($p['project_name'], 0, 30)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <?php if (!$isReviewer): ?>
                    <select name="status" class="form-control" style="width: 175px; height: 38px;" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="Draf" <?= (($_GET['status'] ?? '') === 'Draf') ? 'selected' : '' ?>>Draf</option>
                        <option value="Menunggu PL" <?= (($_GET['status'] ?? '') === 'Menunggu PL') ? 'selected' : '' ?>>Menunggu PL</option>
                        <option value="Diajukan" <?= (($_GET['status'] ?? '') === 'Diajukan') ? 'selected' : '' ?>>Menunggu Direktur</option>
                        <option value="Direvisi" <?= (($_GET['status'] ?? '') === 'Direvisi') ? 'selected' : '' ?>>Perlu Revisi</option>
                        <option value="Disetujui" <?= (($_GET['status'] ?? '') === 'Disetujui') ? 'selected' : '' ?>>Disetujui</option>
                    </select>
                <?php endif; ?>

                <input type="month" name="periode" value="<?= htmlspecialchars($_GET['periode'] ?? '') ?>" class="form-control" style="width: 150px; height: 38px;" title="Filter periode rekap" onchange="this.form.submit()">
            </form>

            <a href="<?= BASE_URL ?>/mel-results/export-pdf?<?= $exportQuery ?>" target="_blank" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;" title="Cetak / Unduh PDF">
                <i class="fa-solid fa-file-pdf" style="color: #dc2626;"></i> PDF
            </a>
            <a href="<?= BASE_URL ?>/mel-results/export-excel?<?= $exportQuery ?>" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;" title="Export Excel">
                <i class="fa-solid fa-file-excel" style="color: #15803d;"></i> Excel
            </a>

            <?php if (!$isReviewer && AuthHelper::isMelRole($currentUser['role_id'])): ?>
                <button type="button" onclick="toggleModal('modalCreateMEL')" class="btn btn-primary" style="height: 38px; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-plus"></i> Buat Rekap Baru
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isReviewer): ?>
        <!-- TAMPILAN KHUSUS PROJECT LEADER & DIREKTUR: DIKELOMPOKKAN PER STATUS -->
        <?php
        $reviewerGroups = $isPL
            ? [
                ['title' => 'Menunggu Persetujuan Anda',          'items' => $pendingList,  'color' => '#b45309', 'bg' => '#fefce8', 'icon' => 'fa-hourglass-half'],
                ['title' => 'Perlu Revisi',                       'items' => $revisionList, 'color' => '#b91c1c', 'bg' => '#fff1f2', 'icon' => 'fa-rotate-left'],
                ['title' => 'Diteruskan ke Direktur / Disetujui', 'items' => $approvedList, 'color' => '#15803d', 'bg' => '#f0fdf4', 'icon' => 'fa-circle-check'],
            ]
            : [
                ['title' => 'Menunggu Persetujuan', 'items' => $pendingList,  'color' => '#b45309', 'bg' => '#fefce8', 'icon' => 'fa-hourglass-half'],
                ['title' => 'Disetujui',            'items' => $approvedList, 'color' => '#15803d', 'bg' => '#f0fdf4', 'icon' => 'fa-circle-check'],
            ];
        ?>
        <div style="padding: 16px; display: flex; flex-direction: column; gap: 20px;">
            <?php foreach ($reviewerGroups as $grp): ?>
                <div style="border: 1px solid var(--border-color); border-radius: var(--radius-md); overflow: hidden;">
                    <div style="padding: 10px 16px; background: <?= $grp['bg'] ?>; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                        <strong style="color: <?= $grp['color'] ?>; font-size: 0.92rem;">
                            <i class="fa-solid <?= $grp['icon'] ?>"></i> <?= $grp['title'] ?>
                        </strong>
                        <span class="badge badge-info"><?= count($grp['items']) ?> Rekap</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table" style="margin-bottom: 0;">
                            <thead>
                                <tr>
                                    <th style="width: 45px; text-align: center;">No</th>
                                    <th>Nama Proyek</th>
                                    <th>Periode Rekap</th>
                                    <th>Pengirim (Staf MEL)</th>
                                    <th>Tanggal Pengiriman</th>
                                    <th style="width: 1%; white-space: nowrap;">Status Pengesahan</th>
                                    <th style="min-width: 170px; white-space: nowrap;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($grp['items'])): ?>
                                    <tr>
                                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 18px;">
                                            Tidak ada rekap pada kategori ini.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($grp['items'] as $res): ?>
                                        <tr>
                                            <td style="text-align: center; font-weight: 600;"><?= $no++ ?></td>
                                            <td>
                                                <div style="font-weight: 700; color: #0f172a; font-size: 0.86rem;"><?= htmlspecialchars($res['project_name']) ?></div>
                                                <div style="font-size: 0.74rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($res['project_code']) ?></div>
                                            </td>
                                            <td style="font-weight: 600; font-size: 0.85rem;"><?= htmlspecialchars($res['periode_rekap'] ?? '-') ?></td>
                                            <td style="font-size: 0.85rem;"><?= htmlspecialchars($res['submitter_name']) ?></td>
                                            <td style="font-size: 0.84rem;"><?= date('d M Y', strtotime($res['submission_date'])) ?></td>
                                            <td style="white-space: nowrap;"><?= $renderStatusBadge($res['status']) ?></td>
                                            <td style="white-space: nowrap;">
                                                <div style="display: inline-flex; gap: 6px; align-items: center; flex-wrap: nowrap;">
                                                    <a href="<?= BASE_URL ?>/mel-results/detail?id=<?= $res['mel_result_id'] ?>" class="btn btn-primary btn-sm">
                                                        <i class="fa-solid fa-eye"></i> Detail
                                                    </a>
                                                    <a href="<?= BASE_URL ?>/mel-results/export-pdf?id=<?= $res['mel_result_id'] ?>" target="_blank" class="btn btn-secondary btn-sm" title="Unduh PDF">
                                                        <i class="fa-solid fa-file-pdf" style="color: #dc2626;"></i>
                                                    </a>
                                                    <a href="<?= BASE_URL ?>/mel-results/export-excel?id=<?= $res['mel_result_id'] ?>" class="btn btn-secondary btn-sm" title="Export Excel">
                                                        <i class="fa-solid fa-file-excel" style="color: #15803d;"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>
        <!-- TAMPILAN STAF MEL: PENYUSUN & PENGIRIM REKAP -->
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;">No</th>
                        <th>Proyek</th>
                        <th>Periode Rekap</th>
                        <th style="text-align: center;">Jumlah Kegiatan</th>
                        <th style="text-align: center;">Capaian Rata-rata</th>
                        <th style="width: 1%; white-space: nowrap;">Status</th>
                        <th style="min-width: 175px; white-space: nowrap;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($results)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px;">
                                <i class="fa-solid fa-circle-info" style="font-size: 1.8rem; color: #cbd5e1; margin-bottom: 8px; display: block;"></i>
                                Belum ada Rekap MEL. Klik <strong>+ Buat Rekap Baru</strong> untuk menyusun rekap dari data aktual.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($results as $res): ?>
                            <tr>
                                <td style="text-align: center; font-weight: 600; color: #475569;"><?= $no++ ?></td>
                                <td>
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.85rem;"><?= htmlspecialchars($res['project_name']) ?></div>
                                    <div style="font-size: 0.74rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($res['project_code']) ?></div>
                                </td>
                                <td style="font-size: 0.84rem; font-weight: 600;">
                                    <?= htmlspecialchars($res['periode_rekap'] ?? '-') ?>
                                    <div style="font-size: 0.72rem; color: var(--text-muted); font-weight: 400;"><?= date('d M Y', strtotime($res['submission_date'])) ?></div>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge" style="background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; font-weight: 600;">
                                        <?= (int)($res['total_activities'] ?? 0) ?> Kegiatan
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($res['avg_progress'] !== null): $pct = (float)$res['avg_progress']; ?>
                                        <div style="font-weight: 700; color: <?= $pct >= 80 ? '#16a34a' : ($pct >= 50 ? '#b45309' : '#dc2626') ?>; font-size: 0.92rem;">
                                            <?= $pct ?>%
                                        </div>
                                        <div style="background: #f1f5f9; border-radius: 4px; height: 4px; margin-top: 3px; overflow: hidden;">
                                            <div style="background: <?= $pct >= 80 ? '#16a34a' : ($pct >= 50 ? '#f59e0b' : '#dc2626') ?>; width: <?= min(100, $pct) ?>%; height: 100%;"></div>
                                        </div>
                                    <?php else: ?>
                                        <span style="font-size: 0.78rem; color: var(--text-muted);">Kualitatif / N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td style="white-space: nowrap;"><?= $renderStatusBadge($res['status']) ?></td>
                                <td style="white-space: nowrap;">
                                    <div style="display: inline-flex; gap: 6px; align-items: center; flex-wrap: nowrap;">
                                        <?php if ($res['status'] === 'Draf'): ?>
                                            <a href="<?= BASE_URL ?>/mel-results/detail?id=<?= $res['mel_result_id'] ?>" class="btn btn-primary btn-sm" title="Lanjutkan Penyusunan">
                                                <i class="fa-solid fa-pen-to-square"></i> Lanjutkan
                                            </a>
                                            <form action="<?= BASE_URL ?>/mel-results/delete" method="POST" style="display: inline;" onsubmit="return confirm('Hapus draf Rekap MEL untuk proyek &quot;<?= htmlspecialchars($res['project_name'], ENT_QUOTES) ?>&quot; periode <?= htmlspecialchars($res['periode_rekap'] ?? '-', ENT_QUOTES) ?>?');">
                                                <input type="hidden" name="mel_result_id" value="<?= (int)$res['mel_result_id'] ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" style="color: #dc2626;" title="Hapus Draf">
                                                    <i class="fa-solid fa-trash"></i> Hapus
                                                </button>
                                            </form>
                                        <?php elseif (in_array($res['status'], ['Direvisi', 'Ditolak'], true)): ?>
                                            <a href="<?= BASE_URL ?>/mel-results/detail?id=<?= $res['mel_result_id'] ?>" class="btn btn-primary btn-sm" style="background: #b45309; border-color: #b45309;" title="Perbaiki Rekap">
                                                <i class="fa-solid fa-pen-to-square"></i> Perbaiki
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= BASE_URL ?>/mel-results/detail?id=<?= $res['mel_result_id'] ?>" class="btn btn-secondary btn-sm" title="Lihat Detail">
                                                <i class="fa-solid fa-eye"></i> Detail
                                            </a>
                                            <?php if ($res['status'] === 'Disetujui'): ?>
                                                <a href="<?= BASE_URL ?>/mel-results/export-pdf?id=<?= $res['mel_result_id'] ?>" target="_blank" class="btn btn-secondary btn-sm" title="Unduh Laporan Final PDF">
                                                    <i class="fa-solid fa-file-pdf" style="color: #dc2626;"></i>
                                                </a>
                                                <a href="<?= BASE_URL ?>/mel-results/export-excel?id=<?= $res['mel_result_id'] ?>" class="btn btn-secondary btn-sm" title="Export Excel">
                                                    <i class="fa-solid fa-file-excel" style="color: #15803d;"></i>
                                                </a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!$isReviewer && AuthHelper::isMelRole($currentUser['role_id'])): ?>
<!-- Modal Buat Rekap Baru (Pilih Proyek & Periode, otomatis tarik data aktual) -->
<div id="modalCreateMEL" class="modal" style="display: none;">
    <div class="modal-content" style="max-width: 520px; width: 92%;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
            <div>
                <h3 style="font-size: 1.1rem; font-weight: 700; color: #1e330c;"><i class="fa-solid fa-chart-bar"></i> Buat Rekap MEL Baru</h3>
                <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">Pilih proyek dan periode. Sistem akan menyusun rancangan rekap otomatis dari data aktual.</p>
            </div>
            <button type="button" onclick="toggleModal('modalCreateMEL')" style="background: none; border: none; font-size: 1.3rem; cursor: pointer;">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/mel-results/create" method="POST">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label">Proyek *</label>
                <select name="project_id" class="form-control" required>
                    <option value="">-- Pilih Proyek --</option>
                    <?php foreach ($eligibleProjects as $p): ?>
                        <option value="<?= (int)$p['project_id'] ?>">
                            <?= htmlspecialchars($p['project_code'] . ' — ' . $p['project_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($eligibleProjects)): ?>
                    <small style="color: #b45309; display: block; margin-top: 6px;">
                        <i class="fa-solid fa-circle-info"></i> Belum ada proyek yang memiliki kegiatan dan data evaluasi Project Leader.
                    </small>
                <?php endif; ?>
            </div>

            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label">Periode Rekap</label>
                <div style="padding: 8px 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-sm); font-size: 0.85rem; color: #334155;">
                    <i class="fa-regular fa-calendar-check" style="color: #16a34a;"></i>
                    Otomatis: <strong><?= date('F Y') ?></strong>
                    <span style="display: block; font-size: 0.75rem; color: var(--text-muted); margin-top: 2px;">Tanggal pembuatan rekap dicatat otomatis oleh sistem (<?= date('d M Y') ?>).</span>
                </div>
                <label style="display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; font-size: 0.82rem; color: #475569; cursor: pointer;">
                    <input type="checkbox" name="custom_periode" value="1" id="toggleCustomPeriode" onchange="document.getElementById('customPeriodeWrap').style.display = this.checked ? 'block' : 'none';">
                    Ubah periode (untuk membuat rekap periode sebelumnya)
                </label>
                <div id="customPeriodeWrap" style="display: none; margin-top: 8px;">
                    <input type="month" name="periode" value="<?= date('Y-m') ?>" max="<?= date('Y-m') ?>" class="form-control">
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="toggleModal('modalCreateMEL')" class="btn btn-secondary">Batal</button>
                <button type="submit" class="btn btn-primary" <?= empty($eligibleProjects) ? 'disabled' : '' ?>><i class="fa-solid fa-wand-magic-sparkles"></i> Susun Rancangan Rekap</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    modal.style.display = (modal.style.display === 'none' || modal.style.display === '') ? 'flex' : 'none';
}
</script>
<?php endif; ?>

<?php
require_once __DIR__ . '/../layouts/footer.php';
?>
