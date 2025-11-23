<?php
// Compatibility route: legacy path used elsewhere. Include the canonical view-opportunity.
require_once '../../includes/config.php';

// Simple pass-through to existing view-opportunity.php using id param
if (!isset($_GET['id'])) {
    header('Location: opportunities.php');
    exit();
}

// Ensure logged in student accesses it (reuse view-opportunity's permissions)
header('Location: view-opportunity.php?id=' . intval($_GET['id']));
exit();
?>
