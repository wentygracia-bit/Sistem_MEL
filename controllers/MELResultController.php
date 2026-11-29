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
            $isDirector
        );

        $pendingList  = [];
        $revisionList = [];
        $approvedList = [];
        if ($isDirector) {
            foreach ($results as $r) {
                if ($r['status'] === 'Disetujui') {
                    $approvedList[] = $r;
                } elseif (in_array($r['status'], ['Direvisi', 'Ditolak'], true)) {
                    $revisionList[] = $r;
                } else {
                    $pendingList[] = $r;
                }
            }
        }

        $projectModel = new Project();
        $projects     = $projectModel->getAll();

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

        if ((int)$user['role_id'] === 4 && $result['status'] === 'Draf') {
            AuthHelper::setFlash('error', 'Rekap masih berstatus Draf dan belum dikirim oleh Staf MEL.');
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
        $evalRef  = $melModel->findLatestEvaluationForProject($projectId);
        if (!$evalRef) {
            AuthHelper::setFlash('error', 'Proyek ini belum memiliki data evaluasi laporan lapangan dari Project Leader untuk dirangkum.');
            header('Location: ' . BASE_URL . '/mel-results');
            exit;
        }

        // Susun ringkasan awal otomatis dari data aktual database sesuai periode
        $indicators  = $melModel->getProjectIndicatorSummary($projectId, $periode);
        $evaluations = $melModel->getProjectEvaluations($projectId, $periode);

        $capaianLines = [];
        foreach ($indicators as $ind) {
            $pct = MELResult::computePercentage(
                $ind['activity_type'] ?? 'Kuantitatif',
                $ind['target_value'] ?? 0,
                $ind['total_realization'] ?? 0
            );
            if ($pct !== null) {
                $target = (float)$ind['target_value'];
                $real   = (float)$ind['total_realization'];
                $capaianLines[] = "- {$ind['indicator_name']}: " . number_format($real, 0, ',', '.') . " / " . number_format($target, 0, ',', '.') . " {$ind['unit']} ({$pct}%)";
            } else {
                $statusEval = $ind['eval_result'] ?: 'Belum dievaluasi';
                $capaianLines[] = "- {$ind['indicator_name']} (" . ($ind['activity_type'] ?? 'Kualitatif') . "): {$statusEval}";
            }
        }
        $evalNotes = array_filter(array_map(fn($e) => !empty($e['notes']) ? "- {$e['activity_name']}: {$e['notes']}" : '', $evaluations));

        $summaryCapaian = !empty($capaianLines) ? implode("\n", $capaianLines) : 'Belum ada data capaian indikator.';
        $summaryKendala = !empty($evalNotes) ? implode("\n", $evalNotes) : '';
        $summary = "Capaian:\n{$summaryCapaian}\n\nKendala:\n{$summaryKendala}\n\nStrategi:\n\n\nTindak Lanjut:\n";

        $submissionDate = ($periode === date('Y-m')) ? date('Y-m-d') : ($periode . '-01');
        $newId = $melModel->createMELResult(
            (int)$evalRef['activity_id'],
            (int)$evalRef['evaluation_id'],
            (int)$user['user_id'],
            $submissionDate,
            $summary,
            'Draf'
        );

        AuthHelper::setFlash('success', 'Rancangan Rekap MEL berhasil disusun otomatis dari data aktual. Silakan periksa sebelum mengirim ke Direktur.');
        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $newId);
        exit;
    }

    public function resubmit(): void {
        AuthHelper::requireRole([2]); // Staf MEL

        $melResultId         = (int)($_POST['mel_result_id'] ?? 0);
        $actionType          = $_POST['action_type'] ?? 'send_to_director';
        $summaryCapaian      = trim($_POST['summary_capaian'] ?? '');
        $summaryKendala      = trim($_POST['summary_kendala'] ?? '');
        $summaryStrategi     = trim($_POST['summary_strategi'] ?? '');
        $summaryTindakLanjut = trim($_POST['summary_tindak_lanjut'] ?? '');

        $summary = "Capaian:\n{$summaryCapaian}\n\nKendala:\n{$summaryKendala}\n\nStrategi:\n{$summaryStrategi}\n\nTindak Lanjut:\n{$summaryTindakLanjut}";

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

        // Kirim ke Direktur
        $wasRevision = in_array($existing['status'], ['Direvisi', 'Ditolak'], true);
        $melModel->updateResultSummary($melResultId, $summary, 'Diajukan', false);

        $userModel  = new User();
        $directors  = $userModel->getByRole(4);
        $notifModel = new Notification();
        $notifTitle = $wasRevision ? 'Rekap MEL Diajukan Ulang' : 'Rekap MEL Baru';
        $notifMsg   = $wasRevision
            ? 'Rekap MEL proyek "' . $existing['project_name'] . '" telah diperbaiki dan dikirim ulang oleh Staf MEL.'
            : 'Rekap MEL proyek "' . $existing['project_name'] . '" dikirim oleh Staf MEL dan membutuhkan persetujuan Direktur.';

        foreach ($directors as $dir) {
            $notifModel->sendNotification($dir['user_id'], $existing['activity_id'], $notifTitle, $notifMsg);
        }

        AuthHelper::setFlash('success', 'Rekap MEL berhasil dikirim ke Direktur untuk diperiksa dan disahkan.');
        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
        exit;
    }

    public function approve(): void {
        AuthHelper::requireRole([4]); // Direktur
        $user = AuthHelper::getUser();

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
        if ($decision === 'Disetujui') {
            $approvalModel->approveResult($melResultId, $user['user_id'], $date, $notes);
            AuthHelper::setFlash('success', 'Rekap MEL telah disetujui dan disahkan.');
        } else {
            $approvalModel->rejectResult($melResultId, $user['user_id'], $date, $notes);
            AuthHelper::setFlash('warning', 'Permintaan revisi telah dikirim ke Staf MEL.');
        }

        $notifModel = new Notification();
        $notifMsg   = $decision === 'Disetujui'
            ? 'Direktur telah menyetujui dan mengesahkan Rekap MEL proyek: ' . $doc['project_name']
            : 'Direktur meminta revisi pada Rekap MEL proyek "' . $doc['project_name'] . '". Catatan: ' . $notes;
        $notifModel->sendNotification($doc['submitted_by'], $doc['activity_id'], 'Keputusan Direktur', $notifMsg);

        header('Location: ' . BASE_URL . '/mel-results/detail?id=' . $melResultId);
        exit;
    }

    /** Cetak / Unduh PDF langsung tanpa halaman perantara */
    public function exportPdf(): void {
        AuthHelper::requireRole([2, 4]);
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
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Rekap MEL - YNKI</title>';
        echo '<style>body{font-family:Arial,sans-serif;font-size:12px;margin:20px;color:#1e293b;}table{width:100%;border-collapse:collapse;margin-top:8px;margin-bottom:14px;}th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;vertical-align:top;}th{background:#f4faeb;font-weight:700;}h1,h2{color:#1e330c;margin-bottom:6px;}h2{font-size:14px;margin-top:14px;}.meta{margin-bottom:12px;line-height:1.6;}@media print{body{margin:0;}}</style>';
        echo '</head><body onload="window.print()" onafterprint="window.close()">';
        echo '<h1>Laporan Rekap MEL — YNKI</h1>';
        echo '<p style="color:#64748b;margin-top:0;">Dicetak: ' . date('d F Y, H:i') . '</p>';

        if ($id > 0 && $result) {
            $projPeriod = (!empty($result['project_start_date']) || !empty($result['project_end_date']))
                ? (($result['project_start_date'] ? date('d M Y', strtotime($result['project_start_date'])) : '-') . ' s/d ' . ($result['project_end_date'] ? date('d M Y', strtotime($result['project_end_date'])) : '-'))
                : '-';
            $memberList = !empty($members)
                ? implode(', ', array_map(fn($m) => $m['name'] . (!empty($m['member_role']) ? ' (' . $m['member_role'] . ')' : ''), $members))
                : '-';
            $statusLabel = $result['status'] === 'Diajukan' ? 'Menunggu Persetujuan' : ($result['status'] === 'Direvisi' ? 'Perlu Revisi' : $result['status']);

            echo '<div class="meta">';
            echo '<strong>Proyek:</strong> ' . htmlspecialchars($result['project_name']) . ' (' . htmlspecialchars($result['project_code']) . ')<br>';
            echo '<strong>Periode Proyek:</strong> ' . htmlspecialchars($projPeriod) . ' &nbsp;|&nbsp; <strong>Periode Rekap:</strong> ' . htmlspecialchars($result['periode_rekap'] ?? '-') . '<br>';
            echo '<strong>Anggota Terlibat:</strong> ' . htmlspecialchars($memberList) . '<br>';
            echo '<strong>Penyusun (Staf MEL):</strong> ' . htmlspecialchars($result['submitter_name']) . ' &nbsp;|&nbsp; <strong>Tanggal:</strong> ' . date('d F Y', strtotime($result['submission_date'])) . ' &nbsp;|&nbsp; <strong>Status:</strong> ' . htmlspecialchars($statusLabel);
            if ($avgProgress !== null) {
                echo ' &nbsp;|&nbsp; <strong>Rata-rata Capaian Indikator Terukur:</strong> ' . $avgProgress . '%';
            }
            echo '</div>';

            echo '<h2>Rincian Kegiatan</h2>';
            echo '<table><tr><th>Nama Kegiatan</th><th>Periode Kegiatan</th><th>Status</th></tr>';
            foreach ($activities as $act) {
                $actPer = (!empty($act['start_date']) || !empty($act['end_date']))
                    ? (($act['start_date'] ? date('d M Y', strtotime($act['start_date'])) : '-') . ' s/d ' . ($act['end_date'] ? date('d M Y', strtotime($act['end_date'])) : '-'))
                    : '-';
                echo '<tr><td>' . htmlspecialchars($act['activity_name']) . '</td><td>' . htmlspecialchars($actPer) . '</td><td>' . htmlspecialchars($act['status'] ?? '-') . '</td></tr>';
            }
            echo '</table>';

            echo '<h2>Capaian Indikator Aktual</h2>';
            echo '<table><tr><th>Kegiatan</th><th>Indikator</th><th>Jenis</th><th>Target</th><th>Realisasi</th><th>Capaian / Evaluasi</th></tr>';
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
                    . '<td>' . htmlspecialchars($capaianText) . '</td></tr>';
            }
            echo '</table>';

            if (!empty($evaluations)) {
                echo '<h2>Catatan Evaluasi Project Leader</h2>';
                echo '<table><tr><th>Kegiatan</th><th>Indikator</th><th>Evaluator</th><th>Hasil</th><th>Catatan</th></tr>';
                foreach ($evaluations as $ev) {
                    echo '<tr><td>' . htmlspecialchars($ev['activity_name']) . '</td><td>' . htmlspecialchars($ev['indicator_name']) . '</td><td>' . htmlspecialchars($ev['evaluator_name']) . '</td><td>' . htmlspecialchars($ev['result'] ?? '-') . '</td><td>' . nl2br(htmlspecialchars($ev['notes'] ?? '-')) . '</td></tr>';
                }
                echo '</table>';
            }

            echo '<h2>Ringkasan Narasi Rekap</h2><pre style="white-space:pre-wrap;font-family:Arial,sans-serif;">' . htmlspecialchars($result['result_summary'] ?? '') . '</pre>';

            if (!empty($result['approval_decision'])) {
                echo '<h2>Pengesahan Direktur</h2>';
                echo '<p><strong>Keputusan:</strong> ' . htmlspecialchars($result['approval_decision']) . ' oleh ' . htmlspecialchars($result['approver_name'] ?? '-') . ' (' . date('d M Y', strtotime($result['approval_date'])) . ')<br>';
                echo '<strong>Catatan:</strong> ' . nl2br(htmlspecialchars($result['approval_notes'] ?? '-')) . '</p>';
            }
        } else {
            echo '<table><tr><th>No</th><th>Proyek</th><th>Periode</th><th>Indikator</th><th>Capaian Rata-rata</th><th>Penyusun</th><th>Status</th></tr>';
            $no = 1;
            foreach ($rows as $r) {
                $statusLabel = $r['status'] === 'Diajukan' ? 'Menunggu Persetujuan' : ($r['status'] === 'Direvisi' ? 'Perlu Revisi' : $r['status']);
                echo '<tr><td>' . $no++ . '</td>'
                    . '<td>' . htmlspecialchars($r['project_name']) . '</td>'
                    . '<td>' . htmlspecialchars($r['periode_rekap'] ?? '-') . '</td>'
                    . '<td>' . htmlspecialchars($r['indicator_names'] ?: '-') . '</td>'
                    . '<td style="text-align:center;">' . ($r['avg_progress'] !== null ? $r['avg_progress'] . '%' : '-') . '</td>'
                    . '<td>' . htmlspecialchars($r['submitter_name']) . '</td>'
                    . '<td>' . htmlspecialchars($statusLabel) . '</td></tr>';
            }
            echo '</table>';
        }
        echo '</body></html>';
        exit;
    }

    /** Export Excel (CSV UTF-8 BOM) */
    public function exportExcel(): void {
        AuthHelper::requireRole([2, 4]);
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
