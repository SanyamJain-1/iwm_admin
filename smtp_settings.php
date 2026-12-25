<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

if (!is_super_user()) {
    http_response_code(403);
    $pageTitle = 'Forbidden - iwm_admin';
    require_once __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-danger">Only super admins can manage SMTP settings.</div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/mail_config.php';
require_once __DIR__ . '/config/mail.php';

$settings = get_smtp_settings($pdo);
$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $sessionCsrf = (string) ($_SESSION['csrf_token'] ?? '');

    if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } else {
        $host = trim((string) ($_POST['host'] ?? ''));
        $port = (int) ($_POST['port'] ?? 587);
        $encryption = strtolower(trim((string) ($_POST['encryption'] ?? 'tls')));
        if (!in_array($encryption, ['none', 'tls', 'ssl'], true)) {
            $encryption = 'tls';
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $rawPassword = (string) ($_POST['password'] ?? '');
        $newPassword = preg_replace('/\s+/', '', $rawPassword) ?? '';
        $clearPassword = !empty($_POST['clear_password']);

        $fromEmail = trim((string) ($_POST['from_email'] ?? ''));
        $fromName = trim((string) ($_POST['from_name'] ?? ''));
        $replyTo = trim((string) ($_POST['reply_to_email'] ?? ''));

        $mailDefaults = function_exists('get_static_mail_defaults')
            ? get_static_mail_defaults()
            : ['smtp_host' => 'smtp.gmail.com'];

        if ($host === '') {
            $host = (string) ($mailDefaults['smtp_host'] ?? 'smtp.gmail.com');
        }
        if ($username === '') {
            $username = $fromEmail;
        }

        if ($host === '' || mb_strlen($host) > 255) {
            $flashError = 'SMTP Host is required (max 255 characters).';
        } elseif ($port < 1 || $port > 65535) {
            $flashError = 'SMTP port must be between 1 and 65535.';
        } elseif ($username === '' || mb_strlen($username) > 255) {
            $flashError = 'SMTP Username is required (max 255 characters).';
        } elseif ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $flashError = 'Please enter a valid Sender (From) email address.';
        } elseif ($fromName === '' || mb_strlen($fromName) > 150) {
            $flashError = 'Sender Name is required (max 150 characters).';
        } elseif ($replyTo !== '' && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $flashError = 'Please enter a valid Reply-To email address or leave it blank.';
        } else {
            $passwordEnc = $settings['password_enc'];
            if ($clearPassword) {
                $passwordEnc = null;
            } elseif ($newPassword !== '') {
                $passwordEnc = iwm_encrypt_smtp_password($newPassword);
            }

            $adminName = (string) ($_SESSION['username'] ?? 'super');
            $stmt = $pdo->prepare(
                'INSERT INTO smtp_settings
                    (id, host, port, encryption, username, password_enc, from_email, from_name, reply_to_email, updated_by)
                 VALUES
                    (1, :host, :port, :encryption, :username, :password_enc, :from_email, :from_name, :reply_to_email, :updated_by)
                 ON DUPLICATE KEY UPDATE
                    host = VALUES(host),
                    port = VALUES(port),
                    encryption = VALUES(encryption),
                    username = VALUES(username),
                    password_enc = VALUES(password_enc),
                    from_email = VALUES(from_email),
                    from_name = VALUES(from_name),
                    reply_to_email = VALUES(reply_to_email),
                    updated_by = VALUES(updated_by)'
            );
            $stmt->execute([
                ':host'           => $host,
                ':port'           => $port,
                ':encryption'     => $encryption,
                ':username'       => $username,
                ':password_enc'   => $passwordEnc,
                ':from_email'     => $fromEmail,
                ':from_name'      => $fromName,
                ':reply_to_email' => $replyTo !== '' ? $replyTo : null,
                ':updated_by'     => $adminName,
            ]);

            $settings = get_smtp_settings($pdo);
            $flashSuccess = 'SMTP & sender settings saved.';
        }
    }
}

$csrfToken = get_csrf_token();
$hasSavedPassword = !empty($settings['password_enc']);
$pageTitle = 'SMTP Settings - iwm_admin';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">SMTP &amp; Sender Configuration</h1>
  <?php if (!empty($settings['updated_at'])): ?>
    <span class="small text-muted">
      Last updated by <?= htmlspecialchars((string) ($settings['updated_by'] ?? 'Admin'), ENT_QUOTES, 'UTF-8') ?>
      at <?= htmlspecialchars((string) $settings['updated_at'], ENT_QUOTES, 'UTF-8') ?>
    </span>
  <?php endif; ?>
</div>

<?php if ($flashSuccess !== ''): ?>
  <div class="alert alert-success"><?= htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
  <div class="alert alert-danger"><?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="card shadow-sm border-0">
  <div class="card-body">
    <form method="POST" action="smtp_settings.php" class="row g-3">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

      <div class="col-12 col-md-6">
        <label for="host" class="form-label">SMTP Host</label>
        <input type="text" id="host" name="host" class="form-control" required
               placeholder="smtp.gmail.com"
               value="<?= htmlspecialchars((string) ($settings['host'] ?? 'smtp.gmail.com'), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="col-6 col-md-3">
        <label for="port" class="form-label">SMTP Port</label>
        <input type="number" id="port" name="port" class="form-control" min="1" max="65535" required
               value="<?= (int) ($settings['port'] ?? 587) ?>">
      </div>

      <div class="col-6 col-md-3">
        <label for="encryption" class="form-label">Encryption</label>
        <select id="encryption" name="encryption" class="form-select">
          <?php $currentEnc = (string) ($settings['encryption'] ?? 'tls'); ?>
          <?php foreach (['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL/SMTPS', 'none' => 'None'] as $val => $label): ?>
            <option value="<?= $val ?>" <?= ($currentEnc === $val) ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6">
        <label for="username" class="form-label">SMTP Username</label>
        <input type="text" id="username" name="username" class="form-control" required
               placeholder="your-account@gmail.com"
               value="<?= htmlspecialchars((string) ($settings['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="col-12 col-md-6">
        <label for="password" class="form-label">SMTP Password / App Password</label>
        <div class="input-group">
          <input type="password" id="password" name="password" class="form-control" autocomplete="new-password"
                 placeholder="<?= $hasSavedPassword ? 'Saved (leave blank to keep existing)' : 'e.g. abcd efgh ijkl mnop' ?>">
          <button type="button"
                  id="togglePasswordBtn"
                  class="btn btn-outline-secondary"
                  aria-label="Show App Password"
                  aria-pressed="false">
            <svg id="eyeIconOpen" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
              <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
              <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
            </svg>
            <svg id="eyeIconClosed" class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
              <path d="m10.79 12.912-1.614-1.615a3.5 3.5 0 0 1-4.474-4.474l-2.06-2.06C.938 6.278 0 8 0 8s3 5.5 8 5.5a7 7 0 0 0 2.79-.588M5.21 3.088A7 7 0 0 1 8 2.5c5 0 8 5.5 8 5.5s-.939 1.721-2.641 3.238l-2.062-2.062a3.5 3.5 0 0 0-4.474-4.474z"/>
              <path d="M5.525 7.646a2.5 2.5 0 0 0 2.829 2.829zm4.95.708-2.829-2.83a2.5 2.5 0 0 1 2.829 2.829zm3.171 6-12-12 .708-.708 12 12z"/>
            </svg>
          </button>
        </div>
        <?php if ($hasSavedPassword): ?>
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="clear_password" name="clear_password" value="1">
            <label class="form-check-label small text-muted" for="clear_password">Clear saved password</label>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-12 col-md-6">
        <label for="from_name" class="form-label">Sender Name (From Name)</label>
        <input type="text" id="from_name" name="from_name" class="form-control" required
               value="<?= htmlspecialchars((string) ($settings['from_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="col-12 col-md-6">
        <label for="from_email" class="form-label">Sender Email (From Address)</label>
        <input type="email" id="from_email" name="from_email" class="form-control" required
               value="<?= htmlspecialchars((string) ($settings['from_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="col-12">
        <label for="reply_to_email" class="form-label">Reply-To Email (Optional)</label>
        <input type="email" id="reply_to_email" name="reply_to_email" class="form-control"
               placeholder="Defaults to Sender Email when left blank"
               value="<?= htmlspecialchars((string) ($settings['reply_to_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>

      <div class="col-12 pt-2">
        <button type="submit" class="btn btn-primary px-4">Save SMTP Settings</button>
      </div>
    </form>
  </div>
</div>

<script>
  (function () {
    var input = document.getElementById('password');
    var btn = document.getElementById('togglePasswordBtn');
    var openIcon = document.getElementById('eyeIconOpen');
    var closedIcon = document.getElementById('eyeIconClosed');

    if (!input || !btn || !openIcon || !closedIcon) {
      return;
    }

    btn.addEventListener('click', function () {
      var showing = input.type === 'text';
      input.type = showing ? 'password' : 'text';
      btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
      btn.setAttribute('aria-label', showing ? 'Show App Password' : 'Hide App Password');
      openIcon.classList.toggle('d-none', !showing);
      closedIcon.classList.toggle('d-none', showing);
    });
  })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>