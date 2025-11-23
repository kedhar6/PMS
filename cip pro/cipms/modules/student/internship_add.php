<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

$user_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Get student ID (not user_id)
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    } elseif ($student_id) {
        $sql = "INSERT INTO internships (student_id, company_name, position, internship_type, start_date, end_date, stipend, description, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $end_date = !empty($end_date) ? $end_date : null;
        $stipend = !empty($stipend) ? $stipend : null;
        $stmt->bind_param("issssssss", $student_id, $company_name, $position, $internship_type, $start_date, $end_date, $stipend, $description, $status);
        
        if ($stmt->execute()) {
            $success = 'Internship added successfully!';
            // Clear form
            $_POST = [];
        } else {
            $error = 'Failed to add internship. Please try again.';
        }
        $stmt->close();
    } else {
        $error = 'Student profile not found. Please complete your profile first.';
    }
}

$pageTitle = "Add Internship";
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-plus me-2"></i>Add Your Internship</h4>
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
                    
                    <form method="post" action="">
                        <div class="mb-3">
                            <label for="company_name" class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="company_name" name="company_name" 
                                   value="<?php echo isset($_POST['company_name']) ? htmlspecialchars($_POST['company_name']) : ''; ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="position" class="form-label">Position/Role <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="position" name="position" 
                                   value="<?php echo isset($_POST['position']) ? htmlspecialchars($_POST['position']) : ''; ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="internship_type" class="form-label">Internship Type</label>
                            <select class="form-select" id="internship_type" name="internship_type">
                                <option value="Onsite" <?php echo (isset($_POST['internship_type']) && $_POST['internship_type'] === 'Onsite') ? 'selected' : 'selected'; ?>>Onsite</option>
                                <option value="Remote" <?php echo (isset($_POST['internship_type']) && $_POST['internship_type'] === 'Remote') ? 'selected' : ''; ?>>Remote</option>
                                <option value="Hybrid" <?php echo (isset($_POST['internship_type']) && $_POST['internship_type'] === 'Hybrid') ? 'selected' : ''; ?>>Hybrid</option>
                            </select>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="start_date" class="form-label">Start Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?php echo isset($_POST['start_date']) ? htmlspecialchars($_POST['start_date']) : ''; ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?php echo isset($_POST['end_date']) ? htmlspecialchars($_POST['end_date']) : ''; ?>">
                                <small class="text-muted">Leave blank if ongoing</small>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="stipend" class="form-label">Stipend (Optional)</label>
                            <input type="text" class="form-control" id="stipend" name="stipend" 
                                   value="<?php echo isset($_POST['stipend']) ? htmlspecialchars($_POST['stipend']) : ''; ?>" 
                                   placeholder="e.g., ₹10,000/month or $500/month">
                        </div>
                        
                        <div class="mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="ongoing" <?php echo (isset($_POST['status']) && $_POST['status'] === 'ongoing') ? 'selected' : ''; ?>>Ongoing</option>
                                <option value="completed" <?php echo (isset($_POST['status']) && $_POST['status'] === 'completed') ? 'selected' : ''; ?>>Completed</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="4" 
                                      placeholder="Brief description of your internship experience..."><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
                        </div>
                        
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="<?php echo $base_url; ?>/modules/student/dashboard.php" class="btn btn-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Add Internship
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

