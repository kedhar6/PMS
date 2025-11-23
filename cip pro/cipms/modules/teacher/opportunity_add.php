<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitize($_POST['title'] ?? '');
    $company_name = sanitize($_POST['company_name'] ?? '');
    $type = sanitize($_POST['type'] ?? 'internship');
    $location = sanitize($_POST['location'] ?? '');
    $stipend_salary = sanitize($_POST['stipend_salary'] ?? null);
    $application_deadline = $_POST['application_deadline'] ?? null;
    $description = sanitize($_POST['description'] ?? '');
    $requirements = sanitize($_POST['requirements'] ?? '');

    if (empty($title) || empty($company_name) || empty($application_deadline)) {
        $error = 'Title, company name and application deadline are required.';
    } else {
        // Auto-approve teacher postings so students can see them immediately
        $sql = "INSERT INTO opportunities (title, company_name, description, requirements, location, `type`, stipend_salary, application_deadline, status, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssssi", $title, $company_name, $description, $requirements, $location, $type, $stipend_salary, $application_deadline, $teacher_id);

        if ($stmt->execute()) {
            $success = 'Opportunity posted successfully and is pending approval.';
            $_POST = [];
        } else {
            $error = 'Failed to post opportunity. Please try again.';
        }
        $stmt->close();
    }
}

$pageTitle = "Post Opportunity";
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-plus me-2"></i>Post New Opportunity</h4>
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
                            <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="title" name="title" required
                                   value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>">
                        </div>

                        <div class="mb-3">
                            <label for="company_name" class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="company_name" name="company_name" required
                                   value="<?php echo isset($_POST['company_name']) ? htmlspecialchars($_POST['company_name']) : ''; ?>">
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="type" class="form-label">Type</label>
                                <select class="form-select" id="type" name="type">
                                    <option value="internship" <?php echo (isset($_POST['type']) && $_POST['type'] === 'internship') ? 'selected' : ''; ?>>Internship</option>
                                    <option value="job" <?php echo (isset($_POST['type']) && $_POST['type'] === 'job') ? 'selected' : ''; ?>>Job</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="location" class="form-label">Location</label>
                                <input type="text" class="form-control" id="location" name="location"
                                       value="<?php echo isset($_POST['location']) ? htmlspecialchars($_POST['location']) : ''; ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="stipend_salary" class="form-label">Stipend / Salary (Optional)</label>
                            <input type="text" class="form-control" id="stipend_salary" name="stipend_salary"
                                   value="<?php echo isset($_POST['stipend_salary']) ? htmlspecialchars($_POST['stipend_salary']) : ''; ?>"
                                   placeholder="e.g., ₹10,000/month or $500/month">
                        </div>

                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="application_deadline" class="form-label">Application Deadline <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="application_deadline" name="application_deadline" required
                                       value="<?php echo isset($_POST['application_deadline']) ? htmlspecialchars($_POST['application_deadline']) : ''; ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="" class="form-label">&nbsp;</label>
                                <div>
                                    <a href="<?php echo $base_url; ?>/modules/teacher/dashboard.php" class="btn btn-secondary">Cancel</a>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="requirements" class="form-label">Requirements</label>
                            <textarea class="form-control" id="requirements" name="requirements" rows="4"><?php echo isset($_POST['requirements']) ? htmlspecialchars($_POST['requirements']) : ''; ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="6"><?php echo isset($_POST['description']) ? htmlspecialchars($_POST['description']) : ''; ?></textarea>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Post Opportunity
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
