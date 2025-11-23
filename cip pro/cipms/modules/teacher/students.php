<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('teacher');

$search = $_GET['search'] ?? '';
$department = $_GET['department'] ?? '';
$year = $_GET['year'] ?? '';
$internship_status = $_GET['internship_status'] ?? '';
$company = $_GET['company'] ?? '';

// Build query
$sql = "SELECT s.*, u.email, u.username,
               (SELECT COUNT(*) FROM internships i WHERE i.student_id = s.id) as internship_count,
               (SELECT COUNT(*) FROM internships i WHERE i.student_id = s.id AND i.status = 'ongoing') as ongoing_count,
               (SELECT COUNT(*) FROM internships i WHERE i.student_id = s.id AND i.status = 'completed') as completed_count
        FROM students s
        JOIN users u ON s.user_id = u.id
        WHERE 1=1";
        
$params = [];
$types = '';

if (!empty($search)) {
    $sql .= " AND (s.first_name LIKE ? OR s.last_name LIKE ? OR s.enrollment_no LIKE ? OR u.email LIKE ?)";
    $search_term = "%$search%";
    $params[] = &$search_term;
    $params[] = &$search_term;
    $params[] = &$search_term;
    $params[] = &$search_term;
    $types .= 'ssss';
}

if (!empty($department)) {
    $sql .= " AND s.department = ?";
    $params[] = &$department;
    $types .= 's';
}

if (!empty($year)) {
    // Convert year to semester range (assuming 4-year course)
    $semester = ($year - 1) * 2 + 1;
    $sql .= " AND s.semester >= ? AND s.semester <= ?";
    $params[] = &$semester;
    $next_sem = $semester + 1;
    $params[] = &$next_sem;
    $types .= 'ii';
}

$sql .= " ORDER BY s.first_name, s.last_name";

$stmt = $conn->prepare($sql);
if (!empty($types) && !empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$students = $result->fetch_all(MYSQLI_ASSOC);

// Filter by internship status if specified
if (!empty($internship_status)) {
    $filtered_students = [];
    foreach ($students as $student) {
        if ($internship_status === 'with' && $student['internship_count'] > 0) {
            $filtered_students[] = $student;
        } elseif ($internship_status === 'without' && $student['internship_count'] == 0) {
            $filtered_students[] = $student;
        } elseif ($internship_status === 'ongoing' && $student['ongoing_count'] > 0) {
            $filtered_students[] = $student;
        } elseif ($internship_status === 'completed' && $student['completed_count'] > 0) {
            $filtered_students[] = $student;
        }
    }
    $students = $filtered_students;
}

// Filter by company if specified
if (!empty($company)) {
    $filtered_students = [];
    foreach ($students as $student) {
        $sql_company = "SELECT COUNT(*) as count FROM internships WHERE student_id = ? AND company_name LIKE ?";
        $stmt_company = $conn->prepare($sql_company);
        $company_term = "%$company%";
        $student_id = $student['id'];
        $stmt_company->bind_param("is", $student_id, $company_term);
        $stmt_company->execute();
        $result_company = $stmt_company->get_result();
        $row = $result_company->fetch_assoc();
        if ($row['count'] > 0) {
            $filtered_students[] = $student;
        }
        $stmt_company->close();
    }
    $students = $filtered_students;
}

// Get unique departments and companies for filters
$departments = [];
$dept_result = $conn->query("SELECT DISTINCT department FROM students WHERE department IS NOT NULL ORDER BY department");
while ($row = $dept_result->fetch_assoc()) {
    $departments[] = $row['department'];
}

$companies = [];
$comp_result = $conn->query("SELECT DISTINCT company_name FROM internships WHERE company_name IS NOT NULL ORDER BY company_name");
while ($row = $comp_result->fetch_assoc()) {
    $companies[] = $row['company_name'];
}

$pageTitle = "View Students";
include '../../includes/header.php';
?>

<div class="container-fluid py-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Search & Filter Students</h6>
                </div>
                <div class="card-body">
                    <form method="get" action="" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Search</label>
                            <input type="text" class="form-control" name="search" 
                                   value="<?php echo htmlspecialchars($search); ?>" 
                                   placeholder="Name, Enrollment, Email">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Department</label>
                            <select class="form-select" name="department">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo htmlspecialchars($dept); ?>" 
                                            <?php echo $department === $dept ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Year</label>
                            <select class="form-select" name="year">
                                <option value="">All Years</option>
                                <option value="1" <?php echo $year === '1' ? 'selected' : ''; ?>>1st Year</option>
                                <option value="2" <?php echo $year === '2' ? 'selected' : ''; ?>>2nd Year</option>
                                <option value="3" <?php echo $year === '3' ? 'selected' : ''; ?>>3rd Year</option>
                                <option value="4" <?php echo $year === '4' ? 'selected' : ''; ?>>4th Year</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Internship Status</label>
                            <select class="form-select" name="internship_status">
                                <option value="">All</option>
                                <option value="with" <?php echo $internship_status === 'with' ? 'selected' : ''; ?>>With Internship</option>
                                <option value="without" <?php echo $internship_status === 'without' ? 'selected' : ''; ?>>Without Internship</option>
                                <option value="ongoing" <?php echo $internship_status === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                                <option value="completed" <?php echo $internship_status === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Company</label>
                            <select class="form-select" name="company">
                                <option value="">All Companies</option>
                                <?php foreach ($companies as $comp): ?>
                                    <option value="<?php echo htmlspecialchars($comp); ?>" 
                                            <?php echo $company === $comp ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($comp); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label">&nbsp;</label>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> Filter
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        Students (<?php echo count($students); ?>)
                    </h6>
                </div>
                <div class="card-body">
                    <?php if (empty($students)): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-users fa-3x text-muted mb-3"></i>
                            <p class="mb-0">No students found matching your criteria.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Enrollment</th>
                                        <th>Department</th>
                                        <th>Semester</th>
                                        <th>Email</th>
                                        <th>Contact</th>
                                        <th>Internships</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $student): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                            <td><?php echo htmlspecialchars($student['enrollment_no']); ?></td>
                                            <td><?php echo htmlspecialchars($student['department']); ?></td>
                                            <td><?php echo $student['semester']; ?></td>
                                            <td><?php echo htmlspecialchars($student['email']); ?></td>
                                            <td><?php echo htmlspecialchars($student['contact_no'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="badge bg-info">Total: <?php echo $student['internship_count']; ?></span>
                                                <?php if ($student['ongoing_count'] > 0): ?>
                                                    <span class="badge bg-primary">Ongoing: <?php echo $student['ongoing_count']; ?></span>
                                                <?php endif; ?>
                                                <?php if ($student['completed_count'] > 0): ?>
                                                    <span class="badge bg-success">Completed: <?php echo $student['completed_count']; ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="<?php echo $base_url; ?>/modules/teacher/student_view.php?id=<?php echo $student['id']; ?>" 
                                                   class="btn btn-sm btn-primary">
                                                    <i class="fas fa-eye me-1"></i>View
                                                </a>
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

