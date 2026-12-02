<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? 'iwm_admin';
$currentUser = htmlspecialchars((string) ($_SESSION['username'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$currentRole = current_user_role();
$currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet" />
  <link href="assets/css/style.css" rel="stylesheet" />
</head>
<body class="bg-light d-flex flex-column min-vh-100">
  <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
      <a class="navbar-brand" href="<?= $currentRole === 'super' ? 'home.php' : 'inquiry.php' ?>">iwm_admin</a>
      <?php if (!empty($_SESSION['user_id'])): ?>
        <div class="navbar-nav me-auto flex-row gap-3">
          <?php if ($currentRole === 'super'): ?>
            <a class="nav-link <?= $currentScript === 'home.php' ? 'active fw-semibold' : '' ?>" href="home.php">Home</a>
          <?php endif; ?>
          <a class="nav-link <?= $currentScript === 'inquiry.php' ? 'active fw-semibold' : '' ?>" href="inquiry.php">Inquiry</a>
        </div>
        <div class="d-flex align-items-center gap-3">
          <span class="text-light small">
            Signed in as <strong><?= $currentUser ?></strong>
            <span class="badge <?= $currentRole === 'super' ? 'bg-primary' : 'bg-secondary' ?> ms-1">
              <?= htmlspecialchars(strtoupper($currentRole), ENT_QUOTES, 'UTF-8') ?>
            </span>
          </span>
          <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        </div>
      <?php endif; ?>
    </div>
  </nav>
  <main class="container py-4 flex-grow-1">
