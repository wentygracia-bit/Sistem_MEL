<?php
$GLOBALS['app_start_time'] = microtime(true);
// Main Application Router & Bootstrap
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/helpers/AuthHelper.php';
require_once __DIR__ . '/helpers/ImageHelper.php';
require_once __DIR__ . '/helpers/FileHelper.php';

// Controllers
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/DashboardController.php';
require_once __DIR__ . '/controllers/ProjectController.php';
require_once __DIR__ . '/controllers/FieldUpdateController.php';
require_once __DIR__ . '/controllers/EvaluationController.php';
require_once __DIR__ . '/controllers/CorrectionController.php';
require_once __DIR__ . '/controllers/MELResultController.php';
require_once __DIR__ . '/controllers/NotificationController.php';
require_once __DIR__ . '/controllers/UserController.php';

// URI normalization
$requestUri = $_SERVER['REQUEST_URI'];
$basePath = BASE_URL;

if (!empty($basePath)) {
    while (strpos($requestUri, $basePath) === 0) {
        $requestUri = substr($requestUri, strlen($basePath));
    }
}
$path = $requestUri;

$path = strtok($path, '?');
$path = rtrim($path, '/');
if (empty($path)) {
    $path = '/';
}

// Router dispatch table
switch ($path) {
    case '/':
    case '/public-dashboard':
        (new DashboardController())->publicView();
        break;

    case '/login':
        $auth = new AuthController();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $auth->processLogin();
        } else {
            $auth->showLogin();
        }
        break;

    case '/logout':
        (new AuthController())->logout();
        break;

    case '/dashboard':
        (new DashboardController())->index();
        break;

    case '/projects':
        (new ProjectController())->index();
        break;

    case '/projects/detail':
        (new ProjectController())->detail();
        break;

    case '/projects/create':
        (new ProjectController())->create();
        break;

    case '/projects/delete':
        (new ProjectController())->delete();
        break;

    case '/projects/add-member':
        (new ProjectController())->addMember();
        break;

    case '/projects/edit-member':
        (new ProjectController())->editMember();
        break;

    case '/projects/remove-member':
        (new ProjectController())->removeMember();
        break;

    case '/projects/create-activity':
        (new ProjectController())->createActivity();
        break;

    case '/projects/add-indicator':
        (new ProjectController())->addIndicator();
        break;

    case '/projects/edit-activity':
        (new ProjectController())->editActivity();
        break;

    case '/projects/edit-indicator':
        (new ProjectController())->editIndicator();
        break;

    case '/projects/delete-indicator':
        (new ProjectController())->deleteIndicator();
        break;

    case '/projects/update-activity-type':
        (new ProjectController())->updateActivityType();
        break;

    case '/field-updates':
        (new FieldUpdateController())->index();
        break;

    case '/field-updates/detail':
        (new FieldUpdateController())->detail();
        break;

    case '/field-updates/evidence':
        (new FieldUpdateController())->serveEvidence();
        break;

    case '/field-updates/save-director-note':
        (new FieldUpdateController())->saveDirectorNote();
        break;

    case '/field-updates/submit':
        (new FieldUpdateController())->submit();
        break;

    case '/field-updates/publish':
        (new FieldUpdateController())->publish();
        break;

    case '/field-updates/edit':
        (new FieldUpdateController())->edit();
        break;

    case '/field-updates/delete':
        (new FieldUpdateController())->delete();
        break;

    case '/evaluations':
        (new EvaluationController())->index();
        break;

    case '/evaluations/submit':
        (new EvaluationController())->submit();
        break;

    case '/corrections':
        (new CorrectionController())->index();
        break;

    case '/corrections/detail':
        (new CorrectionController())->detail();
        break;

    case '/corrections/respond':
        (new CorrectionController())->respond();
        break;

    case '/mel-results':
        (new MELResultController())->index();
        break;

    case '/mel-results/detail':
        (new MELResultController())->detail();
        break;

    case '/mel-results/create':
        (new MELResultController())->create();
        break;

    case '/mel-results/resubmit':
        (new MELResultController())->resubmit();
        break;

    case '/mel-results/approve':
        (new MELResultController())->approve();
        break;

    case '/mel-results/delete':
        (new MELResultController())->delete();
        break;

    case '/mel-results/export-pdf':
        (new MELResultController())->exportPdf();
        break;

    case '/mel-results/export-excel':
        (new MELResultController())->exportExcel();
        break;

    case '/notifications':
        (new NotificationController())->index();
        break;

    case '/notifications/read':
        (new NotificationController())->markAsRead();
        break;

    case '/users':
        (new UserController())->index();
        break;

    case '/users/create':
        (new UserController())->create();
        break;

    case '/users/edit':
        (new UserController())->edit();
        break;

    case '/users/reset-password':
        (new UserController())->resetPassword();
        break;

    case '/users/delete':
        (new UserController())->delete();
        break;

    default:
        http_response_code(404);
        echo "<h2 style='font-family:sans-serif; text-align:center; margin-top:50px;'>404 - Halaman Tidak Ditemukan</h2>";
        echo "<p style='text-align:center;'><a href='" . BASE_URL . "/dashboard'>Kembali ke Dashboard</a></p>";
        break;
}

