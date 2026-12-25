<?php
$extraJs = (isset($extraJs) && is_array($extraJs)) ? $extraJs : [];
?>
  </main>
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="assets/js/chat_notifications.js?v=1"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
  <script src="assets/js/theme.js?v=2"></script>
  <?php foreach ($extraJs as $jsHref): ?>
    <script src="<?= htmlspecialchars((string) $jsHref, ENT_QUOTES, 'UTF-8') ?>"></script>
  <?php endforeach; ?>
</body>
</html>