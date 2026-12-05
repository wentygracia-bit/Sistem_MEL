<?php
require_once __DIR__ . '/../helpers/AuthHelper.php';
require_once __DIR__ . '/../models/Project.php';
require_once __DIR__ . '/../models/Activity.php';
require_once __DIR__ . '/../models/Indicator.php';
require_once __DIR__ . '/../models/ActivityTimeline.php';
require_once __DIR__ . '/../models/User.php';

class ProjectController {
    public function index(): void {
        AuthHelper::requireLogin();
        $user = AuthHelper::getUser();
        $projectModel = new Project();
        $activityModel = new Activity();

        $search = trim($_GET['search'] ?? '');
        $statusFilter = trim($_GET['status'] ?? '');
        $projectIdFilter = !empty($_GET['project_id']) ? (int)$_GET['project_id'] : null;

        $projects = $projectModel->getProjectsForUser(
            $user['user_id'], 
            $user['role_id'],
            $search !== '' ? $search : null,
            $statusFilter !== '' ? $statusFilter : null
        );

        // Data khusus untuk Staf Lapangan (Role 1): Daftar Kegiatan Penugasan
        $fieldActivities = [];
        if ($user['role_id'] == 1) {
            $fieldActivities = $activityModel->getActivitiesForUser(
                $user['user_id'],
                1,
                $search !== '' ? $search : null,
                $statusFilter !== '' ? $statusFilter : null,
                $projectIdFilter
            );
        }

        $pageTitle = 'Proyek & Kegiatan';
        $activeMenu = 'projects';
        require_once __DIR__ . '/../views/projects/index.php';
    }

    public function detail(): void {
        AuthHelper::requireLogin();
        $projectId = (int)($_GET['id'] ?? 0);
        $projectModel = new Project();
        $project = $projectModel->findById($projectId);

        if (!$project) {
            AuthHelper::setFlash('error', 'Proyek tidak ditemukan.');
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $currentUser = AuthHelper::getUser();
        // Validasi akses: Staf Lapangan (1) & PL (3) hanya boleh mengakses proyek jika ditugaskan sebagai anggota / pembuat
        if (in_array((int)$currentUser['role_id'], [1, 3], true)) {
            $isCreator = ((int)$project['created_by'] === (int)$currentUser['user_id']);
            $isMember = $projectModel->isMember($projectId, (int)$currentUser['user_id']);
            if (!$isCreator && !$isMember) {
                AuthHelper::setFlash('error', 'Akses ditolak: Anda tidak terdaftar sebagai anggota atau penanggung jawab pada proyek ini.');
                header('Location: ' . BASE_URL . '/projects');
                exit;
            }
        }

        $searchActivity = trim($_GET['q'] ?? '');
        $statusActivity = trim($_GET['status_act'] ?? '');

        $activityModel = new Activity();
        $activities = $activityModel->getByProjectId(
            $projectId,
            $searchActivity !== '' ? $searchActivity : null,
            $statusActivity !== '' ? $statusActivity : null
        );
        $members = $projectModel->getMembers($projectId);

        $userModel = new User();
        $allUsers = $userModel->getAll();

        $pageTitle = 'Proyek: ' . $project['project_name'];
        $activeMenu = 'projects';
        require_once __DIR__ . '/../views/projects/detail.php';
    }

    public function create(): void {
        AuthHelper::requireRole([2]); // Hanya Staf MEL (Direktur hanya memantau)
        $user = AuthHelper::getUser();
        $projectModel = new Project();
        $userModel = new User();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $name = trim($_POST['project_name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $rawStart = trim($_POST['start_date'] ?? '');
            $rawEnd   = trim($_POST['end_date'] ?? '');
            $startDate = $rawStart !== ''
                ? (preg_match('/^\d{4}-\d{2}$/', $rawStart) ? $rawStart . '-01' : $rawStart)
                : null;
            $endDate = $rawEnd !== ''
                ? (preg_match('/^\d{4}-\d{2}$/', $rawEnd) ? date('Y-m-t', strtotime($rawEnd . '-01')) : $rawEnd)
                : null;

            if ($startDate && $endDate && $endDate < $startDate) {
                AuthHelper::setFlash('error', 'Bulan & Tahun Selesai tidak boleh lebih awal dari Bulan & Tahun Mulai.');
                header('Location: ' . BASE_URL . '/projects/create');
                exit;
            }
            $status = $_POST['status'] ?? 'Aktif';
            $publicStatus = $_POST['public_status'] ?? 'Draft';

            $projectLeaders = isset($_POST['project_leaders']) && is_array($_POST['project_leaders']) 
                ? array_map('intval', $_POST['project_leaders']) 
                : [];
            $fieldStaffs = isset($_POST['field_staffs']) && is_array($_POST['field_staffs']) 
                ? array_map('intval', $_POST['field_staffs']) 
                : [];

            if (empty($name)) {
                AuthHelper::setFlash('error', 'Nama Proyek wajib diisi.');
                header('Location: ' . BASE_URL . '/projects/create');
                exit;
            }

            $inputCode = trim($_POST['project_code'] ?? '');

            // Tentukan tahun berdasarkan tanggal mulai proyek jika ada, atau tahun sekarang
            $targetYear = !empty($startDate) ? (int)date('Y', strtotime($startDate)) : (int)date('Y');
            
            $newId = null;

            // Jika staf MEL memasukkan kode proyek kustom
            if (!empty($inputCode)) {
                $code = strtoupper($inputCode);
                // Validasi duplikasi kode
                if ($projectModel->codeExists($code)) {
                    AuthHelper::setFlash('error', "Kode Proyek '{$code}' sudah digunakan. Harap gunakan kode atau kata kunci yang berbeda.");
                    header('Location: ' . BASE_URL . '/projects/create');
                    exit;
                }
                try {
                    $newId = $projectModel->create($code, $name, $desc, $startDate, $endDate, $status, $publicStatus, $user['user_id']);
                } catch (Exception $e) {
                    AuthHelper::setFlash('error', 'Gagal membuat proyek: ' . $e->getMessage());
                    header('Location: ' . BASE_URL . '/projects/create');
                    exit;
                }
            } else {
                // Fallback: Generate kode otomatis di sisi server dengan penanganan konkurensi (retry loop)
                $maxRetries = 5;
                $attempt = 0;

                while ($attempt < $maxRetries) {
                    $attempt++;
                    $code = $projectModel->generateNextProjectCode($targetYear);
                    try {
                        $newId = $projectModel->create($code, $name, $desc, $startDate, $endDate, $status, $publicStatus, $user['user_id']);
                        break;
                    } catch (PDOException $e) {
                        if ($e->getCode() == '23000' || str_contains($e->getMessage(), 'Duplicate entry')) {
                            if ($attempt >= $maxRetries) {
                                AuthHelper::setFlash('error', 'Gagal membuat kode proyek unik. Silakan coba lagi.');
                                header('Location: ' . BASE_URL . '/projects/create');
                                exit;
                            }
                            usleep(50000); // 50ms pause
                            continue;
                        }
                        throw $e;
                    } catch (Exception $e) {
                        throw $e;
                    }
                }
            }

            try {
                // 1. Tambahkan pembuat proyek (Staf MEL) otomatis sebagai anggota
                $projectModel->addMember($newId, (int)$user['user_id'], $user['role_name'] ?? 'Staf MEL');

                // 2. Tambahkan Project Leader yang dipilih
                foreach ($projectLeaders as $plId) {
                    if ($plId > 0) {
                        $projectModel->addMember($newId, $plId, 'Project Leader');
                    }
                }

                // 3. Tambahkan Staf Lapangan yang dipilih
                foreach ($fieldStaffs as $fsId) {
                    if ($fsId > 0) {
                        $projectModel->addMember($newId, $fsId, 'Staf Lapangan');
                    }
                }

                AuthHelper::setFlash('success', 'Proyek berhasil dibuat dengan kode ' . htmlspecialchars($code) . ' dan tim anggota telah ditugaskan.');
                header('Location: ' . BASE_URL . '/projects/detail?id=' . $newId);
                exit;
            } catch (Exception $e) {
                AuthHelper::setFlash('error', 'Gagal membuat proyek: ' . $e->getMessage());
                header('Location: ' . BASE_URL . '/projects/create');
                exit;
            }
        }

        // Ambil daftar Staf Lapangan (Role 1) dan Project Leader (Role 3) yang aktif
        $projectLeaders = $userModel->getByRole(3);
        $fieldStaffs = $userModel->getByRole(1);

        $autoProjectCode = $projectModel->generateNextProjectCode();
        $pageTitle = 'Tambah Proyek Baru';
        $activeMenu = 'projects';
        require_once __DIR__ . '/../views/projects/create.php';
    }

    public function addMember(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader
        $projectId = (int)($_POST['project_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $role = trim($_POST['member_role'] ?? '');

        if ($projectId > 0 && $userId > 0) {
            if ($role === '') {
                $userModel = new User();
                $u = $userModel->findById($userId);
                $role = $u['role_name'] ?? 'Anggota';
            }
            $projectModel = new Project();
            $projectModel->addMember($projectId, $userId, $role);
            AuthHelper::setFlash('success', 'Anggota berhasil ditambahkan ke proyek.');
        }
        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
        exit;
    }

    public function editMember(): void {
        AuthHelper::requireRole([2, 3]);
        $projectId = (int)($_POST['project_id'] ?? 0);
        $memberId  = (int)($_POST['project_member_id'] ?? 0);
        $userId    = (int)($_POST['user_id'] ?? 0);
        $role      = trim($_POST['member_role'] ?? '');

        if ($projectId > 0 && $memberId > 0 && $userId > 0) {
            if ($role === '') {
                $userModel = new User();
                $u = $userModel->findById($userId);
                $role = $u['role_name'] ?? 'Anggota';
            }
            $projectModel = new Project();
            $projectModel->updateMember($memberId, $userId, $role);
            AuthHelper::setFlash('success', 'Data anggota proyek berhasil diperbarui.');
        }
        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
        exit;
    }

    public function removeMember(): void {
        AuthHelper::requireRole([2, 3]);
        $projectId = (int)($_POST['project_id'] ?? 0);
        $memberId  = (int)($_POST['project_member_id'] ?? 0);

        if ($projectId > 0 && $memberId > 0) {
            $projectModel = new Project();
            $projectModel->removeMember($memberId);
            AuthHelper::setFlash('success', 'Anggota berhasil dihapus dari proyek.');
        }
        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
        exit;
    }

    public function createActivity(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader (Direktur hanya memantau)
        $projectId = (int)($_POST['project_id'] ?? 0);
        $activityName = trim($_POST['activity_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $activityType = trim($_POST['activity_type'] ?? 'Kuantitatif');
        $status = $_POST['status'] ?? 'Perencanaan';

        // Validasi jenis kegiatan
        if (!in_array($activityType, ['Kuantitatif', 'Kualitatif'])) {
            $activityType = 'Kuantitatif';
        }

        $startDate = $_POST['start_date'] ?? null;
        $endDate = $_POST['end_date'] ?? null;
        // Hitung reminder otomatis 10 hari sebelum kegiatan dimulai
        $reminderDate = !empty($startDate) ? date('Y-m-d', strtotime($startDate . ' -10 days')) : null;

        if ($projectId > 0 && !empty($activityName)) {
            $activityModel = new Activity();
            $activityId = $activityModel->create($projectId, $activityName, $description, $location, $status, $activityType);

            if ($startDate && $endDate) {
                $timelineModel = new ActivityTimeline();
                $timelineModel->save($activityId, $startDate, $endDate, $reminderDate, 'Dalam Jadwal');
            }

            AuthHelper::setFlash('success', 'Kegiatan baru berhasil ditambahkan.');
        } else {
            AuthHelper::setFlash('error', 'Nama kegiatan wajib diisi.');
        }

        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
        exit;
    }

    public function addIndicator(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $activityId = (int)($_POST['activity_id'] ?? 0);
        $projectId = (int)($_POST['project_id'] ?? 0);
        $indicatorName = trim($_POST['indicator_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $targetDescription = trim($_POST['target_description'] ?? '');

        $activityType = trim($_POST['activity_type'] ?? 'Kuantitatif');

        if (!in_array($activityType, ['Kuantitatif', 'Kualitatif'])) {
            $activityType = 'Kuantitatif';
        }

        if ($activityId <= 0 || empty($indicatorName)) {
            AuthHelper::setFlash('error', 'Nama indikator wajib diisi.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
            exit;
        }

        $targetValue = null;
        $unit = null;

        if ($activityType === 'Kuantitatif') {
            if (!isset($_POST['target_value']) || $_POST['target_value'] === '' || empty(trim($_POST['unit'] ?? ''))) {
                AuthHelper::setFlash('error', 'Untuk indikator Kuantitatif, Target Angka dan Satuan wajib diisi.');
                header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
                exit;
            }
            $targetValue = (float)$_POST['target_value'];
            $unit = trim($_POST['unit']);
        } else {
            // Kualitatif
            if (empty($targetDescription) && !empty($description)) {
                $targetDescription = $description;
            }
            if (empty($targetDescription)) {
                AuthHelper::setFlash('error', 'Untuk indikator Kualitatif, Target Capaian Kualitatif wajib diisi.');
                header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
                exit;
            }
            $targetValue = (isset($_POST['target_value']) && $_POST['target_value'] !== '') ? (float)$_POST['target_value'] : null;
            $unit = !empty(trim($_POST['unit'] ?? '')) ? trim($_POST['unit']) : 'Deskriptif';
        }

        $indicatorModel = new Indicator();
        $indicatorModel->create($activityId, $indicatorName, $targetValue, $unit, $description, $activityType, $targetDescription);
        AuthHelper::setFlash('success', 'Indikator kinerja (' . $activityType . ') berhasil ditambahkan.');

        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
        exit;
    }

    public function editActivity(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $projectId = (int)($_POST['project_id'] ?? 0);
        $activityId = (int)($_POST['activity_id'] ?? 0);
        $activityName = trim($_POST['activity_name'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $activityType = trim($_POST['activity_type'] ?? 'Kuantitatif');
        $status = trim($_POST['status'] ?? 'Perencanaan');

        $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
        // Hitung reminder otomatis 10 hari sebelum kegiatan dimulai jika tidak diisi
        $reminderDate = !empty($startDate) ? date('Y-m-d', strtotime($startDate . ' -10 days')) : null;

        // Validasi jenis kegiatan
        if (!in_array($activityType, ['Kuantitatif', 'Kualitatif'])) {
            $activityType = 'Kuantitatif';
        }

        // Validasi status hanya menerima status yang didukung sistem saat ini
        $validStatuses = ['Perencanaan', 'Berjalan', 'Selesai'];
        if (!in_array($status, $validStatuses)) {
            $status = 'Perencanaan';
        }

        if ($activityId <= 0 || empty($activityName)) {
            AuthHelper::setFlash('error', 'Nama kegiatan wajib diisi.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
            exit;
        }

        $activityModel = new Activity();
        $existing = $activityModel->findById($activityId);
        if (!$existing) {
            AuthHelper::setFlash('error', 'Kegiatan tidak ditemukan.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
            exit;
        }

        // Simpan perubahan data kegiatan
        $activityModel->update($activityId, $activityName, $description, $location, $status, $activityType);

        // Perbarui data jadwal pada activity_timelines
        if ($startDate && $endDate) {
            $timelineModel = new ActivityTimeline();
            $timelineStatus = ($status === 'Selesai') ? 'Selesai' : 'Dalam Jadwal';
            $timelineModel->save($activityId, $startDate, $endDate, $reminderDate, $timelineStatus);
        }

        AuthHelper::setFlash('success', 'Rincian kegiatan berhasil diperbarui.');
        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
        exit;
    }

    public function editIndicator(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $projectId = (int)($_POST['project_id'] ?? 0);
        $activityId = (int)($_POST['activity_id'] ?? 0);
        $indicatorId = (int)($_POST['indicator_id'] ?? 0);
        $indicatorName = trim($_POST['indicator_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $targetDescription = trim($_POST['target_description'] ?? '');

        $indicatorModel = new Indicator();
        $existing = $indicatorModel->findById($indicatorId);
        if (!$existing) {
            AuthHelper::setFlash('error', 'Indikator tidak ditemukan.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
            exit;
        }

        $activityType = trim($_POST['activity_type'] ?? ($existing['activity_type'] ?? 'Kuantitatif'));
        if (!in_array($activityType, ['Kuantitatif', 'Kualitatif'])) {
            $activityType = 'Kuantitatif';
        }

        if ($indicatorId <= 0 || empty($indicatorName)) {
            AuthHelper::setFlash('error', 'Nama indikator wajib diisi.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
            exit;
        }

        // Pastikan indikator memang terdaftar di bawah kegiatan yang sesuai
        if ((int)$existing['activity_id'] !== $activityId) {
            AuthHelper::setFlash('error', 'Relasi indikator dan kegiatan tidak valid.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
            exit;
        }

        $targetValue = null;
        $unit = null;

        if ($activityType === 'Kuantitatif') {
            if (!isset($_POST['target_value']) || $_POST['target_value'] === '' || empty(trim($_POST['unit'] ?? ''))) {
                AuthHelper::setFlash('error', 'Untuk indikator Kuantitatif, Target Angka dan Satuan wajib diisi.');
                header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
                exit;
            }
            $targetValue = (float)$_POST['target_value'];
            $unit = trim($_POST['unit']);
        } else {
            // Kualitatif
            if (empty($targetDescription) && !empty($description)) {
                $targetDescription = $description;
            }
            if (empty($targetDescription)) {
                AuthHelper::setFlash('error', 'Untuk indikator Kualitatif, Target Capaian Kualitatif wajib diisi.');
                header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
                exit;
            }
            $targetValue = (isset($_POST['target_value']) && $_POST['target_value'] !== '') ? (float)$_POST['target_value'] : null;
            $unit = !empty(trim($_POST['unit'] ?? '')) ? trim($_POST['unit']) : 'Deskriptif';
        }

        $indicatorModel->update($indicatorId, $indicatorName, $targetValue, $unit, $description, $activityType, $targetDescription);

        AuthHelper::setFlash('success', 'Indikator KPI (' . $activityType . ') berhasil diperbarui.');
        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
        exit;
    }

    public function deleteIndicator(): void {
        AuthHelper::requireRole([2, 3]);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $projectId = (int)($_POST['project_id'] ?? 0);
        $activityId = (int)($_POST['activity_id'] ?? 0);
        $indicatorId = (int)($_POST['indicator_id'] ?? 0);

        $indicatorModel = new Indicator();
        $existing = $indicatorModel->findById($indicatorId);
        if (!$existing || (int)$existing['activity_id'] !== $activityId) {
            AuthHelper::setFlash('error', 'Indikator tidak ditemukan.');
        } elseif ($indicatorModel->delete($indicatorId)) {
            AuthHelper::setFlash('success', 'Indikator KPI berhasil dihapus.');
        } else {
            AuthHelper::setFlash('error', 'Gagal menghapus indikator.');
        }

        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
        exit;
    }

    public function updateActivityType(): void {
        AuthHelper::requireRole([2, 3]); // Hanya Staf MEL & Project Leader
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/projects');
            exit;
        }

        $projectId = (int)($_POST['project_id'] ?? 0);
        $activityId = (int)($_POST['activity_id'] ?? 0);
        $activityType = trim($_POST['activity_type'] ?? 'Kuantitatif');

        if (!in_array($activityType, ['Kuantitatif', 'Kualitatif'])) {
            $activityType = 'Kuantitatif';
        }

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') 
                  || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($activityId <= 0) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'ID Kegiatan tidak valid.']);
                exit;
            }
            AuthHelper::setFlash('error', 'ID Kegiatan tidak valid.');
            header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId);
            exit;
        }

        $activityModel = new Activity();
        $updated = $activityModel->updateActivityType($activityId, $activityType);

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => $updated,
                'activity_id' => $activityId,
                'activity_type' => $activityType,
                'message' => $updated ? 'Jenis kegiatan berhasil diperbarui menjadi ' . $activityType : 'Gagal memperbarui jenis kegiatan.'
            ]);
            exit;
        }

        if ($updated) {
            AuthHelper::setFlash('success', 'Jenis kegiatan berhasil diperbarui menjadi ' . $activityType . '.');
        } else {
            AuthHelper::setFlash('error', 'Gagal memperbarui jenis kegiatan.');
        }

        header('Location: ' . BASE_URL . '/projects/detail?id=' . $projectId . '#act-' . $activityId);
        exit;
    }

    public function delete(): void {
        AuthHelper::requireRole([2]); // Khusus Staf MEL
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $projectId = (int)($_POST['project_id'] ?? 0);
            if ($projectId > 0) {
                $projectModel = new Project();
                $project = $projectModel->findById($projectId);
                if ($project) {
                    $deleted = $projectModel->delete($projectId);
                    if ($deleted) {
                        AuthHelper::setFlash('success', 'Proyek "' . htmlspecialchars($project['project_name']) . '" berhasil dihapus.');
                    } else {
                        AuthHelper::setFlash('error', 'Gagal menghapus proyek.');
                    }
                } else {
                    AuthHelper::setFlash('error', 'Proyek tidak ditemukan.');
                }
            } else {
                AuthHelper::setFlash('error', 'ID Proyek tidak valid.');
            }
        }
        header('Location: ' . BASE_URL . '/projects');
        exit;
    }
}


