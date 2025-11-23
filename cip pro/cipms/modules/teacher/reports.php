<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];

// Totals
$totals = [];
$stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM opportunities WHERE posted_by = ?");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$totals['total_opportunities'] = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM applications a JOIN opportunities o ON a.opportunity_id = o.id WHERE o.posted_by = ?");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$totals['total_applications'] = $stmt->get_result()->fetch_assoc()['cnt'];
$stmt->close();

$totals['avg_applications'] = $totals['total_opportunities'] > 0 ? round($totals['total_applications'] / $totals['total_opportunities'], 2) : 0;

// Top opportunities by application count
$sql = "SELECT o.id, o.title, o.company_name, o.application_deadline, COUNT(a.id) as app_count
        FROM opportunities o
        LEFT JOIN applications a ON a.opportunity_id = o.id
        WHERE o.posted_by = ?
        GROUP BY o.id
        ORDER BY app_count DESC, o.created_at DESC
        LIMIT 10";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$topOpps = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = "Reports";
include '../../includes/header.php';
?>

<div class="container py-4">
    <h3 class="mb-4">Reports</h3>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-body">
                    <h6 class="text-muted">Total Opportunities</h6>
                    <h3><?php echo $totals['total_opportunities']; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-body">
                    <h6 class="text-muted">Total Applications</h6>
                    <h3><?php echo $totals['total_applications']; ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-body">
                    <h6 class="text-muted">Avg Applications / Opportunity</h6>
                    <h3><?php echo $totals['avg_applications']; ?></h3>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header">
            <h6 class="mb-0">Top Opportunities by Applications</h6>
        </div>
        <div class="card-body">
            <?php if (count($topOpps) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Company</th>
                                <th>Deadline</th>
                                <th>Applications</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topOpps as $opp): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($opp['title']); ?></td>
                                    <td><?php echo htmlspecialchars($opp['company_name']); ?></td>
                                    <td><?php echo htmlspecialchars($opp['application_deadline']); ?></td>
                                    <td><?php echo $opp['app_count']; ?></td>
                                    <td>
                                        <a href="opportunity_view.php?id=<?php echo $opp['id']; ?>" class="btn btn-sm btn-info">View</a>
                                        <a href="opportunity_edit.php?id=<?php echo $opp['id']; ?>" class="btn btn-sm btn-secondary">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-4">
                    <i class="fas fa-chart-bar fa-3x text-muted mb-3"></i>
                    <p class="mb-0">No opportunities found. Post an opportunity to see reports.</p>
                    <a href="opportunity_add.php" class="btn btn-primary mt-2">Post Opportunity</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="text-end">
        <a href="<?php echo $base_url; ?>/modules/teacher/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
