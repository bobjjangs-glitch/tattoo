<?php
/**
 * guide-consent-form.php — 동의서 양식 가이드 (콘텐츠 마케팅용 정보 아티클)
 * 위치: html/tattoo/guide-consent-form.php
 */
$pageTitle       = '뷰티 매장 동의서 양식, 업종별 필수 항목 총정리 - CareForm';
$pageDescription = '헤어, 피부관리, 네일, 왁싱, 속눈썹, 타투 등 업종별 시술동의서에 반드시 들어가야 할 5가지 필수 항목을 정리했습니다.';
$activeNav       = '';
require_once __DIR__ . '/includes/landing_header.php';
?>

<section class="guide-hero">
  <div class="wrap">
    <h1>뷰티 매장 동의서 양식,<br>업종별 필수 항목 총정리</h1>
    <p>헤어, 피부관리, 네일, 왁싱, 속눈썹, 타투·반영구 — 어느 업종이든 시술 동의서에 이 5가지가 빠지면 효력이 약해집니다. 업종에 맞게 구성하면 고객에게 안내할 기준을 맞추고, 분쟁이 생겼을 때 확인할 근거를 남기며, 직원마다 설명이 달라지는 문제를 줄일 수 있습니다.</p>
    <a href="tool-consent-form.php" class="guide-cta-inline">무료 도구로 이 항목이 담긴 동의서 바로 만들기 →</a>
  </div>
</section>

<div class="guide-article">

  <div class="guide-section">
    <h2 style="justify-content:center;">한눈에 보는 동의서 필수 5가지</h2>
    <p class="guide-lead" style="text-align:center;">시술 동의서에 반드시 포함되어야 할 5가지 핵심 항목입니다. 아래 중 하나라도 빠져 있다면 점검이 필요합니다.</p>
    <div class="guide-num-grid">
      <div class="guide-num-card"><div class="gn">01</div><h4>시술 정보</h4><p>시술명·일시·담당자·예상 비용·소요 시간</p></div>
      <div class="guide-num-card"><div class="gn">02</div><h4>주의사항·부작용 고지</h4><p>업종별 부작용 안내·사전 확인 항목·사후 관리</p></div>
      <div class="guide-num-card"><div class="gn">03</div><h4>환불·취소 규정</h4><p>환불 산정 방식·예약 취소 정책·노쇼 규정</p></div>
      <div class="guide-num-card"><div class="gn">04</div><h4>개인정보 수집·이용</h4><p>수집 항목·이용 목적·보유 기간·민감정보 별도 동의</p></div>
      <div class="guide-num-card"><div class="gn">05</div><h4>동의 확인·서명</h4><p>동의 문구·고객 서명·작성 일시·보관 방식</p></div>
    </div>
  </div>

  <div class="guide-section">
    <h2><span class="qn">1</span>시술 정보</h2>
    <p class="guide-lead">시술에 대한 기본 정보를 명확히 기재해야 나중에 "그런 설명은 못 들었다"는 분쟁을 예방할 수 있습니다.</p>
    <ul class="guide-list">
      <li><strong>시술 종류</strong> — 업종에 맞는 구체적 시술명을 기재합니다. (헤어: 펌·염색·탈색 / 피부관리: 재생관리·필링·리프팅 / 네일: 젤네일·네일아트 / 왁싱: 브라질리언·페이스 왁싱 / 속눈썹: 연장·펌 / 타투·반영구: 눈썹 문신·입술 반영구)</li>
      <li><strong>시술 일시와 담당자</strong> — 시술 날짜, 시간, 담당 시술자(디자이너·관리사·아티스트) 이름을 기록합니다.</li>
      <li><strong>예상 비용</strong> — 시술비, 추가 비용 발생 가능 여부, 결제 조건을 안내합니다.</li>
      <li><strong>예상 소요 시간</strong> — 시술 시간과 대기 시간을 미리 알립니다.</li>
    </ul>
  </div>

  <div class="guide-section">
    <h2><span class="qn">2</span>주의사항 및 부작용 고지</h2>
    <p class="guide-lead">시술 전 충분한 고지는 법적 보호의 핵심입니다. 소비자분쟁해결기준상 사전 안내 여부가 책임 판단의 중요한 근거가 됩니다.</p>
    <div class="guide-table-wrap">
      <table class="guide-table">
        <thead><tr><th>업종</th><th>주요 사전 고지 항목</th></tr></thead>
        <tbody>
          <tr><td>헤어</td><td>건조·손상·색 빠짐 / 샴푸 시점·열기구 제한</td></tr>
          <tr><td>피부관리</td><td>홍조·각질·일시적 트러블 / 자외선 차단·세안 주의</td></tr>
          <tr><td>네일</td><td>손톱 약화·알레르기·들뜸 / 자연 손톱 휴식 권장</td></tr>
          <tr><td>왁싱</td><td>피부 자극·인그로운 헤어 / 사우나·수영 제한</td></tr>
          <tr><td>속눈썹</td><td>눈 자극·자연 속눈썹 손상 / 오일 클렌징 제한</td></tr>
          <tr><td>타투·반영구</td><td>붓기·색상 변화·감염 위험 / 세안법·딱지 관리</td></tr>
        </tbody>
      </table>
    </div>
    <ul class="guide-list">
      <li><strong>사전 확인 항목</strong> — 피부 민감도, 알레르기 이력, 임산부 여부, 기저질환(아토피·켈로이드 체질 등), 최근 시술 이력을 확인합니다.</li>
      <li><strong>결과 차이 안내</strong> — 개인의 피부·모발·체질 상태에 따라 결과가 다를 수 있다는 점을 명시합니다.</li>
    </ul>
  </div>

  <div class="guide-section">
    <h2><span class="qn">3</span>환불 및 취소 규정</h2>
    <p class="guide-lead">이용권 판매나 선불 결제를 받는 매장이라면 환불 조건을 동의서에 함께 포함하는 것이 중요합니다.</p>
    <ul class="guide-list">
      <li><strong>환불 조건</strong> — 소비자분쟁해결기준에 따른 환불 산정 방식(결제금액 - 이용 횟수 × 1회 정상가격 - 위약금)을 명시합니다.</li>
      <li><strong>취소 정책</strong> — 예약 취소·변경 가능 기한과 노쇼 정책을 안내합니다.</li>
      <li><strong>관련 법규</strong> — 소비자기본법 및 소비자분쟁해결기준에 따른 환불 기준을 안내합니다.</li>
    </ul>
  </div>

  <div class="guide-section">
    <h2><span class="qn">4</span>개인정보 수집·이용 동의</h2>
    <p class="guide-lead">개인정보보호법에 따라 고객 정보를 수집할 때는 반드시 동의를 받아야 합니다.</p>
    <ul class="guide-list">
      <li><strong>수집 항목</strong> — 이름, 연락처, 성별 등 수집하는 정보 목록을 밝힙니다.</li>
      <li><strong>이용 목적</strong> — 시술 기록 관리, 예약 안내, 사후 관리 연락 등의 목적을 명시합니다.</li>
      <li><strong>보유 기간</strong> — 개인정보 보관 기간과 파기 방법을 안내합니다.</li>
      <li><strong>민감정보 별도 동의</strong> — 알레르기 이력, 피부 상태, 임신 여부, 기저질환 등 건강 관련 정보는 개인정보보호법 제23조에 따라 민감정보에 해당하므로 별도 동의가 필요합니다.</li>
      <li><strong>시술 전후 사진 촬영</strong> — 촬영 목적, 보관 기간, 제3자 제공(SNS·포트폴리오 등) 여부를 안내하고 별도 동의를 받아야 합니다. 사진 촬영에 동의하지 않아도 시술 자체는 가능해야 합니다.</li>
    </ul>
  </div>

  <div class="guide-section" style="margin-bottom:40px;">
    <h2><span class="qn">5</span>동의 확인 및 서명</h2>
    <p class="guide-lead">고객이 직접 확인하고 서명한 기록이 있어야 법적 효력이 생깁니다.</p>
    <ul class="guide-list">
      <li><strong>동의 문구</strong> — "위 내용을 충분히 설명 들었으며 이에 동의합니다" 등의 확인 문구를 포함합니다.</li>
      <li><strong>고객 서명</strong> — 자필 서명 또는 전자서명으로 받습니다.</li>
      <li><strong>작성 일시</strong> — 서명 날짜와 시간이 자동으로 기록되면 증빙력이 높아집니다.</li>
      <li><strong>보관 방식</strong> — 서명 기록을 고객별로 조회할 수 있는 형태로 안전하게 보관해야 합니다.</li>
    </ul>
  </div>

  <div class="guide-cta-box">
    <h3>업종별 템플릿을 불러와 매장 문구로 수정하세요</h3>
    <p>CareForm은 매장을 등록할 때 선택한 업종을 기준으로 기본 동의서 템플릿을 제공합니다. 그대로 사용하거나, 매장 상황에 맞게 제목·본문·체크리스트 항목을 직접 편집할 수 있습니다. 고객은 태블릿이나 휴대폰에서 전자서명을 남기고, 서명 기록은 고객별 이력으로 정리되어 매장 계정에서 조회할 수 있습니다.</p>
    <a href="signup.php" class="btn-primary-lg">무료로 시작하기 →</a>
  </div>

  <div class="content-disclaimer" style="margin-top:40px;">
    <p>※ 본 가이드는 일반적인 정보 제공 목적으로 작성되었으며, 법률 자문을 대체하지 않습니다. 구체적인 법적 사안에 대해서는 전문 법률가의 상담을 받으시기 바랍니다.</p>
  </div>

</div>

<?php require_once __DIR__ . '/includes/landing_footer.php'; ?>
