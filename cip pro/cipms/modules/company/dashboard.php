<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('company');

$pageTitle = 'Company Dashboard';
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-12">
                <div class="d-flex justify-content-between align-items-center mb-3">
                <h3>Company Dashboard</h3>
                <div class="btn-group">
                    <a href="opportunity_add.php" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Post Opportunity</a>
                    <a href="view_applications.php" class="btn btn-outline-secondary"><i class="fas fa-users me-2"></i>View Applicants</a>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <p>Welcome to your company dashboard. From here you can post and manage job and internship openings.</p>
                    <p>This is a minimal dashboard to enable company posting access. Use the navigation to manage your profile or view opportunities.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
