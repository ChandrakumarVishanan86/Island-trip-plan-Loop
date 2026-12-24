<?php if (!defined('APP_NAME')) { exit('Direct access not allowed'); } ?>
    </main>
    <footer class="admin-foot">
      <span>© <?= date('Y') ?> Island Loop admin · Built by chandrakumarvishanan</span>
      <span>PHP <?= e(PHP_VERSION) ?> · MySQL via PDO</span>
    </footer>
  </div>
</div>
<div class="flash-toast" id="flashToast" role="status"></div>
<script src="<?= e(base_url('assets/js/dash.js')) ?>" defer></script>
<script src="<?= e(base_url('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
