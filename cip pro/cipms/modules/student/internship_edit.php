<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$user_id = $_SESSION['user_id'];
$internship_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$success = '';
$error = '';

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

// Get internship details
$internship = null;
if ($internship_id > 0 && $student_id) {
    $sql = "SELECT * FROM internships WHERE id = ? AND student_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $internship_id, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $internship = $result->fetch_assoc();
    } else {
        $error = 'Internship not found or you do not have permission to edit it.';
    }
    $stmt->close();
} else {
    $error = 'Invalid internship ID.';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_internship'])) {
    $company_name = trim($_POST['company_name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $internship_type = $_POST['internship_type'] ?? 'Onsite';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $stipend = trim($_POST['stipend'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'ongoing';
    
    if (empty($company_name) || empty($position) || empty($start_date)) {
        $error = 'Company name, position, and start date are required.';
    } elseif ($internship && $student_id) {
        $sql = "UPDATE internships SET company_name = ?, position = ?, internship_type = ?, 
                start_date = ?, end_date = ?, stipend = ?, description = ?, status = ? 
                WHERE id = ? AND student_id = ?";
        $stmt = $conn->prepare($sql);
        $end_date = !empty($end_date) ? $end_date : null;
        $stipend = !empty($stipend) ? $stipend : null;
        $stmt->bind_param("ssssssssii", $company_name, $position, $internship_type, $start_date, 
                         $end_date, $stipend, $description, $status, $internship_id, $student_id);
        
        if ($stmt->execute()) {
            $success = 'Internship updated successfully!';
            // Refresh internship data
            $sql = "SELECT * FROM internships WHERE id = ? AND student_id = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $internship_id, $student_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $internship = $result->fetch_assoc();
        } else {
            $error = 'Failed to update internship. Please try again.';
        }
        $stmt->close();
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_internship'])) {
    if ($internship && $student_id) {
        $sql = "DELETE FROM internships WHERE id = ? AND student_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $internship_id, $student_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Internship deleted successfully!';
            header("Location: " . $base_url . "/modules/student/dashboard.php");
            exit();
        } else {
            $error = 'Failed to delete internship. Please try again.';
        }
        $stmt->close();
    }
}

if (!$internship && !$error) {
    $error = 'Internship not found.';
}

$pageTitle = "Edit Internship";
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card shadow">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h4 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Internship</h4>
                    <form method="post" action="" onsubmit="return confirm('Are you sure you want to delete this internship?');" class="d-inline">
                        <input type="hidden" name="delete_internship" value="1">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="fas fa-trash me-1"></i>Delete
                        </button>
                    </form>
                </div>
                <div class="card-body">
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            <?php echo htmlspecialchars($success); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show">
                            <?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($internship): ?>
                    <form method="post" action="">
                        <input type="hidden" name="update_internship" value="1">
                        
                        <div class="mb-3">
                            <label for="company_name" class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="company_name" name="company_name" 
                                   value="<?php echo htmlspecialchars($internship['company_name']); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="position" class="form-label">Position/Role <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="position" name="position" 
                                   value="<?php echo htmlspecialchars($internship['position']); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="internship_type" class="form-label">Internship Type</label>
                            <select class="form-select" id="internship_type" name="internship_type">
                                <option value="Onsite" <?php echo ($internship['internship_type'] === 'Onsite') ? 'selected' : ''; ?>>Onsite</option>
                                <option value="Remote" <?php echo ($internship['internship_type'] === 'Remote') ? 'selected' : ''; ?>>Remote</option>
                                <option value="Hybrid" <?php echo ($internship['internship_type'] === 'Hybrid') ? 'selected' : ''; ?>>Hybrid</option>
                            </select>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label">Start Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?php echo htmlspecialchars($internship['start_date']); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?php echo htmlspecialchars($internship['end_date'] ?? ''); ?>">
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="stipend" class="form-label">Stipend (Optional)</label>
                            <input type="text" class="form-control" id="stipend" name="stipend" 
                                   value="<?php echo htmlspecialchars($internship['stipend'] ?? ''); ?>" 
                                   placeholder="e.g., ₹10,000/month">
                        </div>
                        
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="ongoing" <?php echo ($internship['status'] === 'ongoing') ? 'selected' : ''; ?>>Ongoing</option>
                                <option value="completed" <?php echo ($internship['status'] === 'completed') ? 'selected' : ''; ?>>Completed</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4"><?php echo htmlspecialchars($internship['description'] ?? ''); ?></textarea>
                        </div>
                        
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="<?php echo $base_url; ?>/modules/student/dashboard.php" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Update Internship
                            </button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
