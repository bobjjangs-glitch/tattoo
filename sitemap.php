<?php
/** 검색 엔진에 알리는 공개 페이지 목록 */
require_once __DIR__ . '/includes/support.php';

header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach (['landing', 'tool-consent-form', 'guide-consent-form', 'terms', 'privacy'] as $page) {
    echo '  <url><loc>', publicUrl("$page.php"), "</loc></url>\n";
}
echo "</urlset>\n";
