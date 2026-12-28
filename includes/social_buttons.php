<?php
/** 로그인·가입 화면의 간편 로그인 버튼. 키가 저장된 서비스만 나온다. */
require_once __DIR__ . '/social_login.php';
if ($socialProviders = enabledSocialProviders()): ?>
<div class="social-divider"><span>또는</span></div>
<div class="social-login-list">
  <?php foreach ($socialProviders as $provider => $config): ?>
  <a href="auth/start.php?provider=<?= $provider ?>" class="btn-social btn-<?= $provider ?>"><?= socialLogo($provider) ?><?= $config['label'] ?>로 시작하기</a>
  <?php endforeach; ?>
</div>
<p class="social-terms">간편 로그인으로 처음 시작하면 <a href="terms.php">이용약관</a>과 <a href="privacy.php">개인정보처리방침</a>에 동의하고 가입됩니다.</p>
<?php endif;

function socialLogo(string $provider): string {
    return '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">' . [
        'kakao' => '<path fill="currentColor" d="M12 4C6.8 4 2.500 7.300 2.500 11.400c0 2.600 1.800 4.900 4.500 6.200l-.9 3.300 3.900-2.500c.7.1 1.300.1 2 .1 5.200 0 9.500-3.200 9.500-7.100S17.200 4 12 4z"/>',
        'naver' => '<path fill="currentColor" d="M15.300 12.800 8.500 3H3v18h5.700v-9.800L15.500 21H21V3h-5.700z"/>',
        'google' => '<path fill="#4285F4" d="M22.560 12.250c0-.78-.07-1.530-.2-2.250H12v4.260h5.920a5.060 5.060 0 0 1-2.200 3.320v2.770h3.570c2.080-1.920 3.270-4.740 3.270-8.100z"/><path fill="#34A853" d="M12 23c2.970 0 5.460-.98 7.280-2.660l-3.570-2.770c-.98.66-2.230 1.060-3.710 1.060-2.860 0-5.290-1.930-6.160-4.530H2.180v2.840A11 11 0 0 0 12 23z"/><path fill="#FBBC05" d="M5.840 14.090a6.600 6.600 0 0 1 0-4.180V7.070H2.180a11 11 0 0 0 0 9.860z"/><path fill="#EA4335" d="M12 5.380c1.620 0 3.060.56 4.210 1.640l3.150-3.150A11 11 0 0 0 2.180 7.070l3.660 2.840C6.710 7.310 9.140 5.380 12 5.380z"/>',
    ][$provider] . '</svg>';
}
