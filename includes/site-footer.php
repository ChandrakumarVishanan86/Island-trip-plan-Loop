<?php
/** Compact footer for inner pages (dashboard, itinerary). */
if (!defined('APP_NAME')) { exit('Direct access not allowed'); }
$hidePrintFooter = $hidePrintFooter ?? false;
?>
<footer class="inner-footer<?= $hidePrintFooter ? ' no-print' : '' ?>">
  <div class="inner-footer-in">
    <span>© <?= date('Y') ?> Island Loop · Built by chandrakumarvishanan</span>
    <span class="inner-footer-links">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <a href="<?= e(base_url('index.php#explore')) ?>">Explore 3D</a>
      <a href="<?= e(base_url('index.php#places')) ?>">Places</a>
      <a href="<?= e(base_url('index.php#plan')) ?>">Planner</a>
      <a href="<?= e(base_url('index.php#faq')) ?>">FAQ</a>
    </span>
  </div>
</footer>
