<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$user_id = $_SESSION['user_id'];
$internship_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Get student ID
$student_id = null;
$sql = "SELECT id FROM students WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $student = $result->fetch_assoc();
    $student_id = $student['id'];
}
$stmt->close();

if ($internship_id > 0 && $student_id) {
    // Delete internship
    $sql = "DELETE FROM internships WHERE id = ? AND student_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $internship_id, $student_id);
    
    if ($stmt->execute()) {
        $_SESSION['success'] = 'Internship deleted successfully!';
    } else {
        $_SESSION['error'] = 'Failed to delete internship.';
    }
    $stmt->close();
} else {
    $_SESSION['error'] = 'Invalid internship ID or permission denied.';
}

header("Location: " . $base_url . "/modules/student/dashboard.php");
exit();
?>

