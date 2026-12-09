<?php
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/../models/MELResult.php';
require_once __DIR__ . '/../models/Approval.php';
require_once __DIR__ . '/../models/Evaluation.php';
require_once __DIR__ . '/../models/Activity.php';
require_once __DIR__ . '/../models/Notification.php';
require_once __DIR__ . '/../models/Project.php';

class MELResultController {
    public function index(): void {
        AuthHelper::requireLogin();
        $user       = AuthHelper::getUser();
        $isDirector = ((int)$user['role_id'] === 4);
        $isPL       = ((int)$user['role_id'] === 3);
        $melModel   = new MELResult();

        $search    = trim($_GET['search']     ?? '');
        $status    = trim($_GET['status']     ?? '');
        $projectId = (int)($_GET['project_id'] ?? 0);
        $periode   = trim($_GET['periode']    ?? '');

        $results = $melModel->getAll(
            $search    !== '' ? $search    : null,
            $status    !== '' ? $status    : null,
            $projectId > 0    ? $projectId : null,
            $periode   !== '' ? $periode   : null,
            $isPL || $isDirector,
            $isPL ? (int)$user['user_id'] : null,
            $isDirector
        );

        $pendingList  = [];
        $revisionList = [];
        $approvedList = [];
        if ($isDirector) {
            foreach ($results as $r) {
                if ($r['status'] === 'Disetujui') {
                    $approvedList[] = $r;
                } else {
                    $pendingList[] = $r;
                }
            }
        } elseif ($isPL) {
            foreach ($results as $r) {
                if ($r['status'] === 'Menunggu PL') {
                    $pendingList[] = $r;
                } elseif (in_array($r['status'], ['Direvisi', 'Ditolak'], true)) {
                    $revisionList[] = $r;
                } else {
                    $approvedList[] = $r;
                }
            }
        }

        $projectModel     = new Project();
        $projects         = $projectModel->getAll();
        $eligibleProjects = $isDirector ? [] : $melModel->getEligibleProjectsForRecap();

        $pageTitle  = 'Rekap MEL';
        $activeMenu = 'mel-results';
        require_once __DIR__ . '/../views/mel_results/index.php';
    }

    public function detail(): void {
        AuthHelper::requireLogin();
        $user     = AuthHelper::getUser();
        $id       = (int)($_GET['id'] ?? 0);
        $melModel = new MELResult();
        $result   = $melModel->findById($id);

        if (!$result) {
            AuthHelper::setFlash('error', 'Data rekap MEL tidak ditemukan.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        if ((int)$user['role_id'] === 4 && !in_array($result['status'], ['Diajukan', 'Disetujui'], true)) {
            AuthHelper::setFlash('error', 'Rekap belum disetujui Project Leader untuk diperiksa Direktur.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }
        if ((int)$user['role_id'] === 3 && $result['status'] === 'Draf') {
            AuthHelper::setFlash('error', 'Rekap masih berstatus Draf dan belum dikirim oleh Staf MEL.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        $projectId       = (int)$result['project_id'];
        $periode         = $result['periode_rekap'] ?? null;
        $activities      = $melModel->getProjectActivities($projectId);
        $indicators      = $melModel->getProjectIndicatorSummary($projectId, $periode);
        $members         = $melModel->getProjectMembers($projectId);
        $evaluations     = $melModel->getProjectEvaluations($projectId, $periode);
        $avgProgress     = $melModel->calculateProjectAvgProgress($projectId, $periode);
        $approvalHistory = (new Approval())->getHistoryByMelResultId($id);

        $pageTitle  = 'Detail Rekap MEL';
        $activeMenu = 'mel-results';
        require_once __DIR__ . '/../views/mel_results/detail.php';
    }

    public function create(): void {
        AuthHelper::requireRole([2]); // Staf MEL
        $user = AuthHelper::getUser();

        $projectId = (int)($_POST['project_id'] ?? 0);
        $useCustom = !empty($_POST['custom_periode']);
        $periode   = $useCustom ? trim($_POST['periode'] ?? '') : date('Y-m');
        if ($periode === '') {
            $periode = date('Y-m');
        }

        if ($projectId <= 0 || !preg_match('/^\d{4}-\d{2}$/', $periode)) {
            AuthHelper::setFlash('error', 'Pilih proyek dan periode rekap yang valid.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        $melModel = new MELResult();
        if (!$melModel->isProjectEligibleForRecap($projectId)) {
            AuthHelper::setFlash('error', 'Proyek belum layak direkap. Pastikan seluruh kegiatan berstatus Selesai, sudah dievaluasi Project Leader, dan belum memiliki Rekap MEL.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }
        $evalRef  = $melModel->findLatestEvaluationForProject($projectId);
        if (!$evalRef) {
            AuthHelper::setFlash('error', 'Proyek ini belum memiliki data evaluasi laporan lapangan dari Project Leader untuk dirangkum.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        $submissionDate = ($periode === date('Y-m')) ? date('Y-m-d') : ($periode . '-01');
        $newId = $melModel->createMELResult(
            (int)$evalRef['activity_id'],
            (int)$evalRef['evaluation_id'],
            (int)$user['user_id'],
            $submissionDate,
            '',
            'Draf'
        );

        AuthHelper::setFlash('success', 'Rancangan Rekap MEL berhasil disusun otomatis dari data aktual. Silakan periksa sebelum mengirim ke Direktur.');
        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $newId);
        exit;
    }

    public function resubmit(): void {
        AuthHelper::requireRole([2]); // Staf MEL

        $melResultId    = (int)($_POST['mel_result_id'] ?? 0);
        $actionType     = $_POST['action_type'] ?? 'send_to_director';
        $summaryCapaian = trim($_POST['summary_capaian'] ?? '');
        $summaryKendala = trim($_POST['summary_kendala'] ?? '');

        $summary = ($summaryCapaian === '' && $summaryKendala === '')
            ? ''
            : "Capaian:\n{$summaryCapaian}\n\nKendala:\n{$summaryKendala}";

        $melModel = new MELResult();
        $existing = $melModel->findById($melResultId);

        if (!$existing) {
            AuthHelper::setFlash('error', 'Data rekap MEL tidak ditemukan.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        if (!in_array($existing['status'], ['Draf', 'Direvisi', 'Ditolak'], true)) {
            AuthHelper::setFlash('error', 'Rekap yang sedang diperiksa atau sudah disetujui tidak dapat diubah.');
            header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
            exit;
        }

        if ($actionType === 'save_draft' && $existing['status'] === 'Draf') {
            $melModel->updateResultSummary($melResultId, $summary, 'Draf', false);
            AuthHelper::setFlash('success', 'Perubahan draf Rekap MEL berhasil disimpan.');
            header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
            exit;
        }

        // Kirim ke Project Leader (tahap 1)
        $wasRevision = in_array($existing['status'], ['Direvisi', 'Ditolak'], true);
        $melModel->updateResultSummary($melResultId, $summary, 'Menunggu PL', false);

        $userModel  = new User();
        $plUsers    = $userModel->getByRole(3);
        $notifModel = new Notification();
        $notifTitle = $wasRevision ? 'Rekap MEL Diajukan Ulang ke PL' : 'Rekap MEL Baru untuk Diperiksa PL';
        $notifMsg   = $wasRevision
            ? 'Rekap MEL proyek "' . $existing['project_name'] . '" telah diperbaiki dan dikirim ulang oleh Staf MEL.'
            : 'Rekap MEL proyek "' . $existing['project_name'] . '" dikirim oleh Staf MEL dan membutuhkan persetujuan Project Leader.';

        foreach ($plUsers as $pl) {
            $notifModel->sendNotification($pl['user_id'], $existing['activity_id'], $notifTitle, $notifMsg);
        }

        AuthHelper::setFlash('success', 'Rekap MEL berhasil dikirim ke Project Leader untuk diperiksa.');
        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
        exit;
    }

    public function approve(): void {
        AuthHelper::requireRole([3, 4]); // Project Leader (3) atau Direktur (4)
        $user        = AuthHelper::getUser();
        $roleId      = (int)$user['role_id'];
        $melResultId = (int)($_POST['mel_result_id'] ?? 0);
        $decision    = $_POST['decision'] ?? 'Disetujui';
        $notes       = trim($_POST['notes'] ?? '');
        $date        = date('Y-m-d');

        $melModel = new MELResult();
        $doc      = $melModel->findById($melResultId);

        if (!$doc || $doc['status'] === 'Draf') {
            AuthHelper::setFlash('error', 'Data rekap MEL tidak ditemukan atau belum dikirim.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        if ($decision !== 'Disetujui' && $notes === '') {
            AuthHelper::setFlash('error', 'Catatan perbaikan wajib diisi jika meminta revisi.');
            header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
            exit;
        }

        $approvalModel = new Approval();
        $notifModel    = new Notification();
        $userModel     = new User();

        if ($roleId === 3) {
            if ($doc['status'] !== 'Menunggu PL') {
                AuthHelper::setFlash('error', 'Rekap ini tidak sedang menunggu persetujuan Project Leader.');
                header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
                exit;
            }
            if ($decision === 'Disetujui') {
                $approvalModel->recordDecision($melResultId, (int)$user['user_id'], $date, 'Disetujui PL', 'Diajukan', $notes);
                foreach ($userModel->getByRole(4) as $dir) {
                    $notifModel->sendNotification($dir['user_id'], $doc['activity_id'], 'Rekap MEL Siap Disahkan', 'Rekap MEL proyek "' . $doc['project_name'] . '" telah disetujui Project Leader dan menunggu pengesahan Direktur.');
                }
                AuthHelper::setFlash('success', 'Rekap MEL disetujui dan otomatis diteruskan ke Direktur.');
            } else {
                $approvalModel->recordDecision($melResultId, (int)$user['user_id'], $date, 'Direvisi', 'Direvisi', $notes);
                $notifModel->sendNotification($doc['submitted_by'], $doc['activity_id'], 'Revisi Rekap MEL (PL)', 'Project Leader meminta revisi pada Rekap MEL proyek "' . $doc['project_name'] . '". Catatan: ' . $notes);
                AuthHelper::setFlash('warning', 'Permintaan revisi telah dikirim ke Staf MEL.');
            }
        } else {
            if ($doc['status'] !== 'Diajukan') {
                AuthHelper::setFlash('error', 'Rekap ini belum lolos tahap Project Leader atau sudah diproses.');
                header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
                exit;
            }
            if ($decision === 'Disetujui') {
                $approvalModel->recordDecision($melResultId, (int)$user['user_id'], $date, 'Disetujui', 'Disetujui', $notes);
                $notifModel->sendNotification($doc['submitted_by'], $doc['activity_id'], 'Keputusan Direktur', 'Direktur telah menyetujui dan mengesahkan Rekap MEL proyek: ' . $doc['project_name']);
                AuthHelper::setFlash('success', 'Rekap MEL telah disetujui dan disahkan.');
            } else {
                $approvalModel->recordDecision($melResultId, (int)$user['user_id'], $date, 'Direvisi', 'Direvisi', $notes);
                $notifModel->sendNotification($doc['submitted_by'], $doc['activity_id'], 'Keputusan Direktur', 'Direktur meminta revisi pada Rekap MEL proyek "' . $doc['project_name'] . '". Catatan: ' . $notes);
                foreach ($userModel->getByRole(3) as $pl) {
                    $notifModel->sendNotification($pl['user_id'], $doc['activity_id'], 'Tembusan Revisi Direktur', 'Direktur meminta revisi kepada Staf MEL pada Rekap MEL proyek "' . $doc['project_name'] . '". Catatan: ' . $notes);
                }
                AuthHelper::setFlash('warning', 'Permintaan revisi telah dikirim ke Staf MEL (tembusan ke PL).');
            }
        }

        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
        exit;
    }

    public function delete(): void {
        AuthHelper::requireRole([2]); // Hanya Staf MEL
        $melResultId = (int)($_POST['mel_result_id'] ?? 0);

        if ($melResultId <= 0) {
            AuthHelper::setFlash('error', 'Data rekap MEL tidak valid.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        $melModel = new MELResult();
        $existing = $melModel->findById($melResultId);

        if (!$existing || $existing['status'] !== 'Draf') {
            AuthHelper::setFlash('error', 'Hanya Rekap MEL berstatus Draf yang dapat dihapus.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        $melModel->deleteDraft($melResultId);
        AuthHelper::setFlash('success', 'Draf Rekap MEL berhasil dihapus.');
        header('Location: ' . BASE_URL . '/mel-results');
        exit;
    }

    /** Cetak / Unduh PDF langsung tanpa halaman perantara */
    public function exportPdf(): void {
        AuthHelper::requireRole([2, 3, 4]);
        $user       = AuthHelper::getUser();
        $isDirector = ((int)$user['role_id'] === 4);
        $melModel   = new MELResult();
        $id         = (int)($_GET['id'] ?? 0);

        if ($id > 0) {
            $result = $melModel->findById($id);
            if (!$result || ($isDirector && $result['status'] === 'Draf')) {
                AuthHelper::setFlash('error', 'Data rekap tidak ditemukan.');
                header('Location: ' . BASE_URL . '/mel-results');
                exit;
            }
            $projectId   = (int)$result['project_id'];
            $periode     = $result['periode_rekap'] ?? null;
            $activities  = $melModel->getProjectActivities($projectId);
            $indicators  = $melModel->getProjectIndicatorSummary($projectId, $periode);
            $members     = $melModel->getProjectMembers($projectId);
            $evaluations = $melModel->getProjectEvaluations($projectId, $periode);
            $avgProgress = $melModel->calculateProjectAvgProgress($projectId, $periode);
        } else {
            $rows = $melModel->getAll(
                trim($_GET['search']    ?? '') ?: null,
                trim($_GET['status']    ?? '') ?: null,
                (int)($_GET['project_id'] ?? 0) ?: null,
                trim($_GET['periode']   ?? '') ?: null,
                $isDirector
            );
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Laporan Rekapitulasi MEL - YNKI</title>';
        echo '<style>
            @page { size: A4; margin: 0; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; margin: 0; padding: 0; color: #1e293b; line-height: 1.45; }
            table.page-wrap { width: 100%; border-collapse: collapse; }
            table.page-wrap > thead { display: table-header-group; }
            table.page-wrap > tfoot { display: table-footer-group; }
            .page-spacer-top { height: 15mm; }
            .page-spacer-bottom { height: 15mm; }
            .page-body { padding: 0 14mm; }
            .letterhead { display: flex; align-items: center; gap: 14px; padding-bottom: 10px; border-bottom: 2px solid #1b4332; margin-bottom: 14px; }
            .letterhead img { width: 46px; height: 46px; object-fit: contain; }
            .letterhead-org { font-size: 11px; font-weight: 700; color: #1b4332; letter-spacing: 0.4px; text-transform: uppercase; }
            .letterhead-title { font-size: 17px; font-weight: 800; color: #0f172a; margin: 2px 0 0 0; }
            .meta-table { width: 100%; border-collapse: collapse; background: #f8fafc; margin: 0 0 14px 0; }
            .meta-table td { border: 1px solid #cbd5e1; padding: 6px 9px; font-size: 11px; }
            .meta-label { width: 145px; font-weight: 700; color: #334155; background: #f1f5f9; }
            h2 { font-size: 12.5px; color: #1b4332; margin: 14px 0 6px 0; border-left: 3px solid #1b4332; padding-left: 8px; }
            table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
            thead { display: table-header-group; }
            table.data-table th { background: #1b4332; color: #ffffff; font-weight: 700; padding: 7px 8px; border: 1px solid #1b4332; text-align: left; font-size: 10.5px; }
            table.data-table td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: top; font-size: 10.5px; }
            table.data-table tr:nth-child(even) td { background: #f8fafc; }
            tr, .section-box, .doc-footer { break-inside: avoid; page-break-inside: avoid; }
            .narrative-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px; padding: 8px 10px; white-space: pre-wrap; font-family: Arial, Helvetica, sans-serif; font-size: 11px; margin-bottom: 12px; }
            .doc-footer { margin-top: 18px; padding-top: 8px; border-top: 1px solid #cbd5e1; display: flex; justify-content: space-between; font-size: 9.5px; color: #64748b; }
        </style>';
        echo '</head><body onload="window.print()" onafterprint="window.close()">';
        echo '<table class="page-wrap"><thead><tr><td class="page-spacer-top"></td></tr></thead><tfoot><tr><td class="page-spacer-bottom"></td></tr></tfoot><tbody><tr><td class="page-body">';
        echo '<div class="letterhead">';
        echo '<img src="' . BASE_URL . '/gambar%20logo/ynki-icon.webp" alt="Logo YNKI">';
        echo '<div><div class="letterhead-org">Yayasan Natural Kapital Indonesia (YNKI)</div><div class="letterhead-title">LAPORAN REKAPITULASI MEL</div></div>';
        echo '</div>';

        if ($id > 0 && $result) {
            $projPeriod = (!empty($result['project_start_date']) || !empty($result['project_end_date']))
                ? (($result['project_start_date'] ? date('d M Y', strtotime($result['project_start_date'])) : '-') . ' s/d ' . ($result['project_end_date'] ? date('d M Y', strtotime($result['project_end_date'])) : '-'))
                : '-';
            $memberList = !empty($members)
                ? implode(', ', array_map(fn($m) => $m['name'] . (!empty($m['member_role']) ? ' (' . $m['member_role'] . ')' : ''), $members))
                : '-';
            $statusLabel = $result['status'] === 'Diajukan'
                ? 'Menunggu Direktur'
                : ($result['status'] === 'Menunggu PL'
                    ? 'Menunggu PL'
                    : ($result['status'] === 'Direvisi' ? 'Perlu Revisi' : $result['status']));

            echo '<table class="meta-table section-box">';
            echo '<tr><td class="meta-label">Nama Proyek</td><td>' . htmlspecialchars($result['project_name']) . '</td></tr>';
            echo '<tr><td class="meta-label">Kode Proyek</td><td>' . htmlspecialchars($result['project_code']) . '</td></tr>';
            echo '<tr><td class="meta-label">Periode Proyek</td><td>' . htmlspecialchars($projPeriod) . '</td></tr>';
            echo '<tr><td class="meta-label">Periode Rekap</td><td>' . htmlspecialchars($result['periode_rekap'] ?? '-') . ' (' . date('d M Y', strtotime($result['submission_date'])) . ')</td></tr>';
            echo '<tr><td class="meta-label">Penyusun</td><td>' . htmlspecialchars($result['submitter_name']) . '</td></tr>';
            echo '<tr><td class="meta-label">Anggota Terlibat</td><td>' . htmlspecialchars($memberList) . '</td></tr>';
            echo '<tr><td class="meta-label">Rata-rata Capaian Indikator</td><td><strong>' . ($avgProgress !== null ? $avgProgress . '%' : 'N/A') . '</strong></td></tr>';
            echo '</table>';

            echo '<h2>Rincian Kegiatan</h2>';
            echo '<table class="data-table"><thead><tr><th>Nama Kegiatan</th><th style="width:165px;">Periode Kegiatan</th><th style="width:80px;">Status</th></tr></thead><tbody>';
            foreach ($activities as $act) {
                $actPer = (!empty($act['start_date']) || !empty($act['end_date']))
                    ? (($act['start_date'] ? date('d M Y', strtotime($act['start_date'])) : '-') . ' s/d ' . ($act['end_date'] ? date('d M Y', strtotime($act['end_date'])) : '-'))
                    : '-';
                echo '<tr><td>' . htmlspecialchars($act['activity_name']) . '</td><td>' . htmlspecialchars($actPer) . '</td><td>' . htmlspecialchars($act['status'] ?? '-') . '</td></tr>';
            }
            echo '</tbody></table>';

            echo '<h2>Capaian Indikator Aktual</h2>';
            echo '<table class="data-table"><thead><tr><th>Kegiatan</th><th>Indikator</th><th style="width:70px;">Jenis</th><th style="width:95px;">Target</th><th style="width:95px;">Realisasi</th><th style="width:90px;">Capaian</th></tr></thead><tbody>';
            foreach ($indicators as $ind) {
                $isQual = ($ind['activity_type'] ?? 'Kuantitatif') === 'Kualitatif';
                $targetVal = (float)($ind['target_value'] ?? 0);
                $realVal   = (float)($ind['total_realization'] ?? 0);
                $pct       = MELResult::computePercentage($ind['activity_type'] ?? 'Kuantitatif', $targetVal, $realVal);
                $capaianText = $pct !== null
                    ? $pct . '%'
                    : ($ind['eval_result'] ?: ($ind['eval_notes'] ?: '-'));
                echo '<tr><td>' . htmlspecialchars($ind['activity_name']) . '</td>'
                    . '<td>' . htmlspecialchars($ind['indicator_name']) . '</td>'
                    . '<td>' . htmlspecialchars($ind['activity_type'] ?? 'Kuantitatif') . '</td>'
                    . '<td>' . ($isQual ? htmlspecialchars($ind['target_description'] ?: 'Kualitatif') : ($targetVal > 0 ? number_format($targetVal, 0, ',', '.') . ' ' . htmlspecialchars($ind['unit'] ?? '') : '-')) . '</td>'
                    . '<td>' . ($isQual ? '-' : number_format($realVal, 0, ',', '.') . ' ' . htmlspecialchars($ind['unit'] ?? '')) . '</td>'
                    . '<td><strong>' . htmlspecialchars($capaianText) . '</strong></td></tr>';
            }
            echo '</tbody></table>';

            if (!empty($evaluations)) {
                echo '<h2>Catatan Evaluasi Project Leader</h2>';
                echo '<table class="data-table"><thead><tr><th>Kegiatan</th><th>Indikator</th><th>Evaluator</th><th>Hasil</th><th>Catatan</th></tr></thead><tbody>';
                foreach ($evaluations as $ev) {
                    echo '<tr><td>' . htmlspecialchars($ev['activity_name']) . '</td><td>' . htmlspecialchars($ev['indicator_name']) . '</td><td>' . htmlspecialchars($ev['evaluator_name']) . '</td><td>' . htmlspecialchars($ev['result'] ?? '-') . '</td><td>' . nl2br(htmlspecialchars($ev['notes'] ?? '-')) . '</td></tr>';
                }
                echo '</tbody></table>';
            }

            $rawPdfSummary = trim($result['result_summary'] ?? '');
            echo '<div class="section-box"><h2>Ringkasan Capaian & Kendala</h2><div class="narrative-box">' . htmlspecialchars($rawPdfSummary !== '' ? $rawPdfSummary : '—') . '</div></div>';

            if (!empty($result['approval_decision'])) {
                echo '<div class="section-box"><h2>Pengesahan</h2><div class="narrative-box"><strong>Keputusan:</strong> ' . htmlspecialchars($result['approval_decision']) . ' oleh ' . htmlspecialchars($result['approver_name'] ?? '-') . ' (' . date('d M Y', strtotime($result['approval_date'])) . ")\n<strong>Catatan:</strong> " . htmlspecialchars($result['approval_notes'] ?: '-') . '</div></div>';
            }
        } else {
            echo '<table class="data-table"><thead><tr><th style="width:32px;">No</th><th>Proyek</th><th style="width:80px;">Periode</th><th>Indikator</th><th style="width:85px;">Capaian</th><th style="width:100px;">Penyusun</th><th style="width:105px;">Status</th></tr></thead><tbody>';
            $no = 1;
            foreach ($rows as $r) {
                $statusLabel = $r['status'] === 'Diajukan' ? 'Menunggu Direktur' : ($r['status'] === 'Menunggu PL' ? 'Menunggu PL' : ($r['status'] === 'Direvisi' ? 'Perlu Revisi' : $r['status']));
                echo '<tr><td>' . $no++ . '</td>'
                    . '<td>' . htmlspecialchars($r['project_name']) . '</td>'
                    . '<td>' . htmlspecialchars($r['periode_rekap'] ?? '-') . '</td>'
                    . '<td>' . htmlspecialchars($r['indicator_names'] ?: '-') . '</td>'
                    . '<td style="text-align:center;"><strong>' . ($r['avg_progress'] !== null ? $r['avg_progress'] . '%' : '-') . '</strong></td>'
                    . '<td>' . htmlspecialchars($r['submitter_name']) . '</td>'
                    . '<td>' . htmlspecialchars($statusLabel) . '</td></tr>';
            }
            echo '</table>';
        }
        echo '<div class="doc-footer"><span>Dokumen Sistem MEL — Yayasan Natural Kapital Indonesia (YNKI)</span><span>Dicetak: ' . date('d F Y, H:i') . '</span></div>';
        echo '</td></tr></tbody></table>';
        echo '</body></html>';
        exit;
    }

    /** Export Excel (CSV UTF-8 BOM) */
    public function exportExcel(): void {
        AuthHelper::requireRole([2, 3, 4]);
        $user       = AuthHelper::getUser();
        $isDirector = ((int)$user['role_id'] === 4);
        $melModel   = new MELResult();
        $id         = (int)($_GET['id'] ?? 0);

        if ($id > 0) {
            $result = $melModel->findById($id);
            if (!$result || ($isDirector && $result['status'] === 'Draf')) {
                AuthHelper::setFlash('error', 'Data rekap tidak ditemukan.');
                header('Location: ' . BASE_URL . '/mel-results');
                exit;
            }
            $projectId  = (int)$result['project_id'];
            $periode    = $result['periode_rekap'] ?? null;
            $indicators = $melModel->getProjectIndicatorSummary($projectId, $periode);
            $members    = $melModel->getProjectMembers($projectId);
        } else {
            $rows = $melModel->getAll(
                trim($_GET['search']    ?? '') ?: null,
                trim($_GET['status']    ?? '') ?: null,
                (int)($_GET['project_id'] ?? 0) ?: null,
                trim($_GET['periode']   ?? '') ?: null,
                $isDirector
            );
        }

        $filename = 'rekap_mel_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        if ($id > 0 && $result) {
            $memberList = !empty($members)
                ? implode(', ', array_map(fn($m) => $m['name'] . (!empty($m['member_role']) ? ' (' . $m['member_role'] . ')' : ''), $members))
                : '-';
            fputcsv($out, ['Rekap MEL — ' . $result['project_name'] . ' (' . $result['project_code'] . ')']);
            fputcsv($out, ['Periode Rekap', $result['periode_rekap'] ?? '-', 'Penyusun', $result['submitter_name'], 'Status', $result['status']]);
            fputcsv($out, ['Anggota Terlibat', $memberList]);
            fputcsv($out, []);
            fputcsv($out, ['Kegiatan', 'Indikator', 'Jenis', 'Target', 'Satuan', 'Realisasi', 'Capaian / Evaluasi']);
            foreach ($indicators as $ind) {
                $isQual = ($ind['activity_type'] ?? 'Kuantitatif') === 'Kualitatif';
                $targetVal = (float)($ind['target_value'] ?? 0);
                $realVal   = (float)($ind['total_realization'] ?? 0);
                $pct       = MELResult::computePercentage($ind['activity_type'] ?? 'Kuantitatif', $targetVal, $realVal);
                $capaian   = $pct !== null
                    ? $pct . '%'
                    : ($ind['eval_result'] ?: ($ind['eval_notes'] ?: '-'));
                fputcsv($out, [
                    $ind['activity_name'],
                    $ind['indicator_name'],
                    $ind['activity_type'] ?? 'Kuantitatif',
                    $isQual ? ($ind['target_description'] ?: 'Kualitatif') : ($targetVal > 0 ? $targetVal : '-'),
                    $ind['unit'] ?? '',
                    $isQual ? '-' : $realVal,
                    $capaian,
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Ringkasan Narasi']);
            fputcsv($out, [$result['result_summary'] ?? '']);
        } else {
            fputcsv($out, ['No', 'Kode Proyek', 'Nama Proyek', 'Periode Rekap', 'Indikator', 'Capaian Rata-rata (%)', 'Penyusun', 'Tanggal', 'Status', 'Keputusan Direktur']);
            $no = 1;
            foreach ($rows as $r) {
                fputcsv($out, [
                    $no++,
                    $r['project_code'],
                    $r['project_name'],
                    $r['periode_rekap'] ?? '-',
                    $r['indicator_names'] ?: '-',
                    $r['avg_progress'] !== null ? $r['avg_progress'] : '-',
                    $r['submitter_name'],
                    date('d M Y', strtotime($r['submission_date'])),
                    $r['status'],
                    $r['approval_decision'] ?? '-',
                ]);
            }
        }
        fclose($out);
        exit;
    }
}
