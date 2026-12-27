<?php
/** 화면 공용 조각: 아이콘, 한글 요일 날짜, 막대그래프 */

const UI_ICONS = [
    'home'     => '<path d="M4 11 12 4l8 7v8.5a.5.5 0 0 1-.5.5H15v-6H9v6H4.5a.5.5 0 0 1-.5-.5z"/>',
    'chart'    => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
    'people'   => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.5 2.6-6 6-6s6 2.5 6 6M15.5 5a3.5 3.5 0 0 1 0 6.5M17.5 14.5c2.200.8 3.5 2.900 3.5 5.5"/>',
    'calendar' => '<rect x="4" y="5.5" width="16" height="14.5" rx="2"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
    'won'      => '<path d="M3.5 6 8 19l4-11 4 11 4.5-13M3 11.5h18"/>',
    'document' => '<path d="M6 3.5h8.5L19 8v12.5H6zM14 3.5V8.5h5M9 13h7M9 16.5h4.5"/>',
    'card'     => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3.5"/>',
    'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
    'mail'     => '<rect x="3" y="5.5" width="18" height="13.5" rx="2"/><path d="m4 7.5 8 6 8-6"/>',
    'phone'    => '<path d="M6 3.5h3l1.5 4.5-2 1.5a11 11 0 0 0 6 6l1.5-2 4.5 1.5v3a2 2 0 0 1-2.200 2A17 17 0 0 1 4 5.700 2 2 0 0 1 6 3.5z"/>',
    'search'   => '<circle cx="11" cy="11" r="6"/><path d="m15.5 15.5 5 5"/>',
    'upload'   => '<path d="M12 16V5M7.5 9 12 4.5 16.5 9M4 16v4h16v-4"/>',
    'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
];

function icon(string $name): string
{
    return '<svg class="ui-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . UI_ICONS[$name] . '</svg>';
}

/** date()와 같지만 D를 한글 요일로 바꾼다. */
function koDate(string $format, ?int $time = null): string
{
    $time ??= time();
    return date(str_replace('D', ['일', '월', '화', '수', '목', '금', '토'][(int)date('w', $time)], $format), $time);
}

/** 날짜별 막대그래프. $days는 ['2026-12-01' => 값, ...] */
function renderBarChart(array $days, string $unit): void
{
    $peak = max($days);
    echo '<div class="bars" role="img" aria-label="최근 ' . count($days) . '일 합계 ' . number_format(array_sum($days)) . $unit . ', 가장 많은 날 ' . number_format($peak) . $unit . '">';
    $i = 0;
    foreach ($days as $date => $value) {
        $label = date('n/j', strtotime($date));
        echo '<div title="' . $label . ' ' . number_format($value) . $unit . '"><i style="height:' . ($value > 0 ? max(3, round($value / $peak * 100)) : 0) . '%"></i>'
            . ($i++ % 7 === 0 ? "<span>$label</span>" : '') . '</div>';
    }
    echo '</div>';
}
