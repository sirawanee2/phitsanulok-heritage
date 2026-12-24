<?php
declare(strict_types=1);
require __DIR__ . '/api/bootstrap.php';
require __DIR__ . '/api/admin_workflow.php';
require __DIR__ . '/api/tts_support.php';
require __DIR__ . '/api/revision_workflow.php';
$labWorkflow = revision_workflow_config();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; media-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'httponly' => true, 'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

final class AdminFieldError extends InvalidArgumentException
{
    public function __construct(public string $field, string $message)
    {
        parent::__construct($message);
    }
}

function field(string $key, int $max, bool $multiline = false): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (mb_strlen($value) > $max || str_contains($value, '<') || str_contains($value, '>')
        || preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F]/' : '/[\x00-\x1F]/', $value)) {
        throw new AdminFieldError($key, 'ตรวจความยาวและนำอักขระที่ไม่รองรับออก');
    }
    return $value;
}

function save_media(string $field, string $type, array &$created): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 12 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new AdminFieldError($field, 'อัปโหลดไม่สำเร็จ ไฟล์แต่ละไฟล์ต้องไม่เกิน 12 MB');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $valid = $type === 'jpg'
        ? $mime === 'image/jpeg' && @getimagesize($file['tmp_name']) !== false
        : in_array($mime, ['audio/mpeg', 'audio/mp3'], true);
    if (!$valid) {
        throw new AdminFieldError($field, 'กรุณาเลือกไฟล์ให้ตรงกับประเภทที่ระบุ');
    }
    $directory = __DIR__ . '/media/uploads';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Media directory is not writable.');
    }
    $path = 'media/uploads/' . bin2hex(random_bytes(16)) . '.' . $type;
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $path)) {
        throw new RuntimeException('Could not save uploaded file.');
    }
    $created[] = $path;
    return $path;
}

$fieldError = null;
$error = '';
$id = (string) ($_GET['id'] ?? '');
$lang = (string) ($_GET['lang'] ?? 'th');
$layer = (string) ($_GET['layer'] ?? 'overview');
$tab = $_GET['tab'] ?? ($id !== '' ? 'tour' : 'overview');
$tab = in_array($tab, ['overview', 'tour', 'workflow'], true) ? $tab : 'overview';
$hash = app_config()['admin_password_hash'] ?? '';
if (!is_string($hash) || $hash === '') {
    http_response_code(503);
    $error = 'ยังไม่ได้ตั้งรหัสผ่านผู้ดูแลบนเซิร์ฟเวอร์';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    $action = $_POST['action'] ?? '';
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        $error = 'เซสชันหมดอายุ กรุณาเปิดหน้าใหม่แล้วลองอีกครั้ง';
    } elseif ($action === 'login') {
        if (time() < ($_SESSION['next_login'] ?? 0)) {
            $error = 'กรุณารอสักครู่ก่อนลองใหม่';
        } elseif (password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION = ['admin' => true, 'csrf' => bin2hex(random_bytes(32))];
            header('Location: admin.php', true, 303);
            exit;
        } else {
            $_SESSION['next_login'] = time() + 3;
            $error = 'รหัสผ่านไม่ถูกต้อง';
        }
    } elseif (!empty($_SESSION['admin']) && $action === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php', true, 303);
        exit;
    } elseif (!empty($_SESSION['admin']) && in_array($action, ['save', 'verify', 'publish', 'suspend'], true)) {
        $pdo = db();
        $created = [];
        try {
            $pdo->beginTransaction();
            if ($action !== 'save') {
                if ($labWorkflow !== null) throw new InvalidArgumentException('ใช้ Workflow ราย revision ในห้องทดสอบ');
                $reviewer = field('reviewer', 160);
                $confirmed = $action === 'suspend'
                    ? (($_POST['confirm_suspend'] ?? '') === 'yes')
                    : (($_POST['confirm_publish'] ?? '') === 'yes');
                apply_tour_workflow($pdo, $id, $action, $confirmed, $reviewer);
                $pdo->commit();
                $_SESSION['saved'] = match ($action) {
                    'verify' => 'บันทึกชื่อผู้ตรวจเรียบร้อยแล้ว',
                    'publish' => 'เปิดเผยแพร่จุดนำชมบนหน้าเว็บแล้ว',
                    default => 'ระงับเผยแพร่จุดนำชมแล้ว',
                };
                header('Location: admin.php?tab=workflow', true, 303);
                exit;
            }
            if ($labWorkflow !== null) {
                $guard = $pdo->prepare('SELECT id FROM tour_locations WHERE id=? FOR UPDATE');
                $guard->execute([$id]);
                $guard->fetchColumn();
            }
            $select = $pdo->prepare('SELECT t.location_id FROM tour_translations t JOIN tour_narrations n
                ON n.location_id = t.location_id AND n.lang = t.lang
                WHERE t.location_id = ? AND t.lang = ? AND n.layer = ? FOR UPDATE');
            $select->execute([$id, $lang, $layer]);
            if (!$select->fetchColumn()) {
                throw new InvalidArgumentException('ไม่พบจุด ภาษา หรือระดับที่เลือก');
            }
            $name = field('name', 255);
            $shortName = field('short_name', 255);
            $title = field('title', 255);
            if ($name === '' || $shortName === '' || $title === '') {
                throw new AdminFieldError($name === '' ? 'name' : ($shortName === '' ? 'short_name' : 'title'), 'กรุณากรอกช่องนี้');
            }
            $update = $pdo->prepare('UPDATE tour_translations SET name = ?, short_name = ?, summary = ? WHERE location_id = ? AND lang = ?');
            $update->execute([$name, $shortName, field('summary', 10000, true), $id, $lang]);
            $audio = save_media('audio', 'mp3', $created);
            $update = $pdo->prepare('UPDATE tour_narrations SET title = ?, duration = ?, body = ?, audio_text = ?, audio_path = COALESCE(?, audio_path)
                WHERE location_id = ? AND lang = ? AND layer = ?');
            $update->execute([$title, field('duration', 64), field('body', 10000, true), field('audio_text', 10000, true), $audio, $id, $lang, $layer]);
            $image = save_media('image', 'jpg', $created);
            $hd = save_media('image_hd', 'jpg', $created);
            $thumb = save_media('thumbnail', 'jpg', $created);
            if ($image !== null || $hd !== null || $thumb !== null) {
                $update = $pdo->prepare('UPDATE tour_locations SET image_360 = COALESCE(?, image_360),
                    image_hd = CASE WHEN ? IS NOT NULL THEN ? ELSE COALESCE(?, image_hd) END,
                    thumbnail = COALESCE(?, thumbnail) WHERE id = ?');
                $update->execute([$image, $image, $hd, $hd, $thumb ?? $image, $id]);
            }
            $pdo->prepare('UPDATE tour_location_workflow SET reviewer = NULL, reviewed_at = NULL WHERE location_id = ?')->execute([$id]);
            $pdo->commit();
            $_SESSION['saved'] = 'บันทึกเนื้อหาแล้ว หากเคยผ่านการตรวจ กรุณาบันทึกผลตรวจของฉบับล่าสุด';
            header('Location: admin.php?' . http_build_query(compact('id', 'lang', 'layer')), true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($created as $path) {
                @unlink(__DIR__ . '/' . $path);
            }
            if (!$exception instanceof InvalidArgumentException) {
                error_log(LOG_PREFIX . 'Admin operation failed: ' . get_class($exception));
            }
            if (in_array($action, ['publish', 'verify', 'suspend'], true) && $exception instanceof InvalidArgumentException) http_response_code(409);
            $fieldError = $exception instanceof AdminFieldError ? $exception : null;
            $error = $fieldError ? 'กรุณาแก้ช่องที่ระบุแล้วบันทึกอีกครั้ง' : ($exception instanceof InvalidArgumentException ? $exception->getMessage() : 'บันทึกไม่สำเร็จ กรุณาตรวจการตั้งค่าเซิร์ฟเวอร์');
        }
    } elseif (in_array($action, ['save', 'verify', 'publish', 'suspend'], true)) {
        http_response_code(403);
        $error = 'กรุณาเข้าสู่ระบบผู้ดูแล';
    }
}

$admin = $hash && !empty($_SESSION['admin']);
$saved = $_SESSION['saved'] ?? '';
unset($_SESSION['saved']);
$csrf = h($_SESSION['csrf']);
$points = $reviews = [];
$row = null;
$visitorStats = null;
$reviewCount = 0;
$pointsStatus = $dimensionStats = [];
if ($admin) {
    $pdo = db();
    if (($_GET['download'] ?? '') === 'csv') {
        download_evaluations($pdo);
    }
    if ($tab === 'overview') {
        $pointsStatus = tour_workflow_status($pdo);
        $todayUtc = (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $visitors = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(CASE WHEN last_seen_at >= ? THEN 1 END) AS today
            FROM site_visitors');
        $visitors->execute([$todayUtc]);
        $visitorStats = $visitors->fetch();
        $overall = $pdo->query('SELECT * FROM v_overall_summary')->fetch();
        $reviewCount = (int) $overall['respondents'];
        // Mirror tour_content.php: a stored script is not necessarily available to visitors.
        $media = $pdo->query('SELECT id, thumbnail, image_360, image_hd FROM tour_locations')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $configured = app_config()['ready_narration_langs'] ?? ['th','en'];
        $enabled = array_intersect(SUPPORTED_LANGS, is_array($configured) ? $configured : ['th','en']);
        $present = static function (?string $path): bool {
            return $path && str_starts_with($path, 'img/') && !str_contains($path, '..')
                && is_file(__DIR__ . '/' . $path);
        };
        $narrations = [];
        foreach ($pdo->query('SELECT * FROM tour_narrations') as $chapter) {
            $narrations[$chapter['location_id']][$chapter['lang']][$chapter['layer']] = $chapter;
        }
        $totals = array_fill_keys(SUPPORTED_LANGS, ['stored'=>0, 'shown'=>0, 'files'=>0]);
        $locations = [];
        $visibleCount = $panos = $highRes = 0;
        foreach ($pointsStatus as $point) {
            $key = $point['id'];
            $images = $media[$key] ?? [];
            $point['thumb'] = $present($images['thumbnail'] ?? null) ? $images['thumbnail'] : '';
            $point['pano'] = $present($images['image_360'] ?? null);
            $point['hd'] = $present($images['image_hd'] ?? null);
            $panos += (int)$point['pano'];
            $highRes += (int)$point['hd'];
            $point['shown'] = $point['files'] = 0;
            foreach (SUPPORTED_LANGS as $language) {
                $allowed = [];
                $parts = $narrations[$key][$language] ?? [];
                $published = in_array($language, $enabled, true) && ($labWorkflow !== null || $point['visible']);
                foreach (['overview','deep_dive'] as $depth) {
                    $part = $parts[$depth] ?? [];
                    $filled = trim($part['title'] ?? '') !== '' && trim($part['body'] ?? '') !== '';
                    $totals[$language]['stored'] += (int)$filled;
                    $allowed[$depth] = $published && $filled && ($labWorkflow === null || revision_workflow_allowed($pdo, $part, $labWorkflow));
                }
                if ($labWorkflow !== null && in_array(false, $allowed, true)) $allowed = array_fill_keys(['overview','deep_dive'], false);
                $point['langs'][$language] = array_sum($allowed);
                foreach ($allowed as $depth => $ok) {
                    if (!$ok) continue;
                    ++$point['shown'];
                    ++$totals[$language]['shown'];
                    $audio = trim($parts[$depth]['audio_path'] ?? '');
                    if (in_array($language, ['th', 'en'], true)
                        && preg_match('~^audio/' . $language . '/[\p{L}\p{M}0-9_-]+[.](mp3|wav)$~iu', $audio)
                        && is_file(__DIR__ . '/' . $audio)) {
                        ++$totals[$language]['files'];
                        ++$point['files'];
                    }
                }
            }
            $point['online'] = $labWorkflow === null ? $point['visible'] : $point['shown'] > 0;
            $visibleCount += (int)$point['online'];
            $locations[] = $point;
        }
        $pointCount = count($locations);
        $target = $pointCount * 2;
        $scriptTotal = array_sum(array_column($totals,'stored'));
        $shownTotal = array_sum(array_column($totals,'shown'));
        $fileTotal = array_sum(array_column($totals,'files'));
        $needsReview = $target * count($totals) - $shownTotal;
        $dimensionStats = $pdo->query('SELECT * FROM v_dimension_summary')->fetchAll();
        $allReviews = array_reverse(fetch_evaluations($pdo));
        $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
        $role = (string) ($_GET['role'] ?? '');
        $reviews = array_filter($allReviews, static fn($r) => (!in_array($role, ROLE_KEYS, true) || $role === $r['role_key']) &&
            ($q === '' || mb_stripos($r['name'] . ' ' . $r['feedback'], $q) !== false));
        $itemStats = $pdo->query('SELECT * FROM v_question_summary')->fetchAll();
        $roles = $pdo->query('SELECT * FROM v_respondents_by_role')->fetchAll(PDO::FETCH_KEY_PAIR);
        $bkkTz = new DateTimeZone('Asia/Bangkok');
        $utcTz = new DateTimeZone('UTC');
        $bangkokNow = (new DateTimeImmutable('now', $bkkTz))->format('d/m/Y H:i');
        $todayStartBkk = new DateTimeImmutable('today', $bkkTz);
        $stmtVisWeek = $pdo->prepare('SELECT COUNT(*) FROM site_visitors WHERE last_seen_at >= ? AND last_seen_at < ?');
        $stmtRevWeek = $pdo->prepare('SELECT COUNT(*) FROM evaluations WHERE submitted_at >= ? AND submitted_at < ?');
        $trendWeeks = [];
        for ($w = 3; $w >= 0; $w--) {
            $endBkk = $todayStartBkk->modify('+' . (1 - $w * 7) . ' days');
            $startBkk = $endBkk->modify('-7 days');
            $startUtc = $startBkk->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $endUtc = $endBkk->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $stmtVisWeek->execute([$startUtc, $endUtc]);
            $stmtRevWeek->execute([$startUtc, $endUtc]);
            $trendWeeks[] = [
                'label' => 'สัปดาห์ ' . (4 - $w),
                'visitors' => (int) $stmtVisWeek->fetchColumn(),
                'reviews' => (int) $stmtRevWeek->fetchColumn(),
            ];
        }
    }
    if ($tab === 'workflow') {
        $pointsStatus = tour_workflow_status($pdo);
    } elseif ($tab === 'tour') {
        $points = tour_workflow_status($pdo);
        $id = in_array($id, array_column($points, 'id'), true) ? $id : ($points[0]['id'] ?? '');
        $lang = in_array($lang, SUPPORTED_LANGS, true) ? $lang : 'th';
        $layer = $layer === 'deep_dive' ? $layer : 'overview';
        $select = $pdo->prepare('SELECT t.name, t.short_name, t.summary, n.title, n.duration, n.body, n.audio_text, n.audio_path, p.thumbnail
            FROM tour_translations t JOIN tour_narrations n ON n.location_id = t.location_id AND n.lang = t.lang
            JOIN tour_locations p ON p.id = t.location_id
            WHERE t.location_id = ? AND t.lang = ? AND n.layer = ?');
        $select->execute([$id, $lang, $layer]);
        $row = $select->fetch();
    }
}
function field_error_attrs(?AdminFieldError $error, string $key): string
{
    return $error?->field === $key ? ' aria-invalid="true" aria-describedby="error-' . h($key) . '"' : '';
}

function field_error_hint(?AdminFieldError $error, string $key): string
{
    return $error?->field === $key ? '<span class="field-error" id="error-' . h($key) . '">' . h($error->getMessage()) . '</span>' : '';
}

$roleLabels = ['' => 'ไม่ระบุ', 'tourist' => 'นักท่องเที่ยว', 'student' => 'นักเรียน/นักศึกษา', 'public' => 'ประชาชนทั่วไป', 'expert' => 'ผู้เชี่ยวชาญ'];
$languageLabels = ['th' => 'ไทย', 'en' => 'English', 'zh' => '简体中文'];
$pageTitles = [
    'overview' => 'ภาพรวมเว็บไซต์',
    'tour' => 'จัดการเนื้อหานำชม',
    'workflow' => 'ตรวจเนื้อหาและเผยแพร่',
];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ระบบบริหารจัดการมรดกทางวัฒนธรรมจังหวัดพิษณุโลก</title>
    <link rel="stylesheet" href="css/admin.css?v=17">
    <?php if ($admin && $tab === 'overview'): ?><link rel="stylesheet" href="css/admin-overview.css?v=6"><?php endif; ?>
</head>
<body class="<?= $admin ? 'admin-workspace' : 'admin-login' ?>">
<header class="site-bar">
    <div class="site-bar-inner">
        <a class="brand" href="admin.php"><img class="brand-logo" src="img/admin-logo.png" alt="โลโก้ระบบ" width="42" height="42"><span>ระบบบริหารจัดการมรดกทางวัฒนธรรมจังหวัดพิษณุโลก</span></a>
    </div>
</header>
<main class="shell">
    <?php if ($admin): ?>
    <nav class="workspace-nav" aria-label="หน้าจัดการ">
        <a class="nav-item" href="admin.php" <?= $tab === 'overview' ? 'aria-current="page"' : '' ?>>
            <span class="nav-item-ico" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 3 3 10.5V21h6v-6h6v6h6V10.5L12 3z"/></svg>
            </span>
            <span class="nav-item-text">
                <span class="nav-item-title">ภาพรวมระบบ</span>
                <span class="nav-item-sub">สถิติ · ผลแบบสอบถาม</span>
            </span>
        </a>

        <div class="nav-sec-label">จัดการข้อมูลนำชม</div>
        <a class="nav-item" href="admin.php?tab=tour" <?= $tab === 'tour' ? 'aria-current="page"' : '' ?>>
            <span class="nav-item-ico" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-6-5.3-6-10a6 6 0 1 1 12 0c0 4.7-6 10-6 10z"/><circle cx="12" cy="11" r="2.2"/></svg>
            </span>
            <span class="nav-item-text">
                <span class="nav-item-title">สถานที่และบทบรรยาย</span>
                <span class="nav-item-sub">แก้ไข 6 จุด · 3 ภาษา · ภาพและเสียง</span>
            </span>
        </a>
        <a class="nav-item" href="admin.php?tab=workflow" <?= $tab === 'workflow' ? 'aria-current="page"' : '' ?>>
            <span class="nav-item-ico" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="m8.5 12 2.5 2.5 4.5-5"/></svg>
            </span>
            <span class="nav-item-text">
                <span class="nav-item-title">ตรวจและเผยแพร่</span>
                <span class="nav-item-sub">ตรวจความพร้อม · บันทึกผู้ตรวจ</span>
            </span>
        </a>

        <div class="nav-external">
            <div class="nav-sec-label">ลิงก์หน้าเว็บไซต์</div>
            <a href="index.html" target="_blank" rel="noopener">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg>
                <span>เปิดหน้าเว็บไซต์</span>
                <svg class="nav-ext-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
            </a>
        </div>

        <form method="post" class="nav-logout">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="logout">
            <button class="logout-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span>ออกจากระบบ</span>
            </button>
        </form>
    </nav>
    <?php endif; ?>
    <div class="workspace-content">
    <?php if (!$admin): ?>
    <section class="login-stage" aria-labelledby="workspace-title">
        <div class="login-split">
            <div class="login-brand-pane">
                <svg class="login-art" viewBox="0 0 440 120" fill="currentColor" aria-hidden="true">
                    <path d="M235 120V82l7-14 7 14v38h-14zm-24 0V92l5-9 5 9v28h-10zm48 0V92l5-9 5 9v28h-10zm-76 0v-18h14v18h-14zm92 0v-18h14v18h-14zm46 0V74l4-10 4 10v14h10l6-28 6-26 6 26 6 28h10V74l4-10 4 10v46h-60zM38 120c2-11 7-18 14-20l-2-10c0-6 4-11 10-12 5-1 10 2 13 6 4-4 10-5 15-2 6 3 10 10 11 18l10 2c4 1 6 5 5 9l-2 9H38zm116 0c2-8 7-13 14-14 3-7 9-12 16-12 6 0 11 4 14 10l9 2c3 1 5 4 4 8l-1 6h-56z"/>
                </svg>
                <div class="login-brand-top">
                    <span class="login-logo-ring">
                        <img class="login-logo" src="img/admin-logo.png" alt="โลโก้ระบบ" width="76" height="76">
                    </span>
                    <span class="login-pill">ADMIN PORTAL · 360° VIRTUAL TOUR</span>
                </div>
                <h2>ระบบบริหารจัดการมรดกทางวัฒนธรรมจังหวัดพิษณุโลก</h2>
                <p>ระบบจัดการเนื้อหาแหล่งเรียนรู้เสมือนจริง 360 องศา บทบรรยาย 3 ภาษา และติดตามผลสำรวจความพึงพอใจ</p>
                <ul class="login-features">
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                        <span>จัดการ 6 จุดนำชมเสมือนจริง · 3 ภาษา · ไฟล์เสียง MP3</span>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                        <span>ตรวจสอบความพร้อม บันทึกผู้ตรวจ และควบคุมการเผยแพร่</span>
                    </li>
                    <li>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                        <span>สรุปสถิติผู้เข้าชม ผลแบบสอบถาม และส่งออก CSV</span>
                    </li>
                </ul>
            </div>
            <div class="login-form-pane">
                <div class="login-form-head">
                    <span class="login-lock-ico" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                    </span>
                    <h1 id="workspace-title">เข้าสู่ระบบผู้ดูแล</h1>
                    <p>กรุณากรอกรหัสผ่านผู้ดูแลเพื่อเข้าสู่ระบบจัดการ</p>
                </div>
                <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
                <?php if ($saved): ?><p class="notice" role="status"><?= h($saved) ?></p><?php endif; ?>
                <?php if ($hash): ?>
                <form method="post" class="login-form">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="login">
                    <label class="login-field">
                        <span>รหัสผ่านผู้ดูแล</span>
                        <span class="login-input-wrap">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 2-2 2m-7.6 7.6a5 5 0 1 1-7.1 7.1 5 5 0 0 1 7.1-7.1L15 8l3 3 3-3-3-3"/></svg>
                            <input type="password" name="password" placeholder="กรอกรหัสผ่านผู้ดูแล" required autofocus autocomplete="current-password">
                        </span>
                    </label>
                    <button class="login-submit" type="submit">
                        <span>เข้าสู่ระบบ</span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                    </button>
                </form>
                <?php endif; ?>
                <div class="login-foot">
                    <a class="login-back" href="index.html">← กลับหน้าเว็บไซต์นำชม</a>
                </div>
            </div>
        </div>
    </section>
    <?php else: ?>
    <section class="cover<?= $tab === 'overview' ? ' ov-hero' : '' ?>" aria-labelledby="workspace-title">
        <?php if ($tab === 'overview'): ?>
        <svg class="ov-hero-art" viewBox="0 0 440 120" fill="currentColor" aria-hidden="true">
            <path d="M235 120V82l7-14 7 14v38h-14zm-24 0V92l5-9 5 9v28h-10zm48 0V92l5-9 5 9v28h-10zm-76 0v-18h14v18h-14zm92 0v-18h14v18h-14zm46 0V74l4-10 4 10v14h10l6-28 6-26 6 26 6 28h10V74l4-10 4 10v46h-60zM38 120c2-11 7-18 14-20l-2-10c0-6 4-11 10-12 5-1 10 2 13 6 4-4 10-5 15-2 6 3 10 10 11 18l10 2c4 1 6 5 5 9l-2 9H38zm116 0c2-8 7-13 14-14 3-7 9-12 16-12 6 0 11 4 14 10l9 2c3 1 5 4 4 8l-1 6h-56z"/>
        </svg>
        <div class="ov-hero-main">
            <span class="ov-hero-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/></svg>
            </span>
            <div class="cover-content">
                <h1 id="workspace-title">หน้าหลัก <span class="ov-hero-en">(Admin Dashboard)</span></h1>
                <p>แดชบอร์ดสรุปข้อมูลการใช้งานและผลแบบสอบถาม · ระบบบริหารจัดการมรดกทางวัฒนธรรมจังหวัดพิษณุโลก</p>
            </div>
        </div>
        <div class="ov-hero-side">
            <span class="ov-date-pill">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                <span>สถิติภาพรวม · อัปเดตล่าสุด: <?= h($bangkokNow) ?> น.</span>
            </span>
            <a class="ov-action" href="admin.php?tab=workflow">ตรวจและเผยแพร่เนื้อหา →</a>
        </div>
        <?php else: ?>
        <div class="cover-content">
            <h1 id="workspace-title"><?= h($pageTitles[$tab]) ?></h1>
        </div>
        <?php endif; ?>
    </section>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if ($saved): ?><p class="notice" role="status"><?= h($saved) ?></p><?php endif; ?>
        <?php if ($tab === 'overview'): ?>
        <?php
        $labels = ['th'=>'ไทย','en'=>'อังกฤษ','zh'=>'จีนตัวย่อ'];
        $overallMeanVal = isset($overall['mean']) ? (float) $overall['mean'] : 0.0;
        $overallMeanText = isset($overall['mean']) ? number_format($overallMeanVal, 2) . ' / 5.00' : 'ยังไม่มีคะแนน';

        $chartMax = max(4, (int) (ceil(max(array_merge(array_column($trendWeeks, 'visitors'), array_column($trendWeeks, 'reviews'), [1])) / 4) * 4));
        $xCoords = [54, 134, 214, 294];
        $plotBottom = 154;
        $plotHeight = 134;
        $yFor = static fn(int $val): float => round($plotBottom - ($val / $chartMax) * $plotHeight, 1);
        $visPoints = [];
        $revPoints = [];
        foreach ($trendWeeks as $idx => $wk) {
            $visPoints[] = [$xCoords[$idx], $yFor($wk['visitors'])];
            $revPoints[] = [$xCoords[$idx], $yFor($wk['reviews'])];
        }
        $curvePath = static function (array $pts): string {
            $d = 'M ' . $pts[0][0] . ' ' . $pts[0][1];
            for ($i = 1, $n = count($pts); $i < $n; $i++) {
                $mx = round(($pts[$i - 1][0] + $pts[$i][0]) / 2, 1);
                $d .= ' C ' . $mx . ' ' . $pts[$i - 1][1] . ', ' . $mx . ' ' . $pts[$i][1] . ', ' . $pts[$i][0] . ' ' . $pts[$i][1];
            }
            return $d;
        };
        $visLineD = $curvePath($visPoints);
        $revLineD = $curvePath($revPoints);
        $visAreaD = $visLineD . ' L ' . $visPoints[3][0] . ' ' . $plotBottom . ' L ' . $visPoints[0][0] . ' ' . $plotBottom . ' Z';
        $revAreaD = $revLineD . ' L ' . $revPoints[3][0] . ' ' . $plotBottom . ' L ' . $revPoints[0][0] . ' ' . $plotBottom . ' Z';

        $donutItems = [
            ['th', 'ไทย', '#8b6ce8'],
            ['en', 'อังกฤษ', '#5b8def'],
            ['zh', 'จีน', '#d9a441'],
        ];
        $donutCirc = 326.73;
        $donutOffset = 0.0;
        $donutSegments = [];
        foreach ($donutItems as [$dKey, $dLabel, $dColor]) {
            $dCount = (int) ($totals[$dKey]['stored'] ?? 0);
            $dPct = $scriptTotal > 0 ? round(($dCount / $scriptTotal) * 100, 1) : 0.0;
            $segLen = $scriptTotal > 0 ? ($dCount / $scriptTotal) * $donutCirc : 0.0;
            $drawLen = $segLen > 3 ? round($segLen - 2.2, 2) : round($segLen, 2);
            $donutSegments[] = [
                'key' => $dKey,
                'label' => $dLabel,
                'color' => $dColor,
                'count' => $dCount,
                'pct' => $dPct,
                'dash' => $drawLen . ' ' . $donutCirc,
                'offset' => round(-$donutOffset, 2),
            ];
            $donutOffset += $segLen;
        }

        $dimMap = [];
        $sdMap = [];
        foreach ($dimensionStats as $st) {
            $dimMap[$st['dimension_id']] = isset($st['mean']) ? (float) $st['mean'] : 0.0;
            $sdMap[$st['dimension_id']] = isset($st['sd']) ? (float) $st['sd'] : null;
        }
        $overallSdVal = isset($overall['sd']) ? (float) $overall['sd'] : null;
        $catRows = [
            ['เฉลี่ยโดยรวม', $overallMeanVal, '#e6b33d', 'M12 2l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17l-5.9 3 1.2-6.5L2.5 8.9 9.1 8z', 'เฉลี่ย', $overallSdVal],
            ['การเข้าถึง', $dimMap['accessibility'] ?? 0.0, '#8b6ce8', 'M12 3l2.2 5.2L19.5 9l-4 3.6 1 5.4L12 15.3 7.5 18l1-5.4L4.5 9l5.3-.8z', 'เข้าถึง', $sdMap['accessibility'] ?? null],
            ['เนื้อหา', $dimMap['content'] ?? 0.0, '#5b8def', 'M4 5h16v12H7l-3 3V5zm4 4h8m-8 4h5', 'เนื้อหา', $sdMap['content'] ?? null],
            ['การเล่าเรื่อง', $dimMap['narrative'] ?? 0.0, '#7c5ce6', 'M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm10 0h6v6h-6z', 'เล่าเรื่อง', $sdMap['narrative'] ?? null],
        ];

        $visiblePct = $pointCount > 0 ? (int) round(($visibleCount / $pointCount) * 100) : 0;
        $ringCirc = 150.8;
        $ringLen = round(($visiblePct / 100) * $ringCirc, 1);

        $shortcuts = [
            ['จัดการสถานที่', 'admin.php?tab=tour', 'sc-lavender', 'M9 4 3 7v13l6-3 6 3 6-3V4l-6 3-6-3z M9 4v13 M15 7v13', '#5847d6'],
            ['จัดการสื่อ (ภาพ/เสียง)', 'admin.php?tab=tour#media-stack', 'sc-peach', 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z m3 10 3.5-4 3 3 2.5-2.5L20 15', '#f27024'],
            ['แก้ไขบทบรรยาย', 'admin.php?tab=tour&layer=overview', 'sc-pink', 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z M14 3v5h5 M9 13h4 M9 17h3 M15.5 14.5l3-3 1.5 1.5-3 3-2 .5z', '#5847d6'],
            ['ตรวจและเผยแพร่', 'admin.php?tab=workflow', 'sc-sky', 'M22 2 11 13 M22 2l-7 20-4-9-9-4 20-7z', '#f27024'],
            ['ดูผลแบบสอบถาม', '#evaluation-results', 'sc-mint', 'M5 20v-6 M12 20v-11 M19 20V5', '#5847d6'],
            ['ส่งออกผล CSV', 'admin.php?download=csv', 'sc-violet', 'M12 3v12m-5-5 5 5 5-5M4 17v3h16v-3', '#5847d6'],
        ];
        ?>

        <section class="ov-section" id="audience-heading" aria-labelledby="ov-usage-title">
            <div class="ov-sec-head" id="traffic">
                <span class="ov-sec-ico" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><rect x="3" y="12" width="4" height="9" rx="1.2" opacity=".65"/><rect x="10" y="6" width="4" height="15" rx="1.2"/><rect x="17" y="9" width="4" height="12" rx="1.2" opacity=".8"/></svg>
                </span>
                <h2 id="ov-usage-title">สถิติการใช้งาน</h2>
                <span class="ov-sec-sub">นับยอดการเข้าชมเว็บไซต์ตั้งแต่เปิดใช้งาน</span>
            </div>

            <div class="ov-kpi-grid">
                <a class="ov-box ov-kpi" href="#places">
                    <div class="ov-kpi-left">
                        <span class="ov-kpi-badge ov-badge-purple" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-6 8a6 6 0 0 1 12 0H3zm14-9a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm-1 9h6a5 5 0 0 0-4.2-4.9c.7 1.3 1.1 3 1.2 4.9h-3z" opacity=".85"/></svg>
                        </span>
                        <div class="ov-kpi-meta">
                            <span class="ov-kpi-label">ผู้เข้าชมเว็บไซต์ทั้งหมด</span>
                            <strong class="ov-kpi-val"><?= number_format((int) $visitorStats['total']) ?></strong>
                        </div>
                    </div>
                    <div class="ov-kpi-right">
                        <svg class="ov-spark" viewBox="0 0 112 40" aria-hidden="true">
                            <path d="M6 34 C 24 31, 34 22, 48 24 C 60 25, 70 15, 82 17 C 92 18, 98 10, 106 6" fill="none" stroke="#856be8" stroke-width="2.6" stroke-linecap="round"/>
                            <path d="M100 6 L106 6 L106 12" fill="none" stroke="#856be8" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <small class="ov-kpi-note ov-note-purple">นับแยกตามเบราว์เซอร์</small>
                    </div>
                </a>

                <a class="ov-box ov-kpi" href="#traffic">
                    <div class="ov-kpi-left">
                        <span class="ov-kpi-badge ov-badge-blue" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9zm-7 9a7 7 0 0 1 14 0H5z"/></svg>
                        </span>
                        <div class="ov-kpi-meta">
                            <span class="ov-kpi-label">ผู้เข้าชมวันนี้</span>
                            <strong class="ov-kpi-val"><?= number_format((int) $visitorStats['today']) ?></strong>
                        </div>
                    </div>
                    <div class="ov-kpi-right">
                        <svg class="ov-spark" viewBox="0 0 112 40" aria-hidden="true">
                            <rect x="6" y="24" width="6" height="12" rx="2" fill="#c9bdfa"/>
                            <rect x="17" y="18" width="6" height="18" rx="2" fill="#b7a6f7"/>
                            <rect x="28" y="26" width="6" height="10" rx="2" fill="#d3c9fb"/>
                            <rect x="39" y="12" width="6" height="24" rx="2" fill="#9b84f0"/>
                            <rect x="50" y="20" width="6" height="16" rx="2" fill="#b7a6f7"/>
                            <rect x="61" y="28" width="6" height="8" rx="2" fill="#d3c9fb"/>
                            <rect x="72" y="24" width="6" height="12" rx="2" fill="#c9bdfa"/>
                            <rect x="83" y="15" width="6" height="21" rx="2" fill="#9b84f0"/>
                            <rect x="94" y="19" width="6" height="17" rx="2" fill="#b7a6f7"/>
                            <rect x="105" y="7" width="6" height="29" rx="2" fill="#7c5ce6"/>
                        </svg>
                        <small class="ov-kpi-note ov-note-blue">อัปเดตตามเวลาไทย</small>
                    </div>
                </a>

                <a class="ov-box ov-kpi" href="#evaluation-results">
                    <div class="ov-kpi-left">
                        <span class="ov-kpi-badge ov-badge-gold" aria-hidden="true">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
                        </span>
                        <div class="ov-kpi-meta">
                            <span class="ov-kpi-label">แบบสอบถามที่ได้รับ</span>
                            <strong class="ov-kpi-val"><?= number_format($reviewCount) ?></strong>
                        </div>
                    </div>
                    <div class="ov-kpi-right">
                        <svg class="ov-spark" viewBox="0 0 112 40" aria-hidden="true">
                            <path d="M6 34 C 36 33, 72 28, 106 8" fill="none" stroke="#d59c39" stroke-width="2.6" stroke-linecap="round"/>
                            <circle cx="105" cy="8" r="3" fill="#d59c39"/>
                        </svg>
                        <small class="ov-kpi-note ov-note-gold">เฉลี่ย <?= h($overallMeanText) ?></small>
                    </div>
                </a>
            </div>
        </section>

        <section class="ov-analytics" aria-label="กราฟและสรุปสถานะระบบ">
            <article class="ov-box ov-card-trend">
                <div class="ov-card-head">
                    <span class="ov-card-ico" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M17 7h4v4"/></svg>
                    </span>
                    <h2>สถิติแนวโน้มผู้เข้าชม &amp; การตอบแบบสอบถาม</h2>
                </div>
                <svg class="ov-line-svg" viewBox="0 0 340 192" role="img" aria-label="กราฟแนวโน้มผู้เข้าชมและการตอบแบบสอบถาม 4 สัปดาห์ล่าสุด">
                    <defs>
                        <linearGradient id="ovGradV" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#8b6ce8" stop-opacity="0.28"/>
                            <stop offset="100%" stop-color="#8b6ce8" stop-opacity="0.02"/>
                        </linearGradient>
                        <linearGradient id="ovGradR" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#d69e36" stop-opacity="0.26"/>
                            <stop offset="100%" stop-color="#d69e36" stop-opacity="0.02"/>
                        </linearGradient>
                    </defs>
                    <?php for ($g = 0; $g <= 4; $g++):
                        $gy = round($plotBottom - ($g / 4) * $plotHeight, 1);
                        $gVal = (int) round(($g / 4) * $chartMax);
                    ?>
                    <line x1="40" y1="<?= $gy ?>" x2="318" y2="<?= $gy ?>" stroke="#e7ebf4" stroke-width="1" stroke-dasharray="<?= $g === 0 ? '0' : '3 3' ?>"/>
                    <text x="32" y="<?= $gy + 4 ?>" text-anchor="end" class="ov-svg-axis"><?= $gVal ?></text>
                    <?php endfor; ?>
                    <path d="<?= h($visAreaD) ?>" fill="url(#ovGradV)"/>
                    <path d="<?= h($revAreaD) ?>" fill="url(#ovGradR)"/>
                    <path d="<?= h($revLineD) ?>" fill="none" stroke="#d69e36" stroke-width="2.5" stroke-linecap="round"/>
                    <path d="<?= h($visLineD) ?>" fill="none" stroke="#7b5ee6" stroke-width="2.7" stroke-linecap="round"/>
                    <?php foreach ($trendWeeks as $idx => $wk): ?>
                    <circle cx="<?= $revPoints[$idx][0] ?>" cy="<?= $revPoints[$idx][1] ?>" r="4" fill="#ffffff" stroke="#d69e36" stroke-width="2.4"/>
                    <circle cx="<?= $visPoints[$idx][0] ?>" cy="<?= $visPoints[$idx][1] ?>" r="4.4" fill="#ffffff" stroke="#7b5ee6" stroke-width="2.6"/>
                    <text x="<?= $xCoords[$idx] ?>" y="176" text-anchor="middle" class="ov-svg-axis"><?= h($wk['label']) ?></text>
                    <?php endforeach; ?>
                </svg>
                <div class="ov-chart-legend">
                    <span><i class="ov-dot ov-dot-vis"></i> ผู้เข้าชม</span>
                    <span><i class="ov-dot ov-dot-rev"></i> การตอบแบบสอบถาม</span>
                </div>
            </article>

            <article class="ov-box ov-card-donut" id="languages">
                <div class="ov-card-head ov-head-center">
                    <h2>สัดส่วนบทบรรยาย</h2>
                </div>
                <svg class="ov-donut-svg" viewBox="0 0 150 150" role="img" aria-label="สัดส่วนบทบรรยายทั้ง 3 ภาษา รวม <?= $scriptTotal ?> บท">
                    <circle cx="75" cy="75" r="52" fill="none" stroke="#eff1f8" stroke-width="19"/>
                    <?php foreach ($donutSegments as $seg): ?>
                    <circle cx="75" cy="75" r="52" fill="none" stroke="<?= h($seg['color']) ?>" stroke-width="19" stroke-dasharray="<?= h($seg['dash']) ?>" stroke-dashoffset="<?= $seg['offset'] ?>" transform="rotate(-90 75 75)"/>
                    <?php endforeach; ?>
                    <text x="75" y="68" text-anchor="middle" class="ov-donut-sub">บทบรรยายทั้งหมด</text>
                    <text x="75" y="93" text-anchor="middle" class="ov-donut-num"><?= $scriptTotal ?></text>
                </svg>
                <div class="ov-donut-legend">
                    <?php foreach ($donutSegments as $seg): ?>
                    <div class="ov-donut-item">
                        <span class="ov-donut-lbl"><i class="ov-dot ov-dot-<?= h($seg['key']) ?>"></i><?= h($seg['label']) ?></span>
                        <strong><?= number_format($seg['pct'], 1) ?>%</strong>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="ov-donut-foot">เปิดอ่านบนเว็บ <?= $shownTotal ?>/<?= $scriptTotal ?> บท · ไฟล์ MP3 <?= $fileTotal ?> ไฟล์</p>
            </article>

            <div class="ov-right-col">
                <article class="ov-box ov-card-scores">
                    <div class="ov-card-head">
                        <h2>คะแนนความพึงพอใจแยกตามหมวดหมู่</h2>
                    </div>
                    <div class="ov-scores-body">
                        <div class="ov-score-list">
                            <?php foreach ($catRows as [$cName, $cScore, $cColor, $cPath, $cShort, $cSd]):
                                $cPctWidth = round(min(100, max(0, ($cScore / 5) * 100)) * 1.2, 1);
                            ?>
                            <div class="ov-score-row">
                                <span class="ov-score-title">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="<?= h($cColor) ?>" aria-hidden="true"><path d="<?= h($cPath) ?>"/></svg>
                                    <span><?= h($cName) ?></span>
                                </span>
                                <b><?= number_format($cScore, 2) ?> <small class="ov-sd-tag">(S.D. <?= $cSd === null ? '—' : number_format($cSd, 2) ?>)</small></b>
                                <svg class="ov-mini-bar" viewBox="0 0 120 5" aria-hidden="true">
                                    <rect x="0" y="0" width="120" height="5" rx="2.5" fill="#eef1f8"/>
                                    <rect x="0" y="0" width="<?= $cPctWidth ?>" height="5" rx="2.5" fill="<?= h($cColor) ?>"/>
                                </svg>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <svg class="ov-cat-bars" viewBox="0 0 124 124" aria-hidden="true">
                            <?php for ($gy = 18; $gy <= 98; $gy += 20): ?>
                            <line x1="6" y1="<?= $gy ?>" x2="118" y2="<?= $gy ?>" stroke="#edf0f7" stroke-width="1"/>
                            <?php endfor; ?>
                            <?php foreach ($catRows as $bi => [$cName, $cScore, $cColor, $cPath, $cShort]):
                                $bx = 12 + $bi * 28;
                                $bh = max(6, round(($cScore / 5) * 80, 1));
                                $by = round(98 - $bh, 1);
                            ?>
                            <rect x="<?= $bx ?>" y="18" width="16" height="80" rx="4" fill="#f5f4fc"/>
                            <rect x="<?= $bx ?>" y="<?= $by ?>" width="16" height="<?= $bh ?>" rx="4" fill="<?= h($cColor) ?>"/>
                            <text x="<?= $bx + 8 ?>" y="115" text-anchor="middle" class="ov-svg-axis-sm"><?= h($cShort) ?></text>
                            <?php endforeach; ?>
                        </svg>
                    </div>
                </article>

                <a class="ov-box ov-card-live" href="#places">
                    <div class="ov-live-left">
                        <span class="ov-live-check" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 12 4 4 8-8"/></svg>
                        </span>
                        <div>
                            <span class="ov-live-label">จุดนำชมทั้งหมด / กำลังแสดงบนหน้าเว็บไซต์</span>
                            <strong class="ov-live-num"><?= $visibleCount ?> / <?= $pointCount ?></strong>
                        </div>
                    </div>
                    <svg class="ov-ring-svg" viewBox="0 0 64 64" aria-hidden="true">
                        <circle cx="32" cy="32" r="24" fill="none" stroke="#e2f3ec" stroke-width="6"/>
                        <circle cx="32" cy="32" r="24" fill="none" stroke="#16a37f" stroke-width="6" stroke-linecap="round" stroke-dasharray="<?= $ringLen ?> <?= $ringCirc ?>" transform="rotate(-90 32 32)"/>
                        <text x="32" y="36" text-anchor="middle" class="ov-ring-txt"><?= $visiblePct ?>%</text>
                    </svg>
                </a>
            </div>
        </section>

        <section class="ov-shortcuts" aria-label="เมนูทางลัด">
            <div class="ov-sc-head">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="#f7b731" stroke="#b9770e" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8z"/></svg>
                <h2>เมนูทางลัด</h2>
            </div>
            <div class="ov-sc-grid">
                <?php foreach ($shortcuts as [$scLabel, $scHref, $scTone, $scPath, $scStroke]): ?>
                <a class="ov-sc-card <?= h($scTone) ?>" href="<?= h($scHref) ?>">
                    <span class="ov-sc-ico" aria-hidden="true">
                        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="<?= h($scStroke) ?>" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="<?= h($scPath) ?>"/></svg>
                    </span>
                    <span class="ov-sc-label"><?= h($scLabel) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php
        $evalMean = $overall['mean'] ?? null;
        $evalNumber = static fn($v) => $v === null ? '—' : number_format((float) $v, 2);
        $dimensions = [
            'accessibility' => 'การเข้าถึงและใช้งานระบบ',
            'content' => 'เนื้อหาและเสียงบรรยาย',
            'narrative' => 'การเล่าเรื่องแบบสองระดับ',
        ];
        $dimStatsMap = array_column($dimensionStats, null, 'dimension_id');
        $roleColors = ['#6356dc', '#159c91', '#ed923d', '#d35b90'];
        $roleArcs = [];
        $roleOffset = 0.0;
        foreach (array_values($roles) as $idx => $amount) {
            $portion = 100 * $amount / max(1, $reviewCount);
            $roleArcs[] = [$roleColors[$idx % 4], round($portion, 2), round($roleOffset, 2)];
            $roleOffset += $portion;
        }
        $evalLevel = match (true) {
            $evalMean === null => 'ยังไม่มีคะแนน',
            $evalMean >= 4.51 => 'มากที่สุด',
            $evalMean >= 3.51 => 'มาก',
            $evalMean >= 2.51 => 'ปานกลาง',
            $evalMean >= 1.51 => 'น้อย',
            default => 'น้อยที่สุด',
        };
        ?>
        <section class="ov-eval-wrap" id="evaluation-results" aria-labelledby="ov-eval-title">
            <div class="ov-eval-head">
                <div class="ov-eval-head-left">
                    <span class="ov-sec-ico" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
                    </span>
                    <div>
                        <h2 id="ov-eval-title">ผลสำรวจความพึงพอใจและข้อมูลวิจัย</h2>
                        <p class="ov-sec-sub">สรุปค่าทางสถิติรายด้าน รายข้อ 15 ข้อ และข้อเสนอแนะทั้งหมด</p>
                    </div>
                </div>
                <a class="ov-eval-csv" href="admin.php?download=csv">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                    <span>ดาวน์โหลด CSV ทั้งหมด</span>
                </a>
            </div>

            <div class="ov-eval-summary">
                <article class="ov-box ov-role-card">
                    <div class="ov-title"><h2>สัดส่วนกลุ่มผู้ตอบแบบสอบถาม</h2></div>
                    <div class="ov-role-body">
                        <div class="ov-role-ring">
                            <svg viewBox="0 0 100 100" role="img" aria-label="สัดส่วนกลุ่มผู้ตอบแบบสอบถาม <?= number_format($reviewCount) ?> รายการ">
                                <circle cx="50" cy="50" r="42" fill="none" stroke="#eef1f8" stroke-width="13"/>
                                <?php foreach ($roleArcs as [$rColor, $rPortion, $rStart]): ?>
                                <circle cx="50" cy="50" r="42" pathLength="100" fill="none" stroke="<?= h($rColor) ?>" stroke-width="13" stroke-dasharray="<?= $rPortion ?> 100" stroke-dashoffset="<?= -$rStart ?>" transform="rotate(-90 50 50)"/>
                                <?php endforeach; ?>
                                <text x="50" y="49" text-anchor="middle" class="ov-role-num"><?= number_format($reviewCount) ?></text>
                                <text x="50" y="64" text-anchor="middle" class="ov-role-sub">รายการ</text>
                            </svg>
                        </div>
                        <div class="ov-role-legend">
                            <?php if (!$reviewCount): ?><p>ยังไม่มีแบบสอบถาม</p><?php endif; ?>
                            <?php $rIdx = 0; foreach ($roles as $rKey => $rAmount): ?>
                            <div class="ov-role-row">
                                <span class="ov-role-name">
                                    <svg width="10" height="10" aria-hidden="true"><circle cx="5" cy="5" r="5" fill="<?= h($roleColors[$rIdx++ % 4]) ?>"/></svg>
                                    <span><?= h($roleLabels[$rKey] ?? $rKey) ?></span>
                                </span>
                                <b><?= (int) $rAmount ?> คน <small>(<?= number_format(100 * $rAmount / max(1, $reviewCount), 1) ?>%)</small></b>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </article>
            </div>

            <details class="ov-box ov-eval-items">
                <summary>สถิติรายข้อครบ <?= count($itemStats) ?> ข้อ <small>(ค่าเฉลี่ย และ S.D. สำหรับงานวิจัย)</small></summary>
                <div class="table-wrap ov-items-wrap" tabindex="0" aria-label="ตารางสถิติรายข้อ">
                    <table class="ov-eval-items-table">
                        <thead><tr><th>ด้าน</th><th>ข้อ</th><th>จำนวนคำตอบ</th><th>ค่าเฉลี่ย</th><th>S.D.</th></tr></thead>
                        <tbody>
                        <?php foreach ($itemStats as $itemRow): ?>
                            <tr>
                                <td><?= h($dimensions[$itemRow['dimension_id']] ?? $itemRow['dimension_id']) ?></td>
                                <td>ข้อ <?= (int) $itemRow['question_no'] ?></td>
                                <td><?= (int) $itemRow['respondents'] ?></td>
                                <td><?= $evalNumber($itemRow['mean']) ?></td>
                                <td><?= $evalNumber($itemRow['sd']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$itemStats): ?><tr><td colspan="5">ยังไม่มีคะแนนรายข้อ</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </details>

            <article class="ov-box ov-eval-list">
                <div class="ov-eval-list-head">
                    <div class="ov-eval-list-title">
                        <h3>รายการแบบสอบถามทั้งหมด</h3>
                        <span class="ov-count-pill"><?= count($reviews) ?> จาก <?= $reviewCount ?> รายการ</span>
                    </div>
                    <small>เวลาประเทศไทย</small>
                </div>

                <form class="ov-eval-filters" method="get" action="admin.php#evaluation-results">
                    <label>ค้นชื่อหรือข้อเสนอแนะ
                        <input name="q" placeholder="พิมพ์ชื่อหรือคำในข้อเสนอแนะ" maxlength="100" value="<?= h($q) ?>">
                    </label>
                    <label>กลุ่มผู้ตอบ
                        <select name="role">
                            <option value="">ทั้งหมด</option>
                            <?php foreach (ROLE_KEYS as $rKey): ?>
                            <option value="<?= h($rKey) ?>" <?= $rKey === $role ? 'selected' : '' ?>><?= h($roleLabels[$rKey] ?? $rKey) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="filter-actions">
                        <button type="submit">ค้นหา</button>
                        <?php if ($q !== '' || $role !== ''): ?><a href="admin.php#evaluation-results">ล้างตัวกรอง</a><?php endif; ?>
                    </div>
                </form>

                <div class="table-wrap ov-eval-table-wrap">
                    <table class="ov-eval-table">
                        <thead>
                            <tr><th>วันเวลา</th><th>ชื่อ</th><th>กลุ่มผู้ตอบ</th><th>คะแนน</th><th>ข้อเสนอแนะ</th></tr>
                        </thead>
                        <tbody>
                        <?php if (!$reviews): ?>
                            <tr><td colspan="5"><?= $q !== '' || $role !== '' ? 'ไม่พบรายการตามตัวกรอง' : 'ยังไม่มีผู้ส่งแบบสอบถาม' ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($reviews as $review):
                            $flatScores = [];
                            foreach ($review['scores'] as $scArr) {
                                foreach ($scArr as $scVal) {
                                    $flatScores[] = (int) $scVal;
                                }
                            }
                            $rowAvg = $flatScores ? array_sum($flatScores) / count($flatScores) : null;
                            $filledStars = $rowAvg !== null ? (int) round($rowAvg) : 0;
                        ?>
                            <tr>
                                <td data-label="วันเวลา"><?= h((new DateTimeImmutable($review['timestamp']))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i')) ?></td>
                                <td data-label="ชื่อ"><?= h($review['name']) ?></td>
                                <td data-label="กลุ่มผู้ตอบ"><span class="ov-role-pill"><?= h($roleLabels[$review['role_key']] ?? $review['role_key']) ?></span></td>
                                <td data-label="คะแนน">
                                    <div class="ov-rating-cell">
                                        <span><?= $rowAvg !== null ? 'คะแนน ' . number_format($rowAvg, 2) : 'ส่งแล้ว' ?></span>
                                        <span class="ov-stars" aria-hidden="true">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="<?= $s <= $filledStars ? '#e6b33d' : '#dde3ef' ?>"><path d="M12 2l3 6.2 6.8 1-4.9 4.7 1.2 6.7L12 17.4l-6.1 3.2 1.2-6.7L2.2 9.2l6.8-1z"/></svg>
                                            <?php endfor; ?>
                                        </span>
                                    </div>
                                    <details class="ov-row-scores">
                                        <summary>ดูคะแนนรายข้อ</summary>
                                        <?php foreach ($review['scores'] as $dimension => $scores): ?>
                                            <div><?= h($dimensions[$dimension] ?? $dimension) ?> · <?= h(implode(', ', $scores)) ?></div>
                                        <?php endforeach; ?>
                                    </details>
                                </td>
                                <td class="feedback" data-label="ข้อเสนอแนะ"><?= h($review['feedback'] !== '' ? $review['feedback'] : '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>

        <section class="ov-box ov-places" id="places">
            <div class="ov-title">
                <h2>สถานะจุดนำชมทั้ง <?= $pointCount ?> จุด</h2>
                <a href="admin.php?tab=tour">จัดการเนื้อหาทั้งหมด →</a>
            </div>
            <p>เลือกสถานที่เพื่อแก้ไขภาพ 360° ไฟล์เสียง MP3 และบทบรรยาย</p>
            <?php if (!$locations): ?><p>ยังไม่มีจุดนำชม</p><?php endif; ?>
            <div class="ov-places-grid">
            <?php foreach ($locations as $point): ?>
            <a class="ov-place" href="admin.php?<?= h(http_build_query(['tab'=>'tour','id'=>$point['id']])) ?>">
                <?php if ($point['thumb']): ?><img alt="" src="<?= h($point['thumb']) ?>"><?php else: ?><span class="ov-placeholder">360°</span><?php endif; ?>
                <div><b><?= h($point['name']) ?></b>
                <small><?= !$point['pano'] ? 'ขาดภาพ 360°' : ($point['hd'] ? '360° + HD' : '360° ไม่มี HD') ?> · เปิดอ่าน <?= $point['shown'] ?> บท · ไฟล์เสียง MP3 <?= $point['files'] ?>/4</small></div>
                <span class="ov-tag <?= $point['online'] ? '' : 'ov-warn' ?>"><?= $point['online'] ? 'แสดงอยู่' : 'ไม่แสดง' ?></span><span aria-hidden="true">›</span>
            </a>
            <?php endforeach; ?>
            </div>
            <?php if (tour_demo_enabled()): ?><p>สถานะการแสดงผลอ้างอิงโหมดสาธิตในเครื่อง</p><?php endif; ?>
        </section>
        <?php elseif ($tab === 'workflow'): ?>
        <?php
        $wfTotal = count($pointsStatus);
        $wfPublished = 0;
        $wfReadyChapters = 0;
        $wfTotalChapters = 0;
        foreach ($pointsStatus as $pt) {
            if ($pt['visible'] || (int) $pt['is_public'] === 1) {
                ++$wfPublished;
            }
            foreach ($pt['chapters'] as $ch) {
                ++$wfTotalChapters;
                if (str_starts_with($ch['language_status'], 'ผ่านการตรวจแล้ว')) {
                    ++$wfReadyChapters;
                }
            }
        }
        $wfBlockers = tour_production_blockers();
        ?>
        <section class="panel workflow-panel">
            <div class="panel-heading">
                <div>
                    <h2>ความพร้อมของจุดนำชม</h2>
                    <p>ตรวจสอบสถานะบทบรรยายทั้ง 3 ภาษา บันทึกผู้ตรวจ และควบคุมการเผยแพร่ของแต่ละจุดนำชม</p>
                </div>
            </div>

            <div class="wf-summary" aria-label="สรุปความพร้อมทั้งหมด">
                <div class="wf-sum-card wf-sum-green">
                    <span class="wf-sum-label">กำลังเผยแพร่บนเว็บ</span>
                    <strong class="wf-sum-val"><?= $wfPublished ?> / <?= $wfTotal ?> จุด</strong>
                    <small>เปิดให้ผู้เข้าชมดูบนเว็บไซต์</small>
                </div>
                <div class="wf-sum-card wf-sum-purple">
                    <span class="wf-sum-label">บทบรรยายผ่านตรวจแล้ว</span>
                    <strong class="wf-sum-val"><?= $wfReadyChapters ?> / <?= $wfTotalChapters ?> บท</strong>
                    <small>ไทยและอังกฤษพร้อมใช้</small>
                </div>
                <div class="wf-sum-card wf-sum-amber">
                    <span class="wf-sum-label">รายการที่รอดำเนินการ</span>
                    <strong class="wf-sum-text"><?= h(implode(' · ', $wfBlockers)) ?></strong>
                    <small>ยังไม่เปิดแสดงบนหน้าเว็บ</small>
                </div>
            </div>

            <div class="wf-list" id="workflow-list">
            <?php foreach ($pointsStatus as $idx => $point):
                $isLive = $point['visible'] || (int) $point['is_public'] === 1;
                $byLang = ['th' => [], 'en' => [], 'zh' => []];
                foreach ($point['chapters'] as $ch) {
                    $byLang[$ch['lang']][$ch['layer']] = $ch;
                }
            ?>
                <article class="wf-card phase2-workflow-item">
                    <div class="wf-card-head">
                        <div class="wf-card-title">
                            <span class="wf-num" aria-hidden="true"><?= $idx + 1 ?></span>
                            <div>
                                <h3><a href="admin.php?<?= h(http_build_query(['tab' => 'tour', 'id' => $point['id']])) ?>"><?= h($point['name']) ?></a></h3>
                                <p class="wf-reviewer-line"><?php if (!empty($point['reviewer'])): ?>ผู้ตรวจล่าสุด: <strong><?= h($point['reviewer']) ?></strong><?php if (!empty($point['reviewed_at'])): ?> · <?= h((new DateTimeImmutable($point['reviewed_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i')) ?> น.<?php endif; ?><?php else: ?>ยังไม่ได้บันทึกชื่อผู้ตรวจ<?php endif; ?></p>
                            </div>
                        </div>
                        <div class="wf-card-actions">
                            <span class="<?= $isLive ? 'wf-pill-live' : 'wf-pill-off' ?>"><?= $isLive ? 'กำลังเผยแพร่' : 'ระงับเผยแพร่' ?></span>
                            <a class="wf-edit-link" href="admin.php?<?= h(http_build_query(['tab' => 'tour', 'id' => $point['id']])) ?>">แก้ไขเนื้อหา →</a>
                        </div>
                    </div>

                    <div class="wf-lang-grid">
                        <?php foreach (SUPPORTED_LANGS as $lCode):
                            $ov = $byLang[$lCode]['overview'] ?? null;
                            $dd = $byLang[$lCode]['deep_dive'] ?? null;
                            $langReady = $ov && $dd
                                && str_starts_with($ov['language_status'], 'ผ่านการตรวจแล้ว')
                                && str_starts_with($dd['language_status'], 'ผ่านการตรวจแล้ว');
                            $hasMp3 = $ov && $dd
                                && str_contains($ov['audio'], 'MP3')
                                && str_contains($dd['audio'], 'MP3');
                        ?>
                        <div class="wf-lang-chip <?= $langReady ? 'is-ready' : 'is-pending' ?>">
                            <div class="wf-chip-top">
                                <strong><?= h($languageLabels[$lCode]) ?></strong>
                                <span class="wf-chip-state"><?= $langReady ? 'พร้อมใช้ ✓' : 'รอตรวจ ⏳' ?></span>
                            </div>
                            <small><?= $langReady ? ($hasMp3 ? 'ภาพรวม + เชิงลึก · ไฟล์เสียง MP3' : 'ภาพรวม + เชิงลึก · เสียงเบราว์เซอร์') : 'รอตรวจหลักภาษา · ยังไม่เปิดแสดง' ?></small>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <details class="wf-details">
                        <summary>ดูรายละเอียดรายบท (<?= count($point['chapters']) ?> บท)</summary>
                        <div class="table-wrap wf-table-wrap" tabindex="0" aria-label="สถานะบทบรรยาย">
                            <table class="wf-table">
                                <thead><tr><th>ภาษา</th><th>ระดับ</th><th>สถานะการตรวจ</th><th>ระบบเสียง</th></tr></thead>
                                <tbody>
                                <?php foreach ($point['chapters'] as $chapter):
                                    $chOk = str_starts_with($chapter['language_status'], 'ผ่านการตรวจแล้ว');
                                    $chMp3 = str_contains($chapter['audio'], 'MP3');
                                ?>
                                    <tr>
                                        <td><?= h($languageLabels[$chapter['lang']]) ?></td>
                                        <td><?= $chapter['layer'] === 'overview' ? 'ระดับภาพรวม' : 'ระดับเชิงลึก' ?></td>
                                        <td><span class="<?= $chOk ? 'wf-badge-ok' : 'wf-badge-wait' ?>"><?= $chOk ? 'ผ่านการตรวจแล้ว' : h($chapter['language_status']) ?></span></td>
                                        <td><?= $chMp3 ? 'ไฟล์เสียง MP3 พร้อมใช้' : h($chapter['audio']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>

                    <?php if ($labWorkflow !== null) require __DIR__ . '/api/revision_workflow_panel.php'; ?>
                    <?php if ($labWorkflow === null): ?>
                    <div class="wf-controls">
                        <form method="post" class="workflow-form wf-reviewer-row" action="admin.php?<?= h(http_build_query(['tab' => 'workflow', 'id' => $point['id']])) ?>">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="verify">
                            <label>ชื่อผู้ตรวจ <input name="reviewer" value="<?= h($point['reviewer'] ?? '') ?>" maxlength="160" placeholder="ระบุชื่อผู้ตรวจ เช่น ผู้เชี่ยวชาญ / ผู้วิจัย" required></label>
                            <button type="submit">บันทึกชื่อผู้ตรวจ</button>
                        </form>
                        <?php if ($isLive): ?>
                        <form method="post" class="workflow-form wf-toggle-bar is-suspend" action="admin.php?<?= h(http_build_query(['tab' => 'workflow', 'id' => $point['id']])) ?>">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="suspend">
                            <label><input type="checkbox" name="confirm_suspend" value="yes" required> ยืนยันระงับเผยแพร่จุดนี้บนหน้าเว็บ</label>
                            <button class="secondary">ระงับเผยแพร่</button>
                        </form>
                        <?php else: ?>
                        <form method="post" class="workflow-form wf-toggle-bar is-publish" action="admin.php?<?= h(http_build_query(['tab' => 'workflow', 'id' => $point['id']])) ?>">
                            <input type="hidden" name="csrf" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="publish">
                            <label><input type="checkbox" name="confirm_publish" value="yes" required> ยืนยันเปิดเผยแพร่จุดนี้กลับขึ้นหน้าเว็บ</label>
                            <button>เปิดเผยแพร่กลับ</button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            </div>
        </section>
        <?php else: ?>
        <form method="get" class="panel picker">
            <input type="hidden" name="tab" value="tour">
            <div class="panel-heading"><div><h2>เลือกเนื้อหา</h2><p>ระบุจุดนำชม ภาษา และระดับที่จะจัดการ (แก้ไขเฉพาะ 6 จุดนำชมเดิม)</p></div></div>
            <div class="filters">
            <label>จุดนำชม<select name="id">
                <?php foreach ($points as $point): ?><option value="<?= h($point['id']) ?>" <?= $id === $point['id'] ? 'selected' : '' ?>><?= h($point['name']) ?><?= $point['visible'] ? '' : ' (ไม่แสดง)' ?></option><?php endforeach; ?>
            </select></label>
            <label>ภาษา<select name="lang">
                <?php foreach (['th' => 'ไทย', 'en' => 'English', 'zh' => '中文'] as $key => $label): ?><option value="<?= h($key) ?>" <?= $lang === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
            </select></label>
            <label>ระดับ<select name="layer">
                <option value="overview" <?= $layer === 'overview' ? 'selected' : '' ?>>ระดับภาพรวม (Overview)</option>
                <option value="deep_dive" <?= $layer === 'deep_dive' ? 'selected' : '' ?>>ระดับเชิงลึก (Deep Dive)</option>
            </select></label>
                <button>เปิดบทบรรยาย</button>
            </div>
        </form>
        <?php if ($row): ?>
        <?php $formValues = $error && ($_POST['action'] ?? '') === 'save' ? array_replace($row, array_intersect_key(array_filter($_POST, 'is_string'), array_flip(['name', 'short_name', 'summary', 'title', 'duration', 'body', 'audio_text']))) : $row; ?>
        <form method="post" class="editor" enctype="multipart/form-data" action="admin.php?<?= h(http_build_query(compact('id', 'lang', 'layer'))) ?>">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="save">
            <div class="editor-grid">
            <section class="panel text-panel">
            <div class="panel-heading">
                <div><h2><?= h($row['name']) ?></h2><p><?= h(['th' => 'ไทย', 'en' => 'English', 'zh' => '中文'][$lang]) ?> <span aria-hidden="true">·</span> <?= $layer === 'overview' ? 'ระดับภาพรวม (Overview)' : 'ระดับเชิงลึก (Deep Dive)' ?></p></div>
            </div>
            <fieldset class="fields"><legend>ข้อมูลสถานที่</legend>
                <label>ชื่อจุดนำชม <input name="name"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'name') ?> value="<?= h($formValues['name']) ?>" maxlength="255" required><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'name') ?></label>
                <label>ชื่อย่อ <input name="short_name"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'short_name') ?> value="<?= h($formValues['short_name']) ?>" maxlength="255" required><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'short_name') ?></label>
                <label class="wide">คำอธิบายจุดนำชม <textarea name="summary"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'summary') ?> maxlength="10000"><?= h($formValues['summary']) ?></textarea><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'summary') ?></label>
            </fieldset><fieldset class="fields"><legend>บทบรรยาย</legend>
                <label>หัวข้อบทบรรยาย <input name="title"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'title') ?> value="<?= h($formValues['title']) ?>" maxlength="255" required><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'title') ?></label>
                <label>ระยะเวลาโดยประมาณ <input name="duration"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'duration') ?> value="<?= h($formValues['duration']) ?>" maxlength="64"><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'duration') ?></label>
                <label class="wide">บทบรรยายที่แสดง <textarea name="body"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'body') ?> rows="6" maxlength="10000"><?= h($formValues['body']) ?></textarea><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'body') ?></label>
                <label class="wide">ข้อความที่ใช้สร้างเสียง <textarea name="audio_text"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'audio_text') ?> rows="6" maxlength="10000"><?= h($formValues['audio_text']) ?></textarea><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'audio_text') ?></label>
            </fieldset>
            </section>
            <aside class="media-stack" id="media-stack" aria-label="ภาพและเสียง">
            <section class="panel sound-panel">
                <div class="panel-heading"><div><h2>เสียงบรรยาย</h2><p>ไฟล์ MP3 รุ่นเดิม ใช้เปิดฟังอ้างอิงเท่านั้น</p></div></div>
                <?php if ($row['audio_path']): ?><audio controls preload="none" src="<?= h($row['audio_path']) ?>" aria-label="คลิป MP3 รุ่นเดิม"></audio><?php endif; ?>
                <label>เปลี่ยนไฟล์ MP3 รุ่นเดิม (.mp3) <input type="file" name="audio"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'audio') ?> accept=".mp3,audio/mpeg"><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'audio') ?></label>
            </section>
            <section class="panel image-panel">
                <div class="panel-heading"><div><h2>ภาพจุดนำชม</h2><p>ใช้ร่วมกันทุกภาษาและระดับ</p></div></div>
                <img class="scene-preview" src="<?= h($row['thumbnail']) ?>" alt="<?= h($row['name']) ?>" loading="lazy">
                <label>ภาพหลัก (.jpg) <input type="file" name="image"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'image') ?> accept=".jpg,.jpeg,image/jpeg"><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'image') ?></label>
                <label>ภาพความละเอียดสูง (.jpg) <input type="file" name="image_hd"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'image_hd') ?> accept=".jpg,.jpeg,image/jpeg"><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'image_hd') ?></label>
                <label>ภาพย่อ (.jpg) <input type="file" name="thumbnail"<?= field_error_attrs(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'thumbnail') ?> accept=".jpg,.jpeg,image/jpeg"><?= field_error_hint(($_POST['action'] ?? '') === 'save' ? $fieldError : null, 'thumbnail') ?></label>
                <p class="hint">ถ้าเปลี่ยนภาพหลักโดยไม่เลือกภาพ HD ระบบจะใช้ภาพหลักในทุกอุปกรณ์</p>
            </section>
            </aside>
            </div>
            <div class="publish-bar">
                <?php $public = (bool) array_column($points, 'visible', 'id')[$id]; ?>
                <p><?= $public ? 'การเปลี่ยนแปลงจะปรากฏบนหน้าเว็บหลังโหลดหน้าใหม่' : 'การเผยแพร่จริงรอหลักฐานตรวจภาษาและทดสอบเสียง' ?></p>
                <button><?= $public ? 'บันทึกและอัปเดตหน้าเว็บ' : 'บันทึกฉบับร่าง' ?></button>
            </div>
        </form>
        <?php else: ?><p>ยังไม่มีข้อมูลนำชม โปรดตรวจสอบจุดนำชมที่เลือก</p><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</main>
</body>
</html>
