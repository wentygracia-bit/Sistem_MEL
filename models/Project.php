<?php
require_once __DIR__ . '/../config/Database.php';

class Project {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public static function formatMonthYear(?string $dateStr): string {
        if (empty($dateStr)) {
            return '-';
        }
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $ts = strtotime($dateStr);
        if (!$ts) {
            return '-';
        }
        return ($months[(int)date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
    }

    public function getAll(bool $onlyPublic = false, ?string $search = null, ?string $statusFilter = null): array {
        $where = [];
        $params = [];

        if ($onlyPublic) {
            $where[] = "p.public_status = 'Dipublikasikan'";
        }

        if (!empty($search)) {
            $where[] = "(p.project_name LIKE ? OR p.project_code LIKE ?)";
            $term = '%' . trim($search) . '%';
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($statusFilter)) {
            $where[] = "p.status = ?";
            $params[] = $statusFilter;
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        $sql = "
            SELECT p.*, u.name as creator_name,
                   (SELECT COUNT(*) FROM activities a WHERE a.project_id = p.project_id) as total_activities,
                   (SELECT COUNT(*) FROM project_members pm WHERE pm.project_id = p.project_id) as total_members
            FROM projects p
            LEFT JOIN users u ON p.created_by = u.user_id
            {$whereClause}
            ORDER BY p.project_id DESC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Statistik ringkasan publik dari seluruh proyek & kegiatan (terlepas dari status publikasi) */
    public function getPublicSummaryStats(): array {
        $totalProjects  = (int)$this->db->query("SELECT COUNT(*) FROM projects")->fetchColumn();
        $activeProjects = (int)$this->db->query("SELECT COUNT(*) FROM projects WHERE status = 'Aktif'")->fetchColumn();
        $totalActivities = (int)$this->db->query("SELECT COUNT(*) FROM activities a JOIN projects p ON a.project_id = p.project_id")->fetchColumn();

        return [
            'total_projects'   => $totalProjects,
            'active_projects'  => $activeProjects,
            'total_activities' => $totalActivities,
        ];
    }

    /** Daftar proyek berstatus Dipublikasikan beserta wilayah kerja & progres capaian terverifikasi */
    public function getPublicProjectsWithProgress(): array {
        $stmt = $this->db->query("
            SELECT p.*,
                   (SELECT COUNT(*) FROM activities a WHERE a.project_id = p.project_id) as total_activities,
                   (SELECT GROUP_CONCAT(DISTINCT NULLIF(TRIM(a.location), '') ORDER BY a.activity_id SEPARATOR ', ')
                    FROM activities a
                    WHERE a.project_id = p.project_id) as work_area
            FROM projects p
            WHERE p.public_status = 'Dipublikasikan'
            ORDER BY p.project_id DESC
        ");
        $projects = $stmt->fetchAll();

        $indStmt = $this->db->prepare("
            SELECT i.indicator_id, i.activity_type, i.target_value,
                   COALESCE((SELECT SUM(fu.realization_value)
                             FROM field_updates fu
                             WHERE fu.activity_id = i.activity_id
                               AND fu.status IN ('Terverifikasi', 'Dievaluasi')), 0) as verified_realization,
                   (SELECT COUNT(*)
                    FROM field_updates fu
                    WHERE fu.activity_id = i.activity_id
                      AND fu.status IN ('Terverifikasi', 'Dievaluasi')) as verified_count
            FROM indicators i
            JOIN activities a ON i.activity_id = a.activity_id
            WHERE a.project_id = ?
        ");

        foreach ($projects as &$proj) {
            $indStmt->execute([(int)$proj['project_id']]);
            $indicators = $indStmt->fetchAll();

            $percentages = [];
            foreach ($indicators as $ind) {
                if ((int)$ind['verified_count'] === 0) {
                    continue;
                }
                if (($ind['activity_type'] ?? 'Kuantitatif') === 'Kualitatif') {
                    continue;
                }
                $target = (float)($ind['target_value'] ?? 0);
                if ($target <= 0) {
                    continue;
                }
                $real = (float)($ind['verified_realization'] ?? 0);
                $percentages[] = min(100.0, round(($real / $target) * 100, 1));
            }

            $proj['public_progress'] = !empty($percentages)
                ? min(100.0, round(array_sum($percentages) / count($percentages), 1))
                : null;
        }

        return $projects;
    }

    public function findById(int $projectId): ?array {
        $stmt = $this->db->prepare("
            SELECT p.*, u.name as creator_name 
            FROM projects p
            LEFT JOIN users u ON p.created_by = u.user_id
            WHERE p.project_id = ?
        ");
        $stmt->execute([$projectId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    public function generateNextProjectCode(?int $year = null): string {
        $targetYear = $year ?? (int)date('Y');
        $prefix = "PRJ-YNKI-{$targetYear}-";

        // Cari semua project_code dengan prefix tahun yang bersangkutan
        $stmt = $this->db->prepare("
            SELECT project_code 
            FROM projects 
            WHERE project_code LIKE ?
        ");
        $stmt->execute([$prefix . '%']);
        $codes = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $maxNumber = 0;
        foreach ($codes as $code) {
            // Ambil nomor urut setelah prefix PRJ-YNKI-YYYY- (bisa diikuti suffix/kata kunci seperti PRJ-YNKI-2026-001-MGR)
            $afterPrefix = substr($code, strlen($prefix));
            if (preg_match('/^(\d+)/', $afterPrefix, $matches)) {
                $num = (int)$matches[1];
                if ($num > $maxNumber) {
                    $maxNumber = $num;
                }
            }
        }

        $nextNumber = $maxNumber + 1;
        // Format minimal 3 digit dengan leading zero, jika >= 1000 tetap utuh
        $formattedNumber = str_pad((string)$nextNumber, 3, '0', STR_PAD_LEFT);

        return $prefix . $formattedNumber;
    }

    public function codeExists(string $projectCode): bool {
        $stmt = $this->db->prepare("SELECT 1 FROM projects WHERE project_code = ? LIMIT 1");
        $stmt->execute([$projectCode]);
        return (bool)$stmt->fetchColumn();
    }

    public function create(string $projectCode, string $projectName, string $description, ?string $startDate, ?string $endDate, string $status, string $publicStatus, int $createdBy): int {
        $stmt = $this->db->prepare("
            INSERT INTO projects (project_code, project_name, description, start_date, end_date, status, public_status, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$projectCode, $projectName, $description, $startDate, $endDate, $status, $publicStatus, $createdBy]);
        return (int)$this->db->lastInsertId();
    }

    public function update(int $projectId, string $projectCode, string $projectName, string $description, ?string $startDate, ?string $endDate, string $status, string $publicStatus): bool {
        $stmt = $this->db->prepare("
            UPDATE projects 
            SET project_code = ?, project_name = ?, description = ?, start_date = ?, end_date = ?, status = ?, public_status = ?
            WHERE project_id = ?
        ");
        return $stmt->execute([$projectCode, $projectName, $description, $startDate, $endDate, $status, $publicStatus, $projectId]);
    }

    public function delete(int $projectId): bool {
        $stmt = $this->db->prepare("DELETE FROM projects WHERE project_id = ?");
        return $stmt->execute([$projectId]);
    }

    public function getMembers(int $projectId): array {
        $stmt = $this->db->prepare("
            SELECT pm.*, u.name, u.email, u.organization, r.role_name
            FROM project_members pm
            JOIN users u ON pm.user_id = u.user_id
            JOIN roles r ON u.role_id = r.role_id
            WHERE pm.project_id = ?
            ORDER BY pm.project_member_id ASC
        ");
        $stmt->execute([$projectId]);
        return $stmt->fetchAll();
    }

    public function addMember(int $projectId, int $userId, string $memberRole): bool {
        $stmt = $this->db->prepare("
            INSERT INTO project_members (project_id, user_id, member_role)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE member_role = VALUES(member_role)
        ");
        return $stmt->execute([$projectId, $userId, $memberRole]);
    }

    public function updateMember(int $projectMemberId, int $userId, string $memberRole): bool {
        $stmt = $this->db->prepare("
            UPDATE project_members
            SET user_id = ?, member_role = ?
            WHERE project_member_id = ?
        ");
        return $stmt->execute([$userId, $memberRole, $projectMemberId]);
    }

    public function removeMember(int $projectMemberId): bool {
        $stmt = $this->db->prepare("DELETE FROM project_members WHERE project_member_id = ?");
        return $stmt->execute([$projectMemberId]);
    }

    public function isMember(int $projectId, int $userId): bool {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) 
            FROM project_members 
            WHERE project_id = ? AND user_id = ?
        ");
        $stmt->execute([$projectId, $userId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function getProjectsForUser(int $userId, int $roleId, ?string $search = null, ?string $statusFilter = null): array {
        // Direktur, Staf MEL & Manager MEL can view all projects
        if (in_array((int)$roleId, [2, 4, 5], true)) {
            return $this->getAll(false, $search, $statusFilter);
        }

        // Others view projects where they are creator or assigned member
        $where = ["(p.created_by = ? OR pm.user_id = ?)"];
        $params = [$userId, $userId];

        if (!empty($search)) {
            $where[] = "(p.project_name LIKE ? OR p.project_code LIKE ?)";
            $term = '%' . trim($search) . '%';
            $params[] = $term;
            $params[] = $term;
        }

        if (!empty($statusFilter)) {
            $where[] = "p.status = ?";
            $params[] = $statusFilter;
        }

        $whereClause = "WHERE " . implode(" AND ", $where);

        $stmt = $this->db->prepare("
            SELECT DISTINCT p.*, u.name as creator_name,
                   (SELECT COUNT(*) FROM activities a WHERE a.project_id = p.project_id) as total_activities
            FROM projects p
            LEFT JOIN users u ON p.created_by = u.user_id
            LEFT JOIN project_members pm ON p.project_id = pm.project_id
            {$whereClause}
            ORDER BY p.project_id DESC
        ");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countActiveProjects(): int {
        $stmt = $this->db->query("SELECT COUNT(*) FROM projects WHERE status = 'Aktif'");
        return (int)$stmt->fetchColumn();
    }
}

