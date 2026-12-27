<?php
// $storeId, $storeName, $activePage 는 호출하는 페이지에서 미리 설정해야 함
// $actorRole 은 store.php, consent.php처럼 직원 로그인을 지원하는 페이지에서 설정됨 (owner/admin/staff)
// $actorRole을 설정하지 않는 페이지(store-dashboard.php, billing.php 등)는 대표 전용이므로 기본값 owner
require_once __DIR__ . '/support.php';
require_once __DIR__ . '/ui.php';
$actorRole = $actorRole ?? 'owner';
$isOwner = ($actorRole === 'owner');
$canManageConsent = in_array($actorRole, ['owner', 'admin'], true);
$menu = array_filter([
    'stores'    => $isOwner ? ['dashboard.php', 'home', '매장 목록'] : null,
    'dashboard' => $isOwner ? ['store-dashboard.php', 'chart', '대시보드'] : null,
    'customers' => ['store.php', 'people', '고객 관리'],
    'booking'   => ['booking.php', 'calendar', '예약판'],
    'sales'     => ['sales.php', 'won', '매출 관리'],
    'consent'   => $canManageConsent ? ['consent.php', 'document', '동의서 관리'] : null,
    'billing'   => $isOwner ? ['billing.php', 'card', '결제 관리'] : null,
    'settings'  => $isOwner ? ['store-settings.php', 'settings', '매장 설정'] : null,
]);
$menuLink = function (string $key, string $class, ?string $label = null) use ($menu, $activePage, $storeId): string {
    [$page, $icon, $name] = $menu[$key];
    $on = $activePage === $key;
    return '<a href="' . $page . ($key === 'stores' ? '' : '?id=' . urlencode($storeId)) . '" class="' . $class . ($on ? ' active" aria-current="page' : '') . '">'
        . icon($icon) . '<span>' . ($label ?? $name) . '</span></a>';
};
// 휴대폰 하단 메뉴에는 매일 쓰는 화면만 둔다
$tabs = array_intersect_key(['dashboard' => '홈', 'customers' => '고객', 'booking' => '예약', 'sales' => '매출', 'consent' => '동의서'], $menu);
?>
<aside class="sidebar">
  <div class="sidebar-logo"><span class="logo-text">CareForm</span></div>
  <nav class="sidebar-nav" aria-label="매장 메뉴">
    <?php foreach (array_keys($menu) as $key) echo $menuLink($key, 'nav-item'); ?>
    <a href="mailto:<?= SUPPORT_EMAIL ?>" class="nav-item"><?= icon('mail') ?><span>문의하기</span></a>
  </nav>
  <div class="sidebar-footer">
    <form method="POST" action="<?php echo $isOwner ? 'logout.php' : 'staff-logout.php'; ?>">
      <button type="submit" class="logout-btn">로그아웃</button>
    </form>
  </div>
</aside>
<nav class="tabbar" aria-label="자주 쓰는 메뉴">
  <?php foreach ($tabs as $key => $label) echo $menuLink($key, 'tabbar-item', $label); ?>
</nav>
