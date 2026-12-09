<?php
require_once __DIR__ . '/../config/Database.php';

class Approval {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function getByMelResultId(int $melResultId): ?array {
        $stmt = $this->db->prepare("
            SELECT ap.*, u.name as approver_name, r.role_name as approver_role
            FROM approvals ap
            JOIN users u ON ap.approved_by = u.user_id
            JOIN roles r ON u.role_id = r.role_id
            WHERE ap.mel_result_id = ?
            ORDER BY ap.approval_id DESC
            LIMIT 1
        ");
        $stmt->execute([$melResultId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    public function getHistoryByMelResultId(int $melResultId): array {
        $stmt = $this->db->prepare("
            SELECT ap.*, u.name as approver_name, r.role_name as approver_role
            FROM approvals ap
            JOIN users u ON ap.approved_by = u.user_id
            JOIN roles r ON u.role_id = r.role_id
            WHERE ap.mel_result_id = ?
            ORDER BY ap.approval_id ASC
        ");
        $stmt->execute([$melResultId]);
        return $stmt->fetchAll();
    }

    public function recordDecision(
        int $melResultId,
        int $approvedBy,
        string $approvalDate,
        string $decision,
        string $newMelStatus,
        ?string $notes = ''
    ): int {
        $stmt = $this->db->prepare("
            INSERT INTO approvals (mel_result_id, approved_by, approval_date, decision, notes)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$melResultId, $approvedBy, $approvalDate, $decision, $notes]);
        $id = (int)$this->db->lastInsertId();

        $stmt2 = $this->db->prepare("UPDATE mel_results SET status = ? WHERE mel_result_id = ?");
        $stmt2->execute([$newMelStatus, $melResultId]);

        return $id;
    }

    public function approveResult(int $melResultId, int $approvedBy, string $approvalDate, ?string $notes = ''): int {
        return $this->recordDecision($melResultId, $approvedBy, $approvalDate, 'Disetujui', 'Disetujui', $notes);
    }

    public function rejectResult(int $melResultId, int $approvedBy, string $approvalDate, ?string $notes = ''): int {
        return $this->recordDecision($melResultId, $approvedBy, $approvalDate, 'Direvisi', 'Direvisi', $notes);
    }
}
