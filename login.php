<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!empty($_SESSION['user_id'])) {
    header('Location: home.php');
    exit;
}

require_once __DIR__ . '/config/db.php';

$errorMessage = '';
$usernameValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameValue = trim((string) ($_POST['username'] ?? ''));
    $passwordValue = (string) ($_POST['password'] ?? '');

    if ($usernameValue === '' || $passwordValue === '') {
        $errorMessage = 'Please enter both username and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, username, password_hash, role
                 FROM users
                 WHERE username = :username
                 LIMIT 1'
            );
            $stmt->execute([':username' => $usernameValue]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($passwordValue, (string) ($user['password_hash'] ?? ''))) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = (string) $user['username'];
                $_SESSION['role'] = (string) ($user['role'] ?? 'support');

                header('Location: home.php');
                exit;
            }

            $errorMessage = 'Invalid username or password.';
        } catch (Throwable $e) {
            error_log('login error: ' . $e->getMessage());
            $errorMessage = 'Unable to sign in right now. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — IWM Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      background-color: #f8f9fa;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    .login-card {
      width: 100%;
      max-width: 400px;
    }
  </style>
</head>
<body>
  <div class="card shadow-sm login-card">
    <div class="card-body p-4">
      <h1 class="h5 mb-1">IWM Admin</h1>
      <p class="text-muted small mb-4">Sign in to your account</p>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-danger py-2 small" role="alert">
          <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" novalidate>
        <div class="mb-3">
          <label for="usernameInput" class="form-label">Username</label>
          <input
            type="text"
            class="form-control"
            id="usernameInput"
            name="username"
            value="<?= htmlspecialchars($usernameValue, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Enter username"
            autocomplete="username"
            required
            autofocus
          >
        </div>

        <div class="mb-3">
          <label for="passwordInput" class="form-label">Password</label>
          <div class="input-group">
            <input
              type="password"
              class="form-control"
              id="passwordInput"
              name="password"
              placeholder="Enter password"
              autocomplete="current-password"
              required
            >
            <button
              class="btn btn-outline-secondary"
              type="button"
              id="togglePasswordBtn"
              aria-label="Show password"
              aria-pressed="false"
            >👁️</button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary w-100">Sign In</button>
      </form>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    (function () {
      const passwordInput = document.getElementById('passwordInput');
      const toggleBtn = document.getElementById('togglePasswordBtn');
      if (!passwordInput || !toggleBtn) return;

      function setMasked() {
        passwordInput.type = 'password';
        toggleBtn.textContent = '👁️';
        toggleBtn.setAttribute('aria-label', 'Show password');
        toggleBtn.setAttribute('aria-pressed', 'false');
      }

      toggleBtn.addEventListener('click', function () {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        toggleBtn.textContent = isHidden ? '🙈' : '👁️';
        toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        toggleBtn.setAttribute('aria-pressed', String(isHidden));
      });

      const form = passwordInput.closest('form');
      if (form) {
        form.addEventListener('submit', setMasked);
      }
    })();
  </script>
</body>
</html>