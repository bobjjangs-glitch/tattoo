<?php
require_once __DIR__ . '/social_login.php';
if (!$socialProviders = enabledSocialProviders()) return;
?>
<div class="social-divider"><span>또는</span></div>
<div class="social-buttons">
  <?php foreach ($socialProviders as $provider => $config): ?>
    <a class="social-button <?= $provider ?>" href="social-login.php?provider=<?= $provider ?>"><?= $config['label'] ?>로 시작하기</a>
  <?php endforeach; ?>
</div>
