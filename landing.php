<?php
/** 소개 페이지. 첫 화면의 동의서는 실제 서명 화면과 같은 엔진이며 저장하지 않는다. */
require_once __DIR__ . '/includes/consent_form.php';
require_once __DIR__ . '/includes/ui.php';

$monthlyFee = 5900;
$trialDays  = 14;
$payment    = 'contact';
try {
    require_once __DIR__ . '/api/config/database.php';
    require_once __DIR__ . '/includes/bank_transfer.php';
    $pdo = getDbConnection();
    $monthlyFee = (int)getPlatformSetting($pdo, 'monthly_fee', $monthlyFee);
    $trialDays  = (int)getPlatformSetting($pdo, 'trial_days', $trialDays);
    $payment    = billingMode($pdo);
} catch (Throwable $e) {
    error_log('[landing.php] 설정 조회 실패, 기본값 사용: ' . $e->getMessage());
}

$presets = require __DIR__ . '/includes/consent_presets.php';
$demos = array_filter($presets, fn($p) => $p['diagram_type'] !== 'none');
$demoKey = isset($demos[$_GET['form'] ?? '']) ? $_GET['form'] : 'tattoo';
$demo = ['checklist_items' => '', 'content' => '', 'refund_policy' => ''] + $demos[$demoKey];

$fee = number_format($monthlyFee) . '원';
$payText = [
    'card'    => '결제 관리 화면에서 카드를 등록하면 무료체험이 끝나는 날부터 매달 자동으로 결제됩니다. 언제든 해지할 수 있습니다.',
    'bank'    => '결제 관리 화면에 나오는 계좌로 이체하고 입금했다고 알려 주시면, 확인한 때부터 한 달간 이용할 수 있습니다. 자동으로 빠져나가는 돈은 없습니다.',
    'contact' => '결제 관리 화면에서 문의를 남기시면 결제 방법을 안내해 드립니다.',
][$payment];
$faqs = [
    ['카드 등록 없이 시작할 수 있나요?', "네. 매장을 등록하면 바로 {$trialDays}일 무료체험이 시작되고, 카드 정보는 묻지 않습니다."],
    ['고객도 앱을 깔거나 가입해야 하나요?', '아니요. 매장 태블릿에서 바로 서명하거나, 받은 링크를 휴대폰에서 열어 서명합니다. 고객이 가입할 것은 없습니다.'],
    ['동의서 문구를 바꿀 수 있나요?', '네. 기본 양식을 매장에 추가하면 복사본이 만들어지고 제목, 안내 문구, 확인 항목, 환불 규정을 고칠 수 있습니다. 기본 문구는 일반적인 초안이므로 매장 규정에 맞는지 확인하고 사용해 주세요.'],
    ['나중에 양식을 고치면 예전 동의서도 바뀌나요?', '바뀌지 않습니다. 서명할 때 고객이 본 문구를 서명과 함께 따로 보관합니다.'],
    ['직원에게 어디까지 보여줄 수 있나요?', '직원 계정을 따로 만들어 고객 관리만 맡기거나, 동의서 관리까지 맡길 수 있습니다. 결제와 매장 설정은 대표만 볼 수 있습니다.'],
    ['결제는 어떻게 하나요?', $payText],
    ['결제하지 않으면 자료가 지워지나요?', '아니요. 이용만 멈추고 저장된 고객과 동의서는 그대로 남습니다. 결제하면 이어서 쓸 수 있습니다.'],
    ['환불받을 수 있나요?', '결제한 금액에서 이미 이용한 날짜만큼을 빼고 돌려드립니다. 자세한 기준은 이용약관에 있습니다.'],
];

$pageTitle       = 'CareForm - 뷰티·타투 매장 전자동의서';
$pageDescription = '고객이 시술 부위를 직접 표시하고 서명하는 전자동의서. 휴대폰 링크로 미리 서명받고, 시술 전후 사진과 예약, 매출까지 고객별로 관리하세요.';
$pageStyles      = [consentAsset('css/consent-form.css'), consentAsset('css/landing.css')];
$activeNav       = 'home';
require_once __DIR__ . '/includes/landing_header.php';

/** 예시 서명. 획마다 나눠 두어 쓰는 순서대로 그려진다. */
$signature = function (): string {
    $strokes = preg_split('/(?=M)/', 'M20 22c14-2 26-4 38-5-2 14-12 28-30 38M78 10c1 14 1 26-1 40M34 60c12-3 28-5 42-6 1 8 0 14-2 20-12 3-24 4-36 4-2-6-3-12-4-18M110 14c8-2 14-3 20-3M100 26c14-3 26-5 40-6M122 34c-14 0-16 18-3 18s14-18 3-18zM154 8c0 22-1 42-4 62M153 36l16-4M186 12c-2 10-2 18 0 24 14 0 26-3 40-8M178 46c20-5 42-8 64-9M192 56c12-3 24-5 34-5-1 5-3 9-5 12-10 0-18 2-26 5 0 5 2 9 5 12 12 0 24-2 38-6', -1, PREG_SPLIT_NO_EMPTY);
    $paths = implode('', array_map(fn($d, $i) => "<path pathLength=\"1\" style=\"--i:$i\" d=\"$d\"/>", $strokes, array_keys($strokes)));
    return '<svg class="ld-ink" viewBox="0 0 260 90" fill="none" stroke="#1d1c19" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
};

/** 전후 비교 예시 그림. 실제 시술 사진이 아니다. */
$arm = fn(bool $done): string => '<svg viewBox="0 0 800 520" preserveAspectRatio="xMidYMid slice" role="img" aria-label="' . ($done ? '시술 후' : '시술 전') . ' 예시 그림">'
    . '<path fill="#D9DED6" d="M0 0h800v520H0z"/><path fill="#E9BFA0" d="M-20 150C140 118 330 128 520 168c90 19 190 22 300 14v170c-120 6-220 10-310 26-190 34-370 40-530 14z"/>'
    . '<path fill="#DDAE8D" d="M-20 340c170 34 350 26 540-8 90-16 190-22 300-26v46c-120 6-220 10-310 26-190 34-370 40-530 14z"/>'
    . ($done ? '<g fill="none" stroke="#2A2B2A" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path d="M170 292c90-44 200-62 330-40"/>'
        . '<path d="M236 264c-6-30 6-52 32-64 8 30-4 52-32 64zM316 246c-2-30 12-50 40-58 4 30-10 50-40 58zM282 253c10 28 32 40 62 36-10-28-32-40-62-36zM372 241c8 28 28 42 58 40-8-28-28-42-58-40zM398 240c2-28 18-46 46-50 0 28-16 46-46 50z"/>'
        . '<path d="M236 264c8-20 16-36 26-50M316 246c8-18 18-32 30-44M282 253c18 12 34 22 50 30M372 241c16 14 32 26 48 34M398 240c12-16 24-28 36-40"/>'
        . '<circle cx="528" cy="256" r="11"/><path d="M528 245c-14-16-10-34 4-42 12 10 12 28-4 42zM538 250c12-18 30-20 42-10-6 16-24 20-42 10zM537 263c20-2 32 10 32 26-16 4-30-6-32-26zM526 267c4 20-6 34-22 36-6-16 2-30 22-36zM517 257c-10-2-14-4-18-6"/></g>' : '')
    . '</svg>';
?>
<section class="ld-hero">
  <div class="wrap">
    <div class="ld-lead">
      <h1>말로 설명한 시술,<br>서명으로 남기세요</h1>
      <p>고객이 시술받을 부위를 직접 표시하고 서명합니다. 매장에서는 태블릿으로, 오기 전에는 휴대폰으로 받습니다.</p>
      <div class="ld-actions">
        <a class="ld-btn" href="signup.php"><?= $trialDays ?>일 무료로 시작하기</a>
        <a class="ld-btn ld-btn-line" href="#demo">직접 서명해 보기</a>
      </div>
      <small>카드 등록 없이 시작합니다. 이후 월 <?= $fee ?></small>
    </div>
    <div class="ld-stage" data-play aria-hidden="true">
      <div class="st-paper">
        <b>타투 시술 동의서</b>
        <div class="st-body">
          <img src="<?= consentAsset('images/diagram/body.webp') ?>" width="1024" height="1024" alt="">
          <i></i><span>왼팔 안쪽, 7cm</span>
        </div>
        <ul><li>알레르기를 알렸습니다</li><li>설명을 들었습니다</li></ul>
        <div class="st-sign"><?= $signature() ?></div>
      </div>
      <div class="st-phone">
        <div>
          <small>오월타투</small>
          <p>내일 예약이에요. 미리 작성해 주세요.<em>작성하기</em></p>
          <p class="st-done"><?= icon('check') ?>서명 완료</p>
        </div>
      </div>
      <p class="st-saved"><?= icon('document') ?>고객 기록에 저장했습니다</p>
    </div>
  </div>
</section>

<section class="ld-try" id="demo">
  <div class="wrap">
    <div class="ld-lead">
      <h2>지금 이 동의서에<br>직접 서명해 보세요</h2>
      <p>매장에서 쓰는 서명 화면 그대로입니다. 업종을 고르고 그림을 눌러 부위를 표시해 보세요.</p>
      <nav class="ld-types" aria-label="업종별 동의서 써보기">
        <?php foreach ($demos as $key => $p): ?><a href="landing.php?form=<?= $key ?>#demo"<?= $key === $demoKey ? ' aria-current="true"' : '' ?>><?= ch($p['industry']) ?></a><?php endforeach; ?>
      </nav>
      <small>여기에 쓴 내용은 저장되지 않습니다.</small>
    </div>
    <form class="cf-form ld-demo" data-preview>
      <?php renderConsentForm($demo, []); ?>
      <div class="cf-submit"><div><p role="status"></p><button type="submit">서명하고 제출</button></div></div>
    </form>
  </div>
</section>

<section class="ld-record" id="features">
  <div class="wrap ld-split">
    <div>
      <h2>몇 달 뒤 문의가 와도<br>이름만 찾으면 됩니다</h2>
      <p>서명한 동의서는 고객 이름 아래에 쌓입니다. 나중에 양식을 고쳐도 서명할 때 본 문구는 바뀌지 않고, 저장된 내용이 달라지면 화면에 표시됩니다.</p>
      <ul class="ld-list">
        <li>고객이 표시한 부위와 메모</li>
        <li>알레르기와 복용 중인 약</li>
        <li>서명과 서명한 시각</li>
        <li>인쇄와 PDF 저장</li>
      </ul>
    </div>
    <figure class="ld-doc" data-play>
      <header><b>김하늘</b><span>010-****-1234</span></header>
      <dl>
        <div><dt>동의서</dt><dd data-doc-title><?= ch($demo['title']) ?></dd></div>
        <div><dt>서명 시각</dt><dd data-doc-time><?= date('Y년 n월 j일 H:i') ?></dd></div>
      </dl>
      <div class="ld-sign" data-doc-sign>
        <?= $signature() ?>
      </div>
      <figcaption data-doc-note>예시 기록입니다. 위 동의서에 서명하면 내 서명이 여기에 나타납니다.</figcaption>
    </figure>
  </div>
</section>

<section class="ld-phone">
  <div class="wrap">
    <h2>매장에 오기 전에<br>휴대폰으로 받아 두세요</h2>
    <ol class="ld-steps" data-play>
      <li><div class="ld-screen" aria-hidden="true"><p class="ld-bubble">내일 11시 예약 확인드려요. 오시기 전에 동의서를 작성해 주세요.<span>동의서 작성하기</span></p></div>
        <h3>링크를 보냅니다</h3><p>고객을 고르고 만든 주소를 카톡이나 문자로 보냅니다. 72시간 동안 열립니다.</p></li>
      <li><div class="ld-screen" aria-hidden="true"><b>김*늘님, 안녕하세요</b><p>휴대폰 번호 뒤 4자리</p><div class="ld-digits"><i>1</i><i>2</i><i>3</i><i>4</i></div></div>
        <h3>본인인지 확인합니다</h3><p>매장에 알려준 번호 뒤 4자리를 맞게 넣어야 동의서가 열립니다.</p></li>
      <li><div class="ld-screen" aria-hidden="true"><?= icon('check') ?><b>서명을 마쳤습니다</b><p>매장 기록에 저장됐어요</p></div>
        <h3>바로 기록에 남습니다</h3><p>고객은 앱 설치나 가입 없이 서명하고, 매장에서는 바로 확인합니다.</p></li>
    </ol>
  </div>
</section>

<section class="ld-photo">
  <div class="wrap ld-split">
    <div class="ld-compare" data-play style="--at:34%">
      <?= $arm(true) ?><div><?= $arm(false) ?></div>
      <span>시술 전</span><span>시술 후</span>
      <input type="range" min="0" max="100" value="34" aria-label="시술 전후 비교 위치">
    </div>
    <div>
      <h2>시술 전후 사진을<br>동의 범위와 함께</h2>
      <p>사진을 올리면 고객별로 전후가 나란히 보입니다. 고객이 어디까지 써도 된다고 했는지도 같은 화면에 나와서, 홍보에 올려도 되는 사진인지 바로 알 수 있습니다.</p>
      <p>올릴 때 촬영 위치 정보는 지우고, 로그인한 매장 사람만 볼 수 있습니다.</p>
      <small>그림은 예시입니다. 가운데 선을 움직여 보세요.</small>
    </div>
  </div>
</section>

<section class="ld-shop">
  <div class="wrap">
    <h2>예약부터 매출까지 한곳에서</h2>
    <p>예시 매장의 실제 화면입니다. 컴퓨터와 휴대폰에서 똑같이 쓸 수 있습니다.</p>
    <div class="ld-shots" data-play>
      <img src="<?= consentAsset('images/landing/desktop.webp') ?>" width="1600" height="1000" loading="lazy" alt="오늘 예약, 이번 달 매출, 최근 동의서가 보이는 매장 대시보드">
      <img src="<?= consentAsset('images/landing/phone.webp') ?>" width="640" height="1240" loading="lazy" alt="휴대폰으로 본 고객 목록">
    </div>
    <dl class="ld-facts">
      <div><dt>예약판</dt><dd>달력에서 하루 일정을 보고 확정, 완료, 노쇼를 표시합니다.</dd></div>
      <div><dt>매출 관리</dt><dd>시술별 매출을 적으면 오늘과 이번 달 합계가 나옵니다.</dd></div>
      <div><dt>직원 계정</dt><dd>직원마다 볼 수 있는 화면을 나눕니다.</dd></div>
      <div><dt>여러 매장</dt><dd>한 계정으로 운영하되 고객과 동의서는 매장별로 나뉩니다.</dd></div>
    </dl>
  </div>
</section>

<section class="ld-price" id="pricing">
  <div class="wrap ld-split">
    <div>
      <h2>요금은 하나입니다</h2>
      <p class="ld-fee"><strong data-play><?= $fee ?></strong> 매장 한 곳, 한 달 (부가세 포함)</p>
      <a class="ld-btn" href="signup.php"><?= $trialDays ?>일 무료로 시작하기</a>
    </div>
    <ul class="ld-list">
      <li>동의서와 서명 횟수 제한 없음</li>
      <li>업종별 기본 양식 <?= count($presets) ?>종과 문구 편집</li>
      <li>휴대폰 서명 링크</li>
      <li>시술 전후 사진 100MB</li>
      <li>예약판, 매출 관리, 직원 계정</li>
    </ul>
  </div>
</section>

<section class="ld-faq" id="faq">
  <div class="wrap">
    <h2>자주 묻는 질문</h2>
    <div>
      <?php foreach ($faqs as [$q, $a]): ?><details><summary><?= $q ?></summary><p><?= $a ?></p></details><?php endforeach; ?>
    </div>
  </div>
</section>

<section class="ld-tool">
  <div class="wrap">
    <div><h2>종이 동의서만 필요하세요?</h2><p>가입하지 않고 매장 이름과 항목을 넣어 A4 PDF로 받을 수 있습니다. 입력한 내용은 서버에 저장하지 않습니다.</p></div>
    <a class="ld-btn ld-btn-line" href="tool-consent-form.php">무료 동의서 만들기</a>
  </div>
</section>

<script src="<?= consentAsset('js/consent-form.js') ?>"></script>
<script src="<?= consentAsset('js/landing.js') ?>"></script>
<?php require_once __DIR__ . '/includes/landing_footer.php'; ?>
