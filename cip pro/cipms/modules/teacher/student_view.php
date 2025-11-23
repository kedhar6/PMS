<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$student_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Get student details
$student = [];
$sql = "SELECT s.*, u.email, u.username 
        FROM students s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $student = $result->fetch_assoc();
} else {
    $_SESSION['error'] = 'Student not found.';
    header("Location: " . $base_url . "/modules/teacher/students.php");
    exit();
}
$stmt->close();

// Get student internships
$internships = [];
$sql = "SELECT * FROM internships WHERE student_id = ? ORDER BY start_date DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();
$internships = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = "Student Profile";
include '../../includes/header.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Student Profile</h6>
                    <a href="<?php echo $base_url; ?>/modules/teacher/students.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-arrow-left me-1"></i>Back to Students
                    </a>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h5><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></h5>
                            <p class="text-muted mb-3">
                                <i class="fas fa-id-card me-2"></i><?php echo htmlspecialchars($student['enrollment_no']); ?><br>
                                <i class="fas fa-university me-2"></i><?php echo htmlspecialchars($student['department']); ?>, Semester <?php echo $student['semester']; ?><br>
                                <i class="fas fa-envelope me-2"></i><?php echo htmlspecialchars($student['email']); ?><br>
                                <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($student['contact_no'] ?? 'N/A'); ?>
                            </p>
                        </div>
                        <div class="col-md-6">
                            <?php if (!empty($student['skills'])): ?>
                                <h6>Skills</h6>
                                <p><?php echo htmlspecialchars($student['skills']); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($student['resume_path']) && file_exists($student['resume_path'])): ?>
                                <a href="<?php echo $base_url . '/' . htmlspecialchars($student['resume_path']); ?>" 
                                   target="_blank" class="btn btn-sm btn-primary">
                                    <i class="fas fa-file-pdf me-1"></i>View Resume
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Internships (<?php echo count($internships); ?>)</h6>
                </div>
                <div class="card-body">
                    <?php if (empty($internships)): ?>
                        <p class="text-muted">No internships added yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead>
                                    <tr>
                                        <th>Company</th>
                                        <th>Position</th>
                                        <th>Type</th>
                                        <th>Duration</th>
                                        <th>Stipend</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($internships as $internship): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($internship['company_name']); ?></td>
                                            <td><?php echo htmlspecialchars($internship['position']); ?></td>
                                            <td><?php echo ucfirst($internship['internship_type'] ?? 'Onsite'); ?></td>
                                            <td>
                                                <?php echo date('M Y', strtotime($internship['start_date'])); ?> - 
                                                <?php echo $internship['status'] === 'ongoing' ? 'Present' : date('M Y', strtotime($internship['end_date'])); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($internship['stipend'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $internship['status'] === 'completed' ? 'success' : 'primary'; ?>">
                                                    <?php echo ucfirst($internship['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

