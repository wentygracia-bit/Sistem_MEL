<?php
require_once __DIR__ . '/../layouts/header.php';
?>

<!-- Header Halaman (di luar card) -->
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 800; color: #1e330c; margin-bottom: 4px;">
            <i class="fa-solid fa-rotate-left" style="color: var(--primary-dark);"></i> Permintaan Perbaikan &amp; Klarifikasi
        </h1>
        <p style="color: var(--text-muted); font-size: 0.88rem; margin: 0;">
            Daftar permintaan perbaikan laporan lapangan dari Project Leader.
        </p>
    </div>
</div>

<div class="card">

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th style="width: 50px; text-align: center;">No</th>
                    <th>Kegiatan & Proyek</th>
                    <th>Pemohon (PL)</th>
                    <th>Ditugaskan ke (Staf)</th>
                    <th>Tanggal Permintaan</th>
                    <th>Uraian Permintaan Perbaikan</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($corrections)): ?>
                    <tr><td colspan="8" style="text-align: center; color: var(--text-muted); padding: 30px;">Tidak ada permintaan perbaikan aktif.</td></tr>
                <?php else: ?>
                    <?php 
                    $no = 1;
                    foreach ($corrections as $c): 
                    ?>
                        <tr>
                            <td style="text-align: center; font-weight: 600; color: #475569;"><?= $no++ ?></td>
                            <td>
                                <div style="font-weight: 700; color: #0f172a; max-width: 200px;"><?= htmlspecialchars($c['activity_name']) ?></div>
                                <div style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($c['project_name']) ?></div>
                            </td>
                            <td><?= htmlspecialchars($c['requested_by_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($c['assigned_to_name'] ?? '-') ?></td>
                            <td><?= date('d M Y', strtotime($c['request_date'])) ?></td>
                            <td>
                                <div style="font-size: 0.85rem; max-width: 250px;"><?= htmlspecialchars($c['description']) ?></div>
                            </td>
                            <td>
                                <?php if ($c['status'] === 'Direspons'): ?>
                                    <span class="badge badge-success"><i class="fa-solid fa-reply"></i> Direspons</span>
                                <?php else: ?>
                                    <span class="badge badge-warning"><i class="fa-solid fa-clock"></i> Diminta</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?= BASE_URL ?>/corrections/detail?id=<?= $c['correction_id'] ?>" class="btn btn-secondary btn-sm">
                                    <i class="fa-solid fa-comments"></i> Rincian & Respons
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
require_once __DIR__ . '/../layouts/footer.php';
?>
