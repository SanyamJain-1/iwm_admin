<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'iwm_admin';
$extraCss = (isset($extraCss) && is_array($extraCss)) ? $extraCss : [];
$currentPage = basename((string) ($_SERVER['PHP_SELF'] ?? 'home.php'));
$headerUser = htmlspecialchars((string) ($_SESSION['username'] ?? 'Admin'), ENT_QUOTES, 'UTF-8');
$headerRole = htmlspecialchars((string) ($_SESSION['role'] ?? 'support'), ENT_QUOTES, 'UTF-8');
$isSuper = function_exists('is_super_user') ? is_super_user() : (($_SESSION['role'] ?? '') === 'super');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars((string) (function_exists('get_csrf_token') ? get_csrf_token() : ($_SESSION['csrf_token'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars((string) $pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <script>
    (function () {
      function getSystemTheme() {
        return (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
          ? 'dark'
          : 'light';
      }

      function applyTheme(mode) {
        var theme = (mode === 'dark') ? 'dark' : 'light';
        document.documentElement.setAttribute('data-theme', theme);
        document.documentElement.setAttribute('data-bs-theme', theme);
        document.documentElement.style.colorScheme = theme;
      }

      try {
        var saved = localStorage.getItem('iwm_theme');
        var initial = (saved === 'light' || saved === 'dark') ? saved : getSystemTheme();
        applyTheme(initial);
      } catch (e) {
        applyTheme('light');
      }
    })();
  </script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="assets/css/style.css?v=4" rel="stylesheet">
  <?php foreach ($extraCss as $cssHref): ?>
    <link href="<?= htmlspecialchars((string) $cssHref, ENT_QUOTES, 'UTF-8') ?>" rel="stylesheet">
  <?php endforeach; ?>
  <style>
    html,
    body {
      margin: 0 !important;
      padding: 0 !important;
    }

    .navbar {
      margin-top: 0 !important;
      margin-bottom: 1.5rem;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.12);
    }
  </style>
</head>
<body>
  <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container-fluid px-3 px-md-4">
      <a class="navbar-brand fw-semibold" href="home.php">IWM Admin</a>
      <button
        class="navbar-toggler"
        type="button"
        data-bs-toggle="collapse"
        data-bs-target="#iwmNavbar"
        aria-controls="iwmNavbar"
        aria-expanded="false"
        aria-label="Toggle navigation"
      >
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="iwmNavbar">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'home.php' ? 'active' : '' ?>" href="home.php">Home</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'analytics.php' ? 'active' : '' ?>" href="analytics.php">Analytics</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $currentPage === 'inquiry.php' ? 'active' : '' ?>" href="inquiry.php">Inquiries</a>
          </li>
          <li class="nav-item">
            <a class="nav-link d-inline-flex align-items-center gap-1 <?= $currentPage === 'chat.php' ? 'active' : '' ?>" href="chat.php">
              <span>Chat</span>
              <span id="chatUnreadBadge" class="badge rounded-pill bg-danger d-none">0</span>
            </a>
          </li>
          <?php if ($isSuper): ?>
            <li class="nav-item">
              <a class="nav-link <?= $currentPage === 'smtp_settings.php' ? 'active' : '' ?>" href="smtp_settings.php">SMTP</a>
            </li>
          <?php endif; ?>
        </ul>
        <div class="d-flex align-items-center gap-2 text-light small">
          <span><?= $headerUser ?> (<?= $headerRole ?>)</span>
          <button
            type="button"
            id="themeToggleBtn"
            class="btn btn-sm btn-outline-light"
            aria-label="Toggle light or dark mode"
          >Dark Mode</button>
          <button
            type="button"
            id="themeAutoBtn"
            class="btn btn-sm btn-outline-secondary d-none"
            title="Follow browser/OS theme"
            aria-label="Follow browser or OS theme"
          >Auto</button>
          <a href="logout.php" class="btn btn-sm btn-outline-light">Logout</a>
        </div>
      </div>
    </div>
  </nav>
  <main class="container-fluid px-3 px-md-4 pb-4">