<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('company');

$company_user_id = $_SESSION['user_id'];

// Fetch applications for opportunities posted by this company
$sql = "SELECT a.id as application_id, a.opportunity_id, a.student_id, a.status as application_status, a.cover_letter, a.applied_at,
               s.first_name, s.last_name, s.enrollment_no, s.department, s.resume_path, u.email as student_email,
               o.title as opportunity_title, o.company_name
        FROM applications a
        JOIN opportunities o ON a.opportunity_id = o.id
        JOIN students s ON a.student_id = s.user_id
        JOIN users u ON s.user_id = u.id
        WHERE o.posted_by = ?
        ORDER BY a.applied_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $company_user_id);
$stmt->execute();
$result = $stmt->get_result();
$applications = $result->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'View Applicants';
include '../../includes/header.php';
?>

<div class="container py-4">
    <div class="row">
        <div class="col-lg-12">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3>Applicants for Your Opportunities</h3>
                <a href="opportunity_add.php" class="btn btn-primary"><i class="fas fa-plus me-2"></i>Post Opportunity</a>
            </div>

            <?php if (empty($applications)): ?>
                <div class="card mb-4">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-user-friends fa-3x text-muted mb-3"></i>
                        <h5 class="text-muted">No applicants yet</h5>
                        <p class="text-muted">Once students apply, you'll see them listed here.</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($applications as $app): ?>
                    <div class="card mb-3 shadow-sm">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h5 class="mb-1"><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></h5>
                                    <small class="text-muted"><?php echo htmlspecialchars($app['enrollment_no']); ?> • <?php echo htmlspecialchars($app['department']); ?></small>
                                    <div class="mt-2"><strong>Opportunity:</strong> <?php echo htmlspecialchars($app['opportunity_title']); ?></div>
                                    <div class="mt-2"><strong>Applied:</strong> <?php echo date('M d, Y H:i', strtotime($app['applied_at'])); ?></div>
                                </div>
                                <div class="text-end">
                                    <div class="mb-2"><strong>Status:</strong> <span class="badge bg-secondary"><?php echo htmlspecialchars(ucfirst($app['application_status'])); ?></span></div>

                                    <div class="btn-group">
                                        <?php if ($app['application_status'] !== 'accepted'): ?>
                                            <form method="post" action="update_application_status.php" style="display:inline-block;">
                                                <input type="hidden" name="application_id" value="<?php echo $app['application_id']; ?>">
                                                <input type="hidden" name="status" value="accepted">
                                                <button type="submit" class="btn btn-sm btn-success">Accept</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($app['application_status'] !== 'rejected'): ?>
                                            <form method="post" action="update_application_status.php" style="display:inline-block; margin-left:6px;">
                                                <input type="hidden" name="application_id" value="<?php echo $app['application_id']; ?>">
                                                <input type="hidden" name="status" value="rejected">
                                                <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                            </form>
                                        <?php endif; ?>

                                        <a href="mailto:<?php echo htmlspecialchars($app['student_email']); ?>" class="btn btn-sm btn-outline-primary ms-2">Message</a>
                                    </div>

                                    <?php if (!empty($app['resume_path'])): ?>
                                        <div class="mt-3">
                                            <a href="<?php echo $base_url . '/' . ltrim($app['resume_path'], '/'); ?>" target="_blank" class="btn btn-sm btn-outline-secondary">View Resume</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
