<?php
// 고객 문의처. 모든 화면이 이 값을 쓴다. 전화번호를 비워 두면 전화 문의는 보이지 않는다.
const SUPPORT_EMAIL = 'bobjjangs123@naver.com';
const SUPPORT_PHONE = '';

// 메일 속 링크에 쓰는 사이트 주소. .env의 APP_HOST가 있으면 그 값이 먼저다.
const SITE_HOST = 'bobjjangs1231.dothome.co.kr';

/** 검색과 공유에 쓰는 공개 주소 */
function publicUrl(string $path): string {
    return 'https://' . SITE_HOST . '/tattoo/' . $path;
}

/** 편집기로 쓴 글에서 서식 태그만 남긴다. 태그 속성은 스크립트를 넣을 수 있어 모두 지운다. */
function cleanHtml(?string $html): string {
    $tags = ['h1', 'h2', 'h3', 'h4', 'b', 'i', 'u', 's', 'strong', 'em', 'ul', 'ol', 'li', 'br', 'p', 'div', 'span'];
    return preg_replace('#<(/?)([a-z0-9]+)[^>]*>#i', '<$1$2>', strip_tags((string)$html, $tags));
}

/** onclick 같은 HTML 속성 안의 자바스크립트에 값을 넣을 때 쓴다. */
function jsArg($value): string {
    return htmlspecialchars(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP));
}
