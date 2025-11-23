<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$teacher_id = $_SESSION['user_id'];
$success = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_announcement'])) {
    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    
    if (empty($title) || empty($message)) {
        $error = 'Title and message are required.';
    } else {
        $sql = "INSERT INTO announcements (title, message, posted_by) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $title, $message, $teacher_id);
        
        if ($stmt->execute()) {
            $success = 'Announcement posted successfully!';
            $_POST = []; // Clear form
        } else {
            $error = 'Failed to post announcement. Please try again.';
        }
        $stmt->close();
    }
}

// Get all announcements
$announcements = [];
$sql = "SELECT a.*, u.username as posted_by_name 
        FROM announcements a 
        JOIN users u ON a.posted_by = u.id 
        ORDER BY a.created_at DESC";
$result = $conn->query($sql);
if ($result) {
    $announcements = $result->fetch_all(MYSQLI_ASSOC);
}

$pageTitle = "Announcements";
include '../../includes/header.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card shadow mb-4">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0"><i class="fas fa-bullhorn me-2"></i>Create Announcement</h4>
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
                        <input type="hidden" name="create_announcement" value="1">
                        
                        <div class="mb-3">
                            <label for="title" class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="title" name="title" 
                                   value="<?php echo isset($_POST['title']) ? htmlspecialchars($_POST['title']) : ''; ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="message" class="form-label">Message <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="message" name="message" rows="5" required><?php echo isset($_POST['message']) ? htmlspecialchars($_POST['message']) : ''; ?></textarea>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane me-2"></i>Post Announcement
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <div class="card shadow">
                <div class="card-header">
                    <h5 class="mb-0">All Announcements (<?php echo count($announcements); ?>)</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($announcements)): ?>
                        <p class="text-muted">No announcements yet.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach ($announcements as $announcement): ?>
                                <div class="list-group-item">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($announcement['title']); ?></h6>
                                    <p class="mb-1"><?php echo nl2br(htmlspecialchars($announcement['message'])); ?></p>
                                    <small class="text-muted">
                                        Posted by <?php echo htmlspecialchars($announcement['posted_by_name']); ?> 
                                        on <?php echo date('M d, Y h:i A', strtotime($announcement['created_at'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

