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
