<?php
// 동의서 양식은 동의서 관리 화면에서 보고 고친다. 예전 주소로 들어오면 그리로 보낸다.
header('Location: consent.php?id=' . urlencode(is_string($_GET['id'] ?? null) ? $_GET['id'] : ''));
