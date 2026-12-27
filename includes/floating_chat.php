<?php
// 플로팅 문의하기 위젯
require_once __DIR__ . '/support.php';
require_once __DIR__ . '/ui.php';
?>
<div class="floating-chat">
    <button type="button" class="floating-chat-btn" onclick="document.getElementById('floatingChatPanel').classList.toggle('open')">
        <?= icon('mail') ?>문의하기
    </button>
    <div class="floating-chat-panel" id="floatingChatPanel">
        <div class="floating-chat-header">
            <span>무엇을 도와드릴까요?</span>
            <button type="button" class="floating-chat-close" onclick="document.getElementById('floatingChatPanel').classList.remove('open')">✕</button>
        </div>
        <div class="floating-chat-body">
            <?php if (SUPPORT_PHONE !== ''): ?>
            <a href="tel:<?= SUPPORT_PHONE ?>" class="floating-chat-item">
                전화 문의<br><span class="muted"><?= SUPPORT_PHONE ?></span>
            </a>
            <?php endif; ?>
            <a href="mailto:<?= SUPPORT_EMAIL ?>" class="floating-chat-item">
                이메일 문의<br><span class="muted"><?= SUPPORT_EMAIL ?></span>
            </a>
        </div>
    </div>
</div>
