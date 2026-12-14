<?php
require_once __DIR__ . '/../config/Database.php';

class MELResult {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function getAll(
        ?string $search = null,
        ?string $statusFilter = null,
        ?int $projectId = null,
        ?string $periode = null,
        bool $excludeDraft = false,
        ?int $plUserId = null,
        bool $onlyDirectorVisible = false
    ): array {
        $where = [];
        $params = [];

        if ($onlyDirectorVisible) {
            $where[] = "mr.status IN ('Diajukan', 'Disetujui')";
        } elseif ($excludeDraft) {
            $where[] = "mr.status != 'Draf'";
        }
        if ($plUserId !== null) {
            $where[] = "(p.created_by = ? OR EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id = p.project_id AND pm.user_id = ?))";
            $params[] = $plUserId;
            $params[] = $plUserId;
        }
        if (!empty($search)) {
            $where[] = "(a.activity_name LIKE ? OR p.project_name LIKE ? OR p.project_code LIKE ? OR u.name LIKE ?)";
            $term = '%' . trim($search) . '%';
            $params[] = $term; $params[] = $term; $params[] = $term; $params[] = $term;
        }
        if (!empty($statusFilter)) {
            $where[] = "mr.status = ?";
            $params[] = $statusFilter;
        }
        if (!empty($projectId)) {
            $where[] = "p.project_id = ?";
            $params[] = $projectId;
        }
        if (!empty($periode)) {
            $where[] = "DATE_FORMAT(mr.submission_date, '%Y-%m') = ?";
            $params[] = $periode;
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $sql = "
            SELECT mr.*,
                   DATE_FORMAT(mr.submission_date, '%Y-%m') as periode_rekap,
                   a.activity_name, p.project_id, p.project_name, p.project_code,
                   p.start_date as project_start_date, p.end_date as project_end_date,
                   u.name as submitter_name,
                   e.result as eval_result, e.notes as eval_notes,
                   ap.approval_id, ap.decision as approval_decision, ap.approval_date, ap.notes as approval_notes,
                   approver.name as approver_name,
                   (SELECT COUNT(*) FROM activities a3
                    WHERE a3.project_id = p.project_id) as total_activities,
                   (SELECT COUNT(*) FROM indicators i2
                    JOIN activities a2 ON i2.activity_id = a2.activity_id
                    WHERE a2.project_id = p.project_id) as total_indicators,
                   (SELECT GROUP_CONCAT(i2.indicator_name SEPARATOR '; ') FROM indicators i2
                    JOIN activities a2 ON i2.activity_id = a2.activity_id
                    WHERE a2.project_id = p.project_id) as indicator_names
            FROM mel_results mr
            JOIN activities a ON mr.activity_id = a.activity_id
            JOIN projects p ON a.project_id = p.project_id
            JOIN users u ON mr.submitted_by = u.user_id
            LEFT JOIN evaluations e ON mr.evaluation_id = e.evaluation_id
            LEFT JOIN (
                SELECT ap1.*
                FROM approvals ap1
                INNER JOIN (
                    SELECT mel_result_id, MAX(approval_id) as max_id
                    FROM approvals
                    GROUP BY mel_result_id
                ) ap2 ON ap1.approval_id = ap2.max_id
            ) ap ON mr.mel_result_id = ap.mel_result_id
            LEFT JOIN users approver ON ap.approved_by = approver.user_id
            {$whereClause}
            ORDER BY mr.mel_result_id DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        // Hitung rata-rata capaian hanya dari indikator kuantitatif yang dapat dihitung (target > 0), maksimal 100%
        foreach ($rows as &$row) {
            $pid = (int)$row['project_id'];
            $per = $row['periode_rekap'] ?? null;
            $selectedIds = self::parseSelectedActivityIds($row['selected_activity_ids'] ?? null);
            if ($selectedIds !== null) {
                $row['total_activities'] = count($selectedIds);
            }
            $row['avg_progress'] = $this->calculateProjectAvgProgress($pid, $per, $selectedIds);
        }
        return $rows;
    }

    /** Decode JSON selected_activity_ids menjadi array int, atau null jika semua kegiatan */
    public static function parseSelectedActivityIds(?string $raw): ?array {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded)) {
            return null;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $decoded), fn($v) => $v > 0)));
        return empty($ids) ? null : $ids;
    }

    /** Hitung persentase capaian tunggal (maksimal 100%, null jika kualitatif atau target <= 0) */
    public static function computePercentage(?string $activityType, $targetValue, $realizationValue): ?float {
        if (($activityType ?? 'Kuantitatif') === 'Kualitatif') {
            return null;
        }
        $target = (float)($targetValue ?? 0);
        if ($target <= 0) {
            return null;
        }
        $real = (float)($realizationValue ?? 0);
        return min(100.0, round(($real / $target) * 100, 1));
    }

    /** Hitung rata-rata capaian (%) hanya dari indikator kuantitatif dengan target > 0, maksimal 100% */
    public function calculateProjectAvgProgress(int $projectId, ?string $periode = null, ?array $selectedActivityIds = null): ?float {
        $indicators = $this->getProjectIndicatorSummary($projectId, $periode, $selectedActivityIds);
        $percentages = [];
        foreach ($indicators as $ind) {
            $pct = self::computePercentage(
                $ind['activity_type'] ?? 'Kuantitatif',
                $ind['target_value'] ?? 0,
                $ind['total_realization'] ?? 0
            );
            if ($pct !== null) {
                $percentages[] = $pct;
            }
        }
        if (empty($percentages)) {
            return null;
        }
        return min(100.0, round(array_sum($percentages) / count($percentages), 1));
    }

    /** Ambil semua kegiatan dalam proyek beserta periode timeline-nya */
    public function getProjectActivities(int $projectId, ?array $selectedActivityIds = null): array {
        $actFilter = '';
        $params = [$projectId];
        if (!empty($selectedActivityIds)) {
            $placeholders = implode(',', array_fill(0, count($selectedActivityIds), '?'));
            $actFilter = " AND a.activity_id IN ({$placeholders})";
            $params = array_merge($params, $selectedActivityIds);
        }
        $stmt = $this->db->prepare("
            SELECT a.activity_id, a.activity_name, a.location, a.activity_type, a.status,
                   (SELECT MIN(at2.start_date) FROM activity_timelines at2 WHERE at2.activity_id = a.activity_id) as start_date,
                   (SELECT MAX(at2.end_date) FROM activity_timelines at2 WHERE at2.activity_id = a.activity_id) as end_date
            FROM activities a
            WHERE a.project_id = ?{$actFilter}
            ORDER BY a.activity_id ASC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Ambil seluruh indikator proyek + realisasi aktual & evaluasi terkait (opsional filter s/d periode YYYY-MM) */
    public function getProjectIndicatorSummary(int $projectId, ?string $periode = null, ?array $selectedActivityIds = null): array {
        $fuPeriodCond = $periode ? " AND DATE_FORMAT(fu.update_date, '%Y-%m') <= ?" : "";
        $evPeriodCond = $periode ? " AND DATE_FORMAT(e2.evaluation_date, '%Y-%m') <= ?" : "";
        $actFilter = '';
        $params = $periode ? [$periode, $periode, $periode, $projectId] : [$projectId];
        if (!empty($selectedActivityIds)) {
            $placeholders = implode(',', array_fill(0, count($selectedActivityIds), '?'));
            $actFilter = " AND a.activity_id IN ({$placeholders})";
            $params = array_merge($params, $selectedActivityIds);
        }

        $sql = "
            SELECT i.indicator_id, i.activity_id, a.activity_name, i.indicator_name,
                   i.target_value, i.unit, i.activity_type, i.target_description,
                   COALESCE((SELECT SUM(fu.realization_value)
                             FROM field_updates fu
                             WHERE fu.activity_id = i.activity_id
                               AND fu.status IN ('Terverifikasi', 'Dievaluasi'){$fuPeriodCond}), 0) as total_realization,
                   (SELECT e2.result FROM evaluations e2
                    WHERE e2.indicator_id = i.indicator_id{$evPeriodCond}
                    ORDER BY e2.evaluation_id DESC LIMIT 1) as eval_result,
                   (SELECT e2.notes FROM evaluations e2
                    WHERE e2.indicator_id = i.indicator_id{$evPeriodCond}
                    ORDER BY e2.evaluation_id DESC LIMIT 1) as eval_notes
            FROM indicators i
            JOIN activities a ON i.activity_id = a.activity_id
            WHERE a.project_id = ?{$actFilter}
            ORDER BY a.activity_id ASC, i.indicator_id ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Ambil catatan evaluasi Project Leader untuk seluruh kegiatan di proyek */
    public function getProjectEvaluations(int $projectId, ?string $periode = null): array {
        $periodCond = $periode ? " AND DATE_FORMAT(e.evaluation_date, '%Y-%m') <= ?" : "";
        $stmt = $this->db->prepare("
            SELECT e.evaluation_id, e.evaluation_date, e.result, e.notes,
                   a.activity_name, i.indicator_name, u.name as evaluator_name
            FROM evaluations e
            JOIN indicators i ON e.indicator_id = i.indicator_id
            JOIN activities a ON i.activity_id = a.activity_id
            JOIN users u ON e.evaluator_id = u.user_id
            WHERE a.project_id = ?{$periodCond}
            ORDER BY e.evaluation_date DESC, e.evaluation_id DESC
        ");
        $params = $periode ? [$projectId, $periode] : [$projectId];
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Ambil ringkasan indikator + realisasi aktual untuk satu kegiatan */
    public function getIndicatorSummary(int $activityId): array {
        $stmt = $this->db->prepare("
            SELECT i.indicator_id, i.indicator_name, i.target_value, i.unit, i.activity_type, i.target_description,
                   COALESCE(SUM(fu.realization_value), 0) as total_realization,
                   COALESCE(AVG(fu.progress_percentage), 0) as avg_progress
            FROM indicators i
            LEFT JOIN field_updates fu ON fu.activity_id = i.activity_id
            WHERE i.activity_id = ?
            GROUP BY i.indicator_id, i.indicator_name, i.target_value, i.unit, i.activity_type, i.target_description
            ORDER BY i.indicator_id
        ");
        $stmt->execute([$activityId]);
        return $stmt->fetchAll();
    }

    /** Ambil proyek yang layak direkap berkala (memiliki kegiatan & minimal 1 evaluasi) */
    public function getEligibleProjectsForRecap(): array {
        $stmt = $this->db->query("
            SELECT p.*
            FROM projects p
            WHERE EXISTS (
                SELECT 1 FROM activities a1 WHERE a1.project_id = p.project_id
            )
            AND EXISTS (
                SELECT 1 FROM evaluations e
                JOIN indicators i ON e.indicator_id = i.indicator_id
                JOIN activities a3 ON i.activity_id = a3.activity_id
                WHERE a3.project_id = p.project_id
            )
            ORDER BY p.project_id DESC
        ");
        return $stmt->fetchAll();
    }

    public function isProjectEligibleForRecap(int $projectId, ?string $periode = null): bool {
        $stmt = $this->db->prepare("
            SELECT 1
            FROM projects p
            WHERE p.project_id = ?
              AND EXISTS (SELECT 1 FROM activities a1 WHERE a1.project_id = p.project_id)
              AND EXISTS (
                  SELECT 1 FROM evaluations e
                  JOIN indicators i ON e.indicator_id = i.indicator_id
                  JOIN activities a3 ON i.activity_id = a3.activity_id
                  WHERE a3.project_id = p.project_id
              )
            LIMIT 1
        ");
        $stmt->execute([$projectId]);
        if (!$stmt->fetchColumn()) {
            return false;
        }
        if ($periode !== null) {
            $dup = $this->db->prepare("
                SELECT 1 FROM mel_results mr
                JOIN activities a ON mr.activity_id = a.activity_id
                WHERE a.project_id = ? AND DATE_FORMAT(mr.submission_date, '%Y-%m') = ?
                LIMIT 1
            ");
            $dup->execute([$projectId, $periode]);
            if ($dup->fetchColumn()) {
                return false;
            }
        }
        return true;
    }

    /** Ambil evaluasi terbaru pada proyek untuk membuat draf rekap proyek */
    public function findLatestEvaluationForProject(int $projectId): ?array {
        $stmt = $this->db->prepare("
            SELECT e.evaluation_id, a.activity_id
            FROM evaluations e
            JOIN indicators i ON e.indicator_id = i.indicator_id
            JOIN activities a ON i.activity_id = a.activity_id
            WHERE a.project_id = ?
            ORDER BY e.evaluation_id DESC
            LIMIT 1
        ");
        $stmt->execute([$projectId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    public function findById(int $melResultId): ?array {
        $stmt = $this->db->prepare("
            SELECT mr.*,
                   DATE_FORMAT(mr.submission_date, '%Y-%m') as periode_rekap,
                   a.activity_name, a.location, p.project_id, p.project_name, p.project_code,
                   p.start_date as project_start_date, p.end_date as project_end_date,
                   (SELECT MIN(at2.start_date) FROM activity_timelines at2 WHERE at2.activity_id = a.activity_id) as activity_start_date,
                   (SELECT MAX(at2.end_date) FROM activity_timelines at2 WHERE at2.activity_id = a.activity_id) as activity_end_date,
                   (SELECT COUNT(*) FROM field_updates fu2
                    JOIN activities a2 ON fu2.activity_id = a2.activity_id
                    WHERE a2.project_id = p.project_id) as total_field_updates,
                   u.name as submitter_name,
                   e.result as eval_result, e.notes as eval_notes, e.evaluation_date,
                   i.indicator_name, i.target_value, i.unit,
                   fu.realization_value, fu.progress_percentage, fu.evidence_file,
                   ap.approval_id, ap.decision as approval_decision, ap.approval_date, ap.notes as approval_notes,
                   approver.name as approver_name
            FROM mel_results mr
            JOIN activities a ON mr.activity_id = a.activity_id
            JOIN projects p ON a.project_id = p.project_id
            JOIN users u ON mr.submitted_by = u.user_id
            LEFT JOIN evaluations e ON mr.evaluation_id = e.evaluation_id
            LEFT JOIN indicators i ON e.indicator_id = i.indicator_id
            LEFT JOIN field_updates fu ON e.update_id = fu.update_id
            LEFT JOIN (
                SELECT ap1.*
                FROM approvals ap1
                INNER JOIN (
                    SELECT mel_result_id, MAX(approval_id) as max_id
                    FROM approvals
                    GROUP BY mel_result_id
                ) ap2 ON ap1.approval_id = ap2.max_id
            ) ap ON mr.mel_result_id = ap.mel_result_id
            LEFT JOIN users approver ON ap.approved_by = approver.user_id
            WHERE mr.mel_result_id = ?
        ");
        $stmt->execute([$melResultId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    /** Ambil daftar anggota proyek yang terlibat */
    public function getProjectMembers(int $projectId): array {
        $stmt = $this->db->prepare("
            SELECT u.name, pm.member_role
            FROM project_members pm
            JOIN users u ON pm.user_id = u.user_id
            WHERE pm.project_id = ?
            ORDER BY u.name
        ");
        $stmt->execute([$projectId]);
        return $stmt->fetchAll();
    }

    public function createMELResult(int $activityId, int $evaluationId, int $submittedBy, string $submissionDate, string $resultSummary, string $status = 'Draf', ?string $selectedActivityIds = null): int {
        $stmt = $this->db->prepare("
            INSERT INTO mel_results (activity_id, evaluation_id, submitted_by, submission_date, result_summary, selected_activity_ids, status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$activityId, $evaluationId, $submittedBy, $submissionDate, $resultSummary, $selectedActivityIds, $status]);
        return (int)$this->db->lastInsertId();
    }

    public function updateStatus(int $melResultId, string $status): bool {
        $stmt = $this->db->prepare("UPDATE mel_results SET status = ? WHERE mel_result_id = ?");
        return $stmt->execute([$status, $melResultId]);
    }

    public function deleteDraft(int $melResultId): bool {
        $stmt = $this->db->prepare("DELETE FROM mel_results WHERE mel_result_id = ? AND status = 'Draf'");
        return $stmt->execute([$melResultId]);
    }

    public function updateResultSummary(int $melResultId, string $resultSummary, string $status = 'Diajukan', bool $updateDate = true): bool {
        $sql = $updateDate
            ? "UPDATE mel_results SET result_summary = ?, status = ?, submission_date = CURDATE() WHERE mel_result_id = ?"
            : "UPDATE mel_results SET result_summary = ?, status = ? WHERE mel_result_id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$resultSummary, $status, $melResultId]);
    }

    public function countByStatus(string|array $status): int {
        if (is_array($status)) {
            $in = str_repeat('?,', count($status) - 1) . '?';
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM mel_results WHERE status IN ($in)");
            $stmt->execute($status);
            return (int)$stmt->fetchColumn();
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM mel_results WHERE status = ?");
        $stmt->execute([$status]);
        return (int)$stmt->fetchColumn();
    }

    public function countAll(): int {
        $stmt = $this->db->query("SELECT COUNT(*) FROM mel_results");
        return (int)$stmt->fetchColumn();
    }

    public function getRecentWithApproval(int $limit = 5): array {
        $stmt = $this->db->prepare("
            SELECT mr.*,
                   a.activity_name, p.project_name, p.project_code,
                   u.name as submitter_name,
                   ap.approval_id, ap.decision as approval_decision, ap.approval_date, ap.notes as approval_notes,
                   approver.name as approver_name
            FROM mel_results mr
            JOIN activities a ON mr.activity_id = a.activity_id
            JOIN projects p ON a.project_id = p.project_id
            JOIN users u ON mr.submitted_by = u.user_id
            LEFT JOIN (
                SELECT ap1.*
                FROM approvals ap1
                INNER JOIN (
                    SELECT mel_result_id, MAX(approval_id) as max_id
                    FROM approvals
                    GROUP BY mel_result_id
                ) ap2 ON ap1.approval_id = ap2.max_id
            ) ap ON mr.mel_result_id = ap.mel_result_id
            LEFT JOIN users approver ON ap.approved_by = approver.user_id
            ORDER BY mr.mel_result_id DESC
            LIMIT ?
        ");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getPendingApproval(int $limit = 10): array {
        $stmt = $this->db->prepare("
            SELECT mr.*,
                   a.activity_name, p.project_name, p.project_code,
                   u.name as submitter_name
            FROM mel_results mr
            JOIN activities a ON mr.activity_id = a.activity_id
            JOIN projects p ON a.project_id = p.project_id
            JOIN users u ON mr.submitted_by = u.user_id
            WHERE mr.status = 'Diajukan'
            ORDER BY mr.submission_date ASC, mr.mel_result_id ASC
            LIMIT ?
        ");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
