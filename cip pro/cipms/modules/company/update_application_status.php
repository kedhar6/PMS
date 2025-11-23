<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('company');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit();
}

$application_id = isset($_POST['application_id']) ? (int)$_POST['application_id'] : 0;
$new_status = isset($_POST['status']) ? trim($_POST['status']) : '';
$company_user_id = $_SESSION['user_id'];

$allowed_statuses = ['accepted', 'rejected', 'shortlisted', 'interview', 'withdrawn'];
if (!in_array($new_status, $allowed_statuses)) {
    $_SESSION['error'] = 'Invalid status.';
    header('Location: view_applications.php');
    exit();
}

// Verify that the application belongs to an opportunity owned by this company
$sql = "SELECT a.id, a.opportunity_id, o.posted_by FROM applications a JOIN opportunities o ON a.opportunity_id = o.id WHERE a.id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $application_id);
$stmt->execute();
$result = $stmt->get_result();
$app = $result->fetch_assoc();

if (!$app) {
    $_SESSION['error'] = 'Application not found.';
    header('Location: view_applications.php');
    exit();
}

if ($app['posted_by'] != $company_user_id) {
    $_SESSION['error'] = 'You do not have permission to update this application.';
    header('Location: view_applications.php');
    exit();
}

// Update application status
$updateSql = "UPDATE applications SET status = ?, updated_by = ? WHERE id = ?";
$updateStmt = $conn->prepare($updateSql);
$updateStmt->bind_param('sii', $new_status, $company_user_id, $application_id);
if ($updateStmt->execute()) {
    $_SESSION['success'] = 'Application status updated.';
} else {
    $_SESSION['error'] = 'Failed to update status.';
}

header('Location: view_applications.php');
exit();
?>