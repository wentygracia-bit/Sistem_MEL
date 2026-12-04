<?php
require_once __DIR__ . '/../layouts/header.php';
require_once __DIR__ . '/../../models/Indicator.php';
$indModel = new Indicator();
?>

<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
    <a href="<?= BASE_URL ?>/projects" class="btn btn-secondary btn-sm">
        <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar Proyek
    </a>
    <div style="display: flex; gap: 8px;">
        <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Status: <?= htmlspecialchars($project['status']) ?></span>
        <span class="badge badge-info"><i class="fa-solid fa-globe"></i> <?= htmlspecialchars($project['public_status']) ?></span>
    </div>
</div>

<!-- Project Overview Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px;">
        <div>
            <span style="font-family: monospace; font-weight: 700; color: #1e330c; background: var(--primary-light); padding: 4px 10px; border-radius: 6px; font-size: 0.85rem;">
                <?= htmlspecialchars($project['project_code']) ?>
            </span>
            <h1 style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin-top: 8px;">
                <?= htmlspecialchars($project['project_name']) ?>
            </h1>
            <p style="color: #475569; margin-top: 8px; max-width: 800px; font-size: 0.95rem;">
                <?= nl2br(htmlspecialchars($project['description'] ?? 'Tidak ada deskripsi.')) ?>
            </p>
        </div>
        <div style="background: #f8fafc; padding: 14px 20px; border-radius: var(--radius-md); border: 1px solid var(--border-color); text-align: right;">
            <div style="font-size: 0.75rem; color: var(--text-muted);">Periode Program</div>
            <div style="font-weight: 700; font-size: 0.9rem; color: #1e293b;">
                <?= $project['start_date'] ? date('d M Y', strtotime($project['start_date'])) : '-' ?> s/d <?= $project['end_date'] ? date('d M Y', strtotime($project['end_date'])) : '-' ?>
            </div>
            <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 6px;">Dibuat oleh: <?= htmlspecialchars($project['creator_name'] ?? 'Sistem') ?></div>
        </div>
    </div>
</div>

<!-- Grid Members & Activities -->
<div class="<?= in_array((int)$currentUser['role_id'], [2, 3, 5]) ? 'grid-cols-2' : '' ?>">
    <!-- Project Members -->
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><i class="fa-solid fa-users" style="color: var(--primary-dark);"></i> Tim / Anggota Proyek</h2>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nama Anggota</th>
                        <th>Peran Proyek</th>
                        <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
                            <th style="width: 110px; text-align: center;">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr><td colspan="<?= in_array((int)$currentUser['role_id'], [2, 3, 5]) ? 3 : 2 ?>" style="text-align: center; color: var(--text-muted);">Belum ada anggota.</td></tr>
                    <?php else: ?>
                        <?php foreach ($members as $m): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($m['name']) ?></strong>
                                    <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($m['email']) ?></div>
                                </td>
                                <td><span class="badge badge-success"><?= htmlspecialchars($m['member_role'] ?: $m['role_name']) ?></span></td>
                                <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
                                    <td style="text-align: center;">
                                        <div style="display: inline-flex; gap: 6px; align-items: center;">
                                            <button type="button"
                                                    onclick="openEditMemberModal(<?= (int)$m['project_member_id'] ?>, <?= (int)$m['user_id'] ?>, '<?= htmlspecialchars($m['member_role'] ?: $m['role_name'], ENT_QUOTES) ?>')"
                                                    class="btn btn-secondary btn-sm" title="Edit Anggota">
                                                <i class="fa-solid fa-pen"></i>
                                            </button>
                                            <form action="<?= BASE_URL ?>/projects/remove-member" method="POST" style="display: inline;" onsubmit="return confirm('Hapus anggota ini dari proyek? Riwayat laporan dan aktivitas tidak akan terhapus.');">
                                                <input type="hidden" name="project_id" value="<?= $project['project_id'] ?>">
                                                <input type="hidden" name="project_member_id" value="<?= (int)$m['project_member_id'] ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" style="color: #dc2626;" title="Hapus Anggota">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
        <div style="margin-top: 20px; padding-top: 16px; border-top: 1px dashed var(--border-color);">
            <form action="<?= BASE_URL ?>/projects/add-member" method="POST" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap;">
                <input type="hidden" name="project_id" value="<?= $project['project_id'] ?>">
                <div style="flex: 2; min-width: 180px;">
                    <label class="form-label" style="font-size: 0.78rem;">Pilih Anggota</label>
                    <select name="user_id" id="addMemberUserSelect" class="form-control" onchange="syncMemberRole('addMemberUserSelect', 'addMemberRoleInput')" required>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= $u['user_id'] ?>" data-role="<?= htmlspecialchars($u['role_name'], ENT_QUOTES) ?>"><?= htmlspecialchars($u['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex: 2; min-width: 160px;">
                    <label class="form-label" style="font-size: 0.78rem;">Peran Proyek</label>
                    <input type="text" name="member_role" id="addMemberRoleInput" class="form-control" placeholder="Otomatis sesuai role akun" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm" style="height: 42px;">
                    <i class="fa-solid fa-user-plus"></i> Tambah
                </button>
            </form>
        </div>

        <!-- Modal Edit Anggota Proyek -->
        <div id="modalEditMember" class="modal" style="display: none;">
            <div class="modal-content" style="max-width: 460px; width: 92%;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                    <h3 style="font-size: 1.05rem; font-weight: 700; color: #1e330c;"><i class="fa-solid fa-user-pen"></i> Edit Anggota Proyek</h3>
                    <button type="button" onclick="document.getElementById('modalEditMember').style.display='none'" style="background: none; border: none; font-size: 1.25rem; cursor: pointer;">&times;</button>
                </div>
                <form action="<?= BASE_URL ?>/projects/edit-member" method="POST">
                    <input type="hidden" name="project_id" value="<?= $project['project_id'] ?>">
                    <input type="hidden" name="project_member_id" id="editMemberIdInput">
                    <div class="form-group" style="margin-bottom: 12px;">
                        <label class="form-label">Nama Anggota</label>
                        <select name="user_id" id="editMemberUserSelect" class="form-control" onchange="syncMemberRole('editMemberUserSelect', 'editMemberRoleInput')" required>
                            <?php foreach ($allUsers as $u): ?>
                                <option value="<?= $u['user_id'] ?>" data-role="<?= htmlspecialchars($u['role_name'], ENT_QUOTES) ?>"><?= htmlspecialchars($u['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 16px;">
                        <label class="form-label">Peran Proyek</label>
                        <input type="text" name="member_role" id="editMemberRoleInput" class="form-control" required>
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 8px;">
                        <button type="button" onclick="document.getElementById('modalEditMember').style.display='none'" class="btn btn-secondary btn-sm">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-floppy-disk"></i> Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
        function syncMemberRole(selectId, inputId) {
            const sel = document.getElementById(selectId);
            const inp = document.getElementById(inputId);
            if (!sel || !inp || sel.selectedIndex < 0) return;
            inp.value = sel.options[sel.selectedIndex].getAttribute('data-role') || '';
        }
        function openEditMemberModal(memberId, userId, role) {
            document.getElementById('editMemberIdInput').value = memberId;
            document.getElementById('editMemberUserSelect').value = userId;
            document.getElementById('editMemberRoleInput').value = role;
            document.getElementById('modalEditMember').style.display = 'flex';
        }
        document.addEventListener('DOMContentLoaded', function () {
            syncMemberRole('addMemberUserSelect', 'addMemberRoleInput');
        });
        </script>
        <?php endif; ?>
    </div>

    <!-- Quick Add Activity -->
    <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><i class="fa-solid fa-calendar-plus" style="color: var(--primary-dark);"></i> Tambah Rincian Kegiatan</h2>
        </div>
        <form action="<?= BASE_URL ?>/projects/create-activity" method="POST">
            <input type="hidden" name="project_id" value="<?= $project['project_id'] ?>">
            <div class="form-group">
                <label class="form-label">Nama Kegiatan *</label>
                <input type="text" name="activity_name" class="form-control" placeholder="Nama kegiatan teknis lapangan" required>
            </div>
            <div class="form-group">
                <label class="form-label">Lokasi Pelaksanaan</label>
                <input type="text" name="location" class="form-control" placeholder="Lokasi pelaksanaan kegiatan">
            </div>
            <div class="form-group">
                <label class="form-label">Jenis Kegiatan *</label>
                <select name="activity_type" class="form-control" required>
                    <option value="Kuantitatif" selected>Kuantitatif (Terukur Angka)</option>
                    <option value="Kualitatif">Kualitatif (Deskriptif/Narasi)</option>
                </select>
                <small style="color: var(--text-muted); font-size: 0.75rem; display: block; margin-top: 4px;">
                    <i class="fa-solid fa-circle-info"></i> <strong>Kuantitatif</strong>: hasil diukur dengan angka (jumlah peserta, bibit, dll). <strong>Kualitatif</strong>: hasil diukur secara deskriptif/naratif.
                </small>
            </div>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Mulai *</label>
                    <input type="date" name="start_date" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Selesai *</label>
                    <input type="date" name="end_date" class="form-control" required>
                </div>
            </div>
            <div style="margin-top: -6px; margin-bottom: 14px;">
                <small style="font-size: 0.78rem; color: #4b7a1e; display: flex; align-items: center; gap: 6px; font-weight: 500;">
                    <i class="fa-solid fa-bell"></i> Pengingat otomatis diatur sistem: 10 hari &amp; 3 hari sebelum kegiatan dimulai.
                </small>
            </div>
            <div class="form-group">
                <label class="form-label">Deskripsi / Ruang Lingkup</label>
                <textarea name="description" class="form-control" rows="2" placeholder="Tujuan & pelaksanaan"></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%;">
                <i class="fa-solid fa-plus"></i> Tambahkan Kegiatan
            </button>
        </form>
    </div>
    <?php endif; ?>
</div>

<!-- Activities & Indicators Breakdown -->
<div class="card">
    <div class="card-header" style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px;">
        <div>
            <h2 class="card-title"><i class="fa-solid fa-list-check" style="color: var(--primary-dark);"></i> Rincian Kegiatan & Indikator Kinerja</h2>
            <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">
                <?= (int)$currentUser['role_id'] === 4 ? 'Pantau daftar kegiatan dan target indikator capaian untuk proyek ini.' : 'Kelola kegiatan dan target indikator capaian untuk proyek ini.' ?>
            </div>
        </div>
        
        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <!-- Form Pencarian & Filter Kegiatan di Proyek Ini -->
            <form action="<?= BASE_URL ?>/projects/detail" method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <input type="hidden" name="id" value="<?= (int)$project['project_id'] ?>">
                
                <div style="position: relative;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.85rem;"></i>
                    <input type="text" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" placeholder="Cari nama kegiatan..." class="form-control" style="padding-left: 32px; width: 200px; height: 38px;">
                </div>

                <select name="status_act" class="form-control" style="width: 150px; height: 38px;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="Perencanaan" <?= (isset($_GET['status_act']) && $_GET['status_act'] === 'Perencanaan') ? 'selected' : '' ?>>Perencanaan</option>
                    <option value="Berjalan" <?= (isset($_GET['status_act']) && $_GET['status_act'] === 'Berjalan') ? 'selected' : '' ?>>Berjalan</option>
                    <option value="Selesai" <?= (isset($_GET['status_act']) && $_GET['status_act'] === 'Selesai') ? 'selected' : '' ?>>Selesai</option>
                </select>

                <button type="submit" class="btn btn-secondary btn-sm" style="height: 38px;" title="Cari kegiatan">
                    <i class="fa-solid fa-search"></i>
                </button>
                <?php if (!empty($_GET['q']) || !empty($_GET['status_act'])): ?>
                    <a href="<?= BASE_URL ?>/projects/detail?id=<?= (int)$project['project_id'] ?>" class="btn btn-secondary btn-sm" style="height: 38px; display: inline-flex; align-items: center;" title="Reset Filter Kegiatan">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                <?php endif; ?>
            </form>

            <span class="badge badge-info"><?= count($activities) ?> Kegiatan</span>
            <?php if ((int)$currentUser['role_id'] === 1): ?>
                <button type="button" onclick="toggleModal('modalSubmitReport')" class="btn btn-primary btn-sm" style="height: 38px;">
                    <i class="fa-solid fa-plus"></i> Input Laporan Baru
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($_GET['q']) || !empty($_GET['status_act'])): ?>
        <div style="padding: 10px 16px; background-color: #f8fafc; border-bottom: 1px solid var(--border-color); font-size: 0.85rem; color: #475569; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
            <span>
                Filter aktif kegiatan: 
                <?php if (!empty($_GET['q'])): ?><strong>"<?= htmlspecialchars($_GET['q']) ?>"</strong> <?php endif; ?>
                <?php if (!empty($_GET['status_act'])): ?><span class="badge badge-info" style="margin-left: 4px;"><?= htmlspecialchars($_GET['status_act']) ?></span><?php endif; ?>
                (<?= count($activities) ?> kegiatan ditemukan)
            </span>
            <a href="<?= BASE_URL ?>/projects/detail?id=<?= (int)$project['project_id'] ?>" style="color: #274312; font-weight: 600; text-decoration: underline;">Reset filter kegiatan</a>
        </div>
    <?php endif; ?>

    <?php if (empty($activities)): ?>
        <p style="text-align: center; color: var(--text-muted); padding: 35px 20px;">
            <i class="fa-solid fa-circle-info" style="font-size: 1.8rem; color: #cbd5e1; margin-bottom: 8px; display: block;"></i>
            <?php if (!empty($_GET['q']) || !empty($_GET['status_act'])): ?>
                Tidak ada kegiatan yang sesuai dengan kriteria pencarian Anda pada proyek ini.
                <div style="margin-top: 8px;">
                    <a href="<?= BASE_URL ?>/projects/detail?id=<?= (int)$project['project_id'] ?>" class="btn btn-secondary btn-sm">Reset Filter</a>
                </div>
            <?php else: ?>
                Belum ada kegiatan yang didaftarkan pada proyek ini.
            <?php endif; ?>
        </p>
    <?php else: ?>
        <?php foreach ($activities as $act): ?>
            <div id="act-<?= $act['activity_id'] ?>" style="border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 20px; margin-bottom: 20px; background: #ffffff;">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <h3 style="font-size: 1.1rem; font-weight: 700; color: #1e293b; margin: 0;"><?= htmlspecialchars($act['activity_name']) ?></h3>
                            <span class="badge badge-success"><?= htmlspecialchars($act['status']) ?></span>
                            <?php $currentType = $act['activity_type'] ?? 'Kuantitatif'; ?>
                            <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
                                <button type="button" class="btn btn-secondary btn-sm" style="padding: 2px 8px; font-size: 0.75rem; border-color: #cbd5e1;" title="Edit Rincian Kegiatan" onclick='openEditActivityModal(<?= json_encode($act, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="fa-solid fa-pen-to-square" style="color: #0284c7;"></i> Edit Kegiatan
                                </button>
                            <?php endif; ?>
                        </div>
                        <div style="font-size: 0.85rem; color: #64748b; margin-top: 6px;">
                            <i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($act['location'] ?: 'Lokasi belum diset') ?> | 
                            <i class="fa-regular fa-calendar"></i> Jadwal: <?= $act['start_date'] ? date('d M Y', strtotime($act['start_date'])) : '-' ?> s/d <?= $act['end_date'] ? date('d M Y', strtotime($act['end_date'])) : '-' ?>
                            <?php if (!empty($act['start_date'])): 
                                $r10 = date('d M Y', strtotime($act['start_date'] . ' -10 days'));
                                $r3 = date('d M Y', strtotime($act['start_date'] . ' -3 days'));
                            ?>
                                | <span style="color: #b45309;" title="Pengingat otomatis sistem dikirim 10 hari dan 3 hari sebelum kegiatan dimulai">
                                    <i class="fa-solid fa-bell"></i> Reminder: H-10 (<?= $r10 ?>) &amp; H-3 (<?= $r3 ?>)
                                </span>
                            <?php endif; ?>
                        </div>
                        <p style="font-size: 0.88rem; color: #334155; margin-top: 8px;"><?= nl2br(htmlspecialchars($act['description'] ?? '')) ?></p>
                    </div>

                    <div style="display: flex; gap: 8px; align-items: center;">
                        <a href="<?= BASE_URL ?>/field-updates?activity_id=<?= (int)$act['activity_id'] ?>" class="btn btn-secondary btn-sm" title="Lihat Riwayat Laporan Terkait Kegiatan Ini">
                            <i class="fa-solid fa-file-lines"></i> Riwayat Laporan
                        </a>
                        <?php if ((int)$currentUser['role_id'] === 1): // Khusus Staf Lapangan ?>
                            <button type="button" class="btn btn-primary btn-sm" onclick='openSubmitReportModalForActivity(<?= json_encode([
                                "activity_id" => (int)$act["activity_id"],
                                "activity_name" => $act["activity_name"],
                                "project_name" => $project["project_name"],
                                "project_code" => $project["project_code"],
                                "total_target" => (float)($act["total_target"] ?? 0),
                                "unit" => $act["unit"] ?? "Satuan"
                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' title="Input Laporan Baru untuk Kegiatan Ini">
                                <i class="fa-solid fa-plus"></i> Input Laporan
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Indicators for this activity -->
                <div style="margin-top: 16px; background: #f8fafc; border-radius: var(--radius-sm); padding: 14px; border: 1px solid #e2e8f0;">
                    <div style="font-weight: 700; font-size: 0.85rem; color: #334155; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <span><i class="fa-solid fa-bullseye"></i> Indikator Capaian Kinerja (KPI)</span>
                    </div>

                    <?php
                    $indicators = $indModel->getByActivityId($act['activity_id']);
                    if (empty($indicators)):
                    ?>
                        <div style="font-size: 0.8rem; color: var(--text-muted); font-style: italic;">Belum ada target indikator.</div>
                    <?php else: ?>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px;">
                            <?php foreach ($indicators as $ind):
                                $indType = $ind['activity_type'] ?? $currentType;
                            ?>
                                <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: 6px; padding: 12px 14px; position: relative;">
                                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                        <div style="flex: 1;">
                                            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                                <div style="font-size: 0.88rem; font-weight: 700; color: #1e293b;"><?= htmlspecialchars($ind['indicator_name']) ?></div>
                                                <span id="ind-badge-<?= (int)$ind['indicator_id'] ?>" class="ind-type-badge-act-<?= (int)$act['activity_id'] ?> badge" style="<?= ($indType === 'Kualitatif') ? 'background: #fffbeb; color: #b45309; border: 1px solid #fcd34d;' : 'background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd;' ?> font-size: 0.68rem; padding: 1px 7px;">
                                                    <?= ($indType === 'Kualitatif') ? '<i class="fa-solid fa-file-lines"></i> Kualitatif' : '<i class="fa-solid fa-chart-bar"></i> Kuantitatif' ?>
                                                </span>
                                            </div>
                                        </div>
                                        <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
                                            <div style="display: flex; gap: 4px; align-items: center;">
                                                <button type="button" class="btn btn-secondary btn-sm" style="padding: 2px 6px; font-size: 0.72rem; border-color: #cbd5e1;" title="Edit Indikator KPI" onclick='openEditIndicatorModal(<?= json_encode($ind, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= (int)$act['activity_id'] ?>)'>
                                                    <i class="fa-solid fa-pen-to-square" style="color: #0284c7;"></i>
                                                </button>
                                                <form action="<?= BASE_URL ?>/projects/delete-indicator" method="POST" style="display: inline; margin: 0;" onsubmit="return confirm('Hapus indikator <?= htmlspecialchars(addslashes($ind['indicator_name'])) ?>?');">
                                                    <input type="hidden" name="project_id" value="<?= (int)$project['project_id'] ?>">
                                                    <input type="hidden" name="activity_id" value="<?= (int)$act['activity_id'] ?>">
                                                    <input type="hidden" name="indicator_id" value="<?= (int)$ind['indicator_id'] ?>">
                                                    <button type="submit" class="btn btn-secondary btn-sm" style="padding: 2px 6px; font-size: 0.72rem; border-color: #fecaca; background: #fef2f2;" title="Hapus Indikator KPI">
                                                        <i class="fa-solid fa-trash" style="color: #dc2626;"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Tampilan Target Kualitatif -->
                                    <div id="ind-kual-view-<?= (int)$ind['indicator_id'] ?>" class="ind-kual-box-act-<?= (int)$act['activity_id'] ?>" style="display: <?= ($indType === 'Kualitatif') ? 'block' : 'none' ?>; margin-top: 8px; padding: 8px 10px; background: #fffdf5; border-left: 3px solid #f59e0b; border-radius: 4px;">
                                        <div style="font-size: 0.74rem; color: #78350f; font-weight: 700;">Target Capaian Kualitatif:</div>
                                        <div style="font-size: 0.83rem; color: #334155; margin-top: 3px; line-height: 1.4;">
                                            <?= nl2br(htmlspecialchars($ind['target_description'] ?: ($ind['description'] ?: 'Belum ada deskripsi target kualitatif'))) ?>
                                        </div>
                                    </div>

                                    <!-- Tampilan Target Kuantitatif -->
                                    <div id="ind-kuan-view-<?= (int)$ind['indicator_id'] ?>" class="ind-kuan-box-act-<?= (int)$act['activity_id'] ?>" style="display: <?= ($indType === 'Kuantitatif') ? 'flex' : 'none' ?>; justify-content: space-between; align-items: baseline; margin-top: 6px;">
                                        <div style="font-size: 0.78rem; color: var(--text-muted);">Target Angka:</div>
                                        <div style="font-size: 1rem; font-weight: 800; color: #2e4a16;">
                                            <?= number_format($ind['target_value'] ?? 0, 0, ',', '.') ?> <?= htmlspecialchars($ind['unit'] ?? '') ?>
                                        </div>
                                    </div>

                                    <?php if (!empty($ind['description'])): ?>
                                        <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 6px;">
                                            <i class="fa-solid fa-circle-info" style="font-size: 0.7rem;"></i> <?= htmlspecialchars($ind['description']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (in_array((int)$currentUser['role_id'], [2, 3, 5])): ?>
                    <!-- Form Tambah Indikator Capaian Kinerja (KPI) (Tanpa dropdown duplikat) -->
                    <div style="margin-top: 14px; background: #ffffff; border: 1px dashed #cbd5e1; border-radius: var(--radius-sm); padding: 12px 14px;">
                        <div style="font-size: 0.8rem; font-weight: 700; color: #334155; margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                            <span style="display: flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-circle-plus" style="color: #274312;"></i> Tambah Indikator Capaian Kinerja (KPI)
                            </span>
                            <div style="display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; padding: 2px 8px; border-radius: 20px; border: 1px solid #e2e8f0;">
                                <span style="font-size: 0.72rem; color: #64748b; font-weight: 600;">Jenis:</span>
                                <select
                                    onchange="document.getElementById('add-ind-type-hidden-<?= (int)$act['activity_id'] ?>').value = this.value; toggleAddKpiType(<?= (int)$act['activity_id'] ?>, this.value); this.style.background = this.value === 'Kuantitatif' ? '#eff6ff' : '#fffbeb'; this.style.color = this.value === 'Kuantitatif' ? '#1d4ed8' : '#b45309'; this.style.borderColor = this.value === 'Kuantitatif' ? '#93c5fd' : '#fcd34d';"
                                    style="font-size: 0.75rem; font-weight: 700; padding: 2px 8px; border-radius: 14px; cursor: pointer; outline: none; border: 1px solid <?= $currentType === 'Kuantitatif' ? '#93c5fd' : '#fcd34d' ?>; background: <?= $currentType === 'Kuantitatif' ? '#eff6ff' : '#fffbeb' ?>; color: <?= $currentType === 'Kuantitatif' ? '#1d4ed8' : '#b45309' ?>;">
                                    <option value="Kuantitatif" <?= $currentType === 'Kuantitatif' ? 'selected' : '' ?>>📊 Kuantitatif</option>
                                    <option value="Kualitatif" <?= $currentType === 'Kualitatif' ? 'selected' : '' ?>>📄 Kualitatif</option>
                                </select>
                            </div>
                        </div>
                        <form action="<?= BASE_URL ?>/projects/add-indicator" method="POST" id="form-add-ind-<?= (int)$act['activity_id'] ?>">
                            <input type="hidden" name="project_id" value="<?= (int)$project['project_id'] ?>">
                            <input type="hidden" name="activity_id" value="<?= (int)$act['activity_id'] ?>">
                            <!-- Jenis Kegiatan otomatis mengikuti jenis kegiatan utama di atas -->
                            <input type="hidden" name="activity_type" id="add-ind-type-hidden-<?= (int)$act['activity_id'] ?>" value="<?= htmlspecialchars($currentType) ?>">

                            <div style="margin-bottom: 8px;">
                                <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">Nama Indikator *</label>
                                <input type="text" name="indicator_name" class="form-control form-control-sm" style="padding: 6px 10px; font-size: 0.82rem; height: auto;" placeholder="Nama indikator capaian kinerja" required>
                            </div>

                            <!-- Bidang Pengukuran Numerik (Kuantitatif) -->
                            <div id="add-ind-kuantitatif-<?= (int)$act['activity_id'] ?>" style="display: <?= ($currentType === 'Kualitatif') ? 'none' : 'block' ?>; margin-bottom: 8px;">
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                                    <div>
                                        <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">Target Angka *</label>
                                        <input type="number" step="any" name="target_value" id="add-ind-target-<?= (int)$act['activity_id'] ?>" class="form-control" style="padding: 6px 10px; font-size: 0.82rem; height: auto;" placeholder="Target angka" <?= ($currentType === 'Kualitatif') ? '' : 'required' ?>>
                                    </div>
                                    <div>
                                        <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">Satuan Target *</label>
                                        <input type="text" name="unit" id="add-ind-unit-<?= (int)$act['activity_id'] ?>" class="form-control" style="padding: 6px 10px; font-size: 0.82rem; height: auto;" placeholder="Satuan target" <?= ($currentType === 'Kualitatif') ? '' : 'required' ?>>
                                    </div>
                                </div>
                            </div>

                            <!-- Bidang Deskripsi Capaian (Kualitatif) -->
                            <div id="add-ind-kualitatif-<?= (int)$act['activity_id'] ?>" style="display: <?= ($currentType === 'Kualitatif') ? 'block' : 'none' ?>; margin-bottom: 8px;">
                                <div>
                                    <label style="font-size: 0.74rem; font-weight: 600; color: #475569; display: block; margin-bottom: 3px;">Target Capaian Kualitatif *</label>
                                    <textarea name="target_description" id="add-ind-target-desc-<?= (int)$act['activity_id'] ?>" class="form-control" rows="2" style="font-size: 0.82rem;" placeholder="Deskripsikan kondisi, standar kualitas, atau hasil deskriptif yang diharapkan..." <?= ($currentType === 'Kualitatif') ? 'required' : '' ?>></textarea>
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px;">
                                <div style="font-size: 0.72rem; color: var(--text-muted);">
                                    <span id="add-ind-hint-<?= (int)$act['activity_id'] ?>">
                                        <?= ($currentType === 'Kualitatif') ? 'Pengukuran kualitatif dinilai dari mutu deskripsi capaian' : 'Pengukuran kuantitatif dihitung berdasarkan perbandingan target dan realisasi angka' ?>
                                    </span>
                                </div>
                                <button type="submit" class="btn btn-secondary btn-sm" style="white-space: nowrap;">
                                    <i class="fa-solid fa-plus"></i> Simpan Indikator
                                </button>
                            </div>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal Edit Kegiatan -->
<div id="modalEditActivity" class="modal" style="display: none;">
    <div class="modal-content" style="max-width: 600px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.15rem; font-weight: 700;"><i class="fa-solid fa-pen-to-square" style="color: var(--primary-dark);"></i> Edit Rincian Kegiatan</h3>
            <button type="button" onclick="toggleModal('modalEditActivity')" style="background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/projects/edit-activity" method="POST">
            <input type="hidden" name="project_id" value="<?= (int)$project['project_id'] ?>">
            <input type="hidden" name="activity_id" id="edit_act_id">

            <div class="form-group">
                <label class="form-label">Nama Kegiatan *</label>
                <input type="text" name="activity_name" id="edit_act_name" class="form-control" required>
            </div>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Lokasi Pelaksanaan</label>
                    <input type="text" name="location" id="edit_act_location" class="form-control" placeholder="Lokasi lapangan">
                </div>
                <div class="form-group">
                    <label class="form-label">Status Kegiatan</label>
                    <select name="status" id="edit_act_status" class="form-control">
                        <option value="Perencanaan">Perencanaan</option>
                        <option value="Berjalan">Berjalan</option>
                        <option value="Selesai">Selesai</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Jenis Kegiatan *</label>
                <select name="activity_type" id="edit_act_type" class="form-control" required>
                    <option value="Kuantitatif">Kuantitatif (Terukur Angka)</option>
                    <option value="Kualitatif">Kualitatif (Deskriptif/Narasi)</option>
                </select>
                <small style="color: var(--text-muted); font-size: 0.75rem; display: block; margin-top: 4px;">
                    <i class="fa-solid fa-circle-info"></i> <strong>Kuantitatif</strong>: hasil diukur dengan angka. <strong>Kualitatif</strong>: hasil diukur secara deskriptif.
                </small>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                <div class="form-group">
                    <label class="form-label">Mulai *</label>
                    <input type="date" name="start_date" id="edit_act_start_date" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Selesai *</label>
                    <input type="date" name="end_date" id="edit_act_end_date" class="form-control" required>
                </div>
            </div>
            <div style="margin-top: -6px; margin-bottom: 14px;">
                <small style="font-size: 0.78rem; color: #4b7a1e; display: flex; align-items: center; gap: 6px; font-weight: 500;">
                    <i class="fa-solid fa-bell"></i> Pengingat otomatis diatur sistem: 10 hari &amp; 3 hari sebelum kegiatan dimulai.
                </small>
            </div>

            <div class="form-group">
                <label class="form-label">Deskripsi / Ruang Lingkup</label>
                <textarea name="description" id="edit_act_description" class="form-control" rows="3" placeholder="Tujuan dan ruang lingkup kegiatan"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
                <button type="button" onclick="toggleModal('modalEditActivity')" class="btn btn-secondary">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Indikator KPI -->
<div id="modalEditIndicator" class="modal" style="display: none;">
    <div class="modal-content" style="max-width: 560px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h3 style="font-size: 1.15rem; font-weight: 700;"><i class="fa-solid fa-pen-to-square" style="color: var(--primary-dark);"></i> Edit Indikator Kinerja (KPI)</h3>
            <button type="button" onclick="toggleModal('modalEditIndicator')" style="background: none; border: none; font-size: 1.2rem; cursor: pointer;">&times;</button>
        </div>

        <form action="<?= BASE_URL ?>/projects/edit-indicator" method="POST">
            <input type="hidden" name="project_id" value="<?= (int)$project['project_id'] ?>">
            <input type="hidden" name="activity_id" id="edit_ind_activity_id">
            <input type="hidden" name="indicator_id" id="edit_ind_id">

            <div class="form-group">
                <label class="form-label">Jenis Indikator *</label>
                <select name="activity_type" id="edit_ind_type" class="form-control" onchange="toggleKpiEditType(this.value)" required>
                    <option value="Kuantitatif">Kuantitatif (Terukur Angka)</option>
                    <option value="Kualitatif">Kualitatif (Deskriptif/Narasi)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Nama Indikator *</label>
                <input type="text" name="indicator_name" id="edit_ind_name" class="form-control" placeholder="Nama indikator capaian kinerja" required>
            </div>

            <!-- Bagian Pengukuran Numerik (Kuantitatif) -->
            <div id="edit_ind_kuantitatif_fields">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-group">
                        <label class="form-label">Target Nilai *</label>
                        <input type="number" step="any" name="target_value" id="edit_ind_target" class="form-control" placeholder="Target angka">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Satuan Target *</label>
                        <input type="text" name="unit" id="edit_ind_unit" class="form-control" placeholder="Satuan target">
                    </div>
                </div>
            </div>

            <!-- Bagian Deskripsi Capaian (Kualitatif) -->
            <div id="edit_ind_kualitatif_fields" style="display: none;">
                <div class="form-group">
                    <label class="form-label">Target Capaian Kualitatif *</label>
                    <textarea name="target_description" id="edit_ind_target_desc" class="form-control" rows="3" placeholder="Deskripsikan kondisi, standar kualitas, atau mutu hasil yang diharapkan..."></textarea>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Catatan Tambahan (Opsional)</label>
                <textarea name="description" id="edit_ind_description" class="form-control" rows="2" placeholder="Keterangan tambahan parameter"></textarea>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
                <button type="button" onclick="toggleModal('modalEditIndicator')" class="btn btn-secondary">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Indikator</button>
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

function openEditActivityModal(data) {
    document.getElementById('edit_act_id').value = data.activity_id || '';
    document.getElementById('edit_act_name').value = data.activity_name || '';
    document.getElementById('edit_act_location').value = data.location || '';
    document.getElementById('edit_act_status').value = data.status || 'Perencanaan';
    // Sinkronkan jenis kegiatan dengan nilai terbaru dari select langsung jika sudah diubah
    const directSelect = document.getElementById('act-type-select-' + data.activity_id);
    document.getElementById('edit_act_type').value = directSelect ? directSelect.value : (data.activity_type || 'Kuantitatif');
    document.getElementById('edit_act_start_date').value = data.start_date || '';
    document.getElementById('edit_act_end_date').value = data.end_date || '';
    document.getElementById('edit_act_description').value = data.description || '';
    toggleModal('modalEditActivity');
}

function quickChangeActivityType(selectEl, activityId, projectId) {
    const newType = selectEl.value;
    const prevType = selectEl.getAttribute('data-prev') || 'Kuantitatif';

    // Perubahan style visual seketika (optimistic UI)
    if (newType === 'Kuantitatif') {
        selectEl.style.background = '#eff6ff';
        selectEl.style.color = '#1d4ed8';
        selectEl.style.borderColor = '#93c5fd';
    } else {
        selectEl.style.background = '#fffbeb';
        selectEl.style.color = '#b45309';
        selectEl.style.borderColor = '#fcd34d';
    }

    const feedback = document.getElementById('type-feedback-' + activityId);
    if (feedback) {
        feedback.innerHTML = '<i class="fa-solid fa-spinner fa-spin" style="color: #64748b;"></i>';
        feedback.style.display = 'inline';
    }

    const formData = new FormData();
    formData.append('activity_id', activityId);
    formData.append('project_id', projectId);
    formData.append('activity_type', newType);

    fetch('<?= BASE_URL ?>/projects/update-activity-type', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        },
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error('HTTP ' + response.status);
        }
        return response.json();
    })
    .then(data => {
        if (data && data.success) {
            selectEl.setAttribute('data-prev', newType);
            if (feedback) {
                feedback.innerHTML = '<span style="color: #16a34a; font-weight: 600;"><i class="fa-solid fa-check"></i> Tersimpan</span>';
                setTimeout(() => {
                    feedback.style.display = 'none';
                }, 2000);
            }
            const kpiBadge = document.getElementById('kpi-type-badge-' + activityId);
            if (kpiBadge) {
                kpiBadge.textContent = newType;
                kpiBadge.style.color = (newType === 'Kuantitatif') ? '#1d4ed8' : '#b45309';
            }

            // Sinkronkan form tambah indikator untuk kegiatan ini (indikator yang sudah ada tetap sesuai jenisnya masing-masing)
            const addHiddenType = document.getElementById('add-ind-type-hidden-' + activityId);
            if (addHiddenType) {
                addHiddenType.value = newType;
            }
            const addTypeLabel = document.getElementById('add-ind-current-type-label-' + activityId);
            if (addTypeLabel) {
                addTypeLabel.textContent = newType;
                addTypeLabel.style.color = (newType === 'Kuantitatif') ? '#1d4ed8' : '#b45309';
            }
            toggleAddKpiType(activityId, newType);
        } else {
            throw new Error((data && data.message) ? data.message : 'Gagal menyimpan perubahan.');
        }
    })
    .catch(err => {
        console.error('Error updating activity type:', err);
        // Rollback pilihan
        selectEl.value = prevType;
        if (prevType === 'Kuantitatif') {
            selectEl.style.background = '#eff6ff';
            selectEl.style.color = '#1d4ed8';
            selectEl.style.borderColor = '#93c5fd';
        } else {
            selectEl.style.background = '#fffbeb';
            selectEl.style.color = '#b45309';
            selectEl.style.borderColor = '#fcd34d';
        }
        if (feedback) {
            feedback.innerHTML = '<span style="color: #dc2626; font-weight: 600;"><i class="fa-solid fa-circle-exclamation"></i> Gagal</span>';
            setTimeout(() => {
                feedback.style.display = 'none';
            }, 3000);
        }
        alert('Gagal memperbarui jenis kegiatan: ' + err.message);
    });
}

function toggleAddKpiType(activityId, type) {
    const kuanBox = document.getElementById('add-ind-kuantitatif-' + activityId);
    const kualBox = document.getElementById('add-ind-kualitatif-' + activityId);
    const targetInput = document.getElementById('add-ind-target-' + activityId);
    const unitInput = document.getElementById('add-ind-unit-' + activityId);
    const targetDescInput = document.getElementById('add-ind-target-desc-' + activityId);
    const hint = document.getElementById('add-ind-hint-' + activityId);

    if (type === 'Kualitatif') {
        if (kuanBox) kuanBox.style.display = 'none';
        if (kualBox) kualBox.style.display = 'block';
        if (targetInput) targetInput.required = false;
        if (unitInput) unitInput.required = false;
        if (targetDescInput) targetDescInput.required = true;
        if (hint) hint.textContent = 'Pengukuran kualitatif dinilai dari mutu deskripsi capaian';
    } else {
        if (kuanBox) kuanBox.style.display = 'block';
        if (kualBox) kualBox.style.display = 'none';
        if (targetInput) targetInput.required = true;
        if (unitInput) unitInput.required = true;
        if (targetDescInput) targetDescInput.required = false;
        if (hint) hint.textContent = 'Pengukuran kuantitatif dihitung berdasarkan perbandingan target dan realisasi angka';
    }
}

function toggleKpiEditType(type) {
    const kuanBox = document.getElementById('edit_ind_kuantitatif_fields');
    const kualBox = document.getElementById('edit_ind_kualitatif_fields');
    const targetInput = document.getElementById('edit_ind_target');
    const unitInput = document.getElementById('edit_ind_unit');
    const targetDescInput = document.getElementById('edit_ind_target_desc');

    if (type === 'Kualitatif') {
        if (kuanBox) kuanBox.style.display = 'none';
        if (kualBox) kualBox.style.display = 'block';
        if (targetInput) targetInput.required = false;
        if (unitInput) unitInput.required = false;
        if (targetDescInput) targetDescInput.required = true;
    } else {
        if (kuanBox) kuanBox.style.display = 'block';
        if (kualBox) kualBox.style.display = 'none';
        if (targetInput) targetInput.required = true;
        if (unitInput) unitInput.required = true;
        if (targetDescInput) targetDescInput.required = false;
    }
}

function openEditIndicatorModal(ind, activityId) {
    document.getElementById('edit_ind_id').value = ind.indicator_id || '';
    document.getElementById('edit_ind_activity_id').value = activityId || '';
    document.getElementById('edit_ind_name').value = ind.indicator_name || '';

    const indType = ind.activity_type || 'Kuantitatif';
    const typeSelect = document.getElementById('edit_ind_type');
    if (typeSelect) {
        typeSelect.value = indType;
    }

    toggleKpiEditType(indType);

    document.getElementById('edit_ind_target').value = (ind.target_value !== null && ind.target_value !== undefined) ? ind.target_value : '';
    document.getElementById('edit_ind_unit').value = ind.unit || '';
    document.getElementById('edit_ind_target_desc').value = ind.target_description || '';
    document.getElementById('edit_ind_description').value = ind.description || '';
    toggleModal('modalEditIndicator');
}
</script>

<?php if ((int)$currentUser['role_id'] === 1): ?>
    <?php
    $modalActivities = array_map(function($a) use ($project) {
        $a['project_name'] = $project['project_name'];
        $a['project_code'] = $project['project_code'];
        return $a;
    }, $activities);
    $activities = $modalActivities;
    include __DIR__ . '/../field_updates/_modal_submit.php';
    ?>
<?php endif; ?>

<?php
require_once __DIR__ . '/../layouts/footer.php';
?>
