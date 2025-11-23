<?php
require_once '../../includes/config.php';
requireLogin();
requireRole('student');

// Redirect to profile page where resume can be managed
header("Location: " . $base_url . "/profile.php#resume");
exit();
?>

