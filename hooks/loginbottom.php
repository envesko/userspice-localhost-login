<?php

require_once __DIR__ . '/../functions.php';

if (!function_exists('isLocalhost') || !isLocalhost() || !localhostLoginActive()) {
    return;
}
?>
<div class="text-center mt-3">
  <script nonce="<?= htmlspecialchars($GLOBALS['userspice_nonce'] ?? '') ?>">
    (() => {
      const entry = document.currentScript.parentElement;
      const body = entry.closest('#loginModal .modal-body');
      if (!body) return;

      // UserSpice 6.2.1 skips the bottom hook in Top of Forms. Move the original
      // link before the modal opens so keyboard order follows the visible options.
      entry.hidden = true;
      document.addEventListener('DOMContentLoaded', () => {
        const options = body.querySelectorAll('#login-form, .userspice-social-logins-list');
        if (options.length) options[options.length - 1].after(entry);
        entry.hidden = false;
      }, { once: true });
    })();
  </script>
  <a href="../usersc/plugins/localhostlogin/files/index.php" class="btn btn-sm btn-outline-secondary">
    <i class="fas fa-laptop-code" aria-hidden="true"></i> Localhost Login
  </a>
</div>
