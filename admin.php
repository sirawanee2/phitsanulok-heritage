<?php
declare(strict_types=1);
require __DIR__ . '/api/bootstrap.php';
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; media-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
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

function field(string $key, int $max, bool $multiline = false): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (mb_strlen($value) > $max || str_contains($value, '<') || str_contains($value, '>')
        || preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F]/' : '/[\x00-\x1F]/', $value)) {
        throw new InvalidArgumentException('กรุณาตรวจสอบข้อความในช่อง ' . $key);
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
        throw new InvalidArgumentException('อัปโหลดไม่สำเร็จ ไฟล์แต่ละไฟล์ต้องไม่เกิน 12 MB');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $valid = $type === 'jpg'
        ? $mime === 'image/jpeg' && @getimagesize($file['tmp_name']) !== false
        : in_array($mime, ['audio/mpeg', 'audio/mp3'], true);
    if (!$valid) {
        throw new InvalidArgumentException('กรุณาเลือกไฟล์ JPEG หรือ MP3 ให้ตรงกับช่องอัปโหลด');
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

$error = '';
$id = (string) ($_GET['id'] ?? '');
$lang = (string) ($_GET['lang'] ?? 'th');
$layer = (string) ($_GET['layer'] ?? 'overview');
$tab = ($_GET['tab'] ?? '') === 'reviews' ? 'reviews' : 'tour';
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
    } elseif (!empty($_SESSION['admin']) && $action === 'save') {
        $pdo = db();
        $created = [];
        try {
            $pdo->beginTransaction();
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
                throw new InvalidArgumentException('กรุณาระบุชื่อจุด ชื่อย่อ และหัวข้อบทบรรยาย');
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
            $pdo->commit();
            $_SESSION['saved'] = true;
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
                error_log(LOG_PREFIX . $exception->getMessage());
            }
            $error = $exception instanceof InvalidArgumentException ? $exception->getMessage() : 'บันทึกไม่สำเร็จ กรุณาตรวจการตั้งค่าเซิร์ฟเวอร์';
        }
    }
}

$admin = $hash && !empty($_SESSION['admin']);
$saved = !empty($_SESSION['saved']);
unset($_SESSION['saved']);
$csrf = h($_SESSION['csrf']);
$points = $reviews = [];
$row = null;
if ($admin) {
    $pdo = db();
    if ($tab === 'reviews') {
        $reviews = array_reverse(fetch_evaluations($pdo));
    } else {
        $points = $pdo->query("SELECT p.id, t.name FROM tour_locations p JOIN tour_translations t
            ON t.location_id = p.id AND t.lang = 'th' ORDER BY p.display_order, p.id")->fetchAll();
        $id = in_array($id, array_column($points, 'id'), true) ? $id : ($points[0]['id'] ?? '');
        $lang = in_array($lang, SUPPORTED_LANGS, true) ? $lang : 'th';
        $layer = $layer === 'deep_dive' ? $layer : 'overview';
        $select = $pdo->prepare('SELECT t.name, t.short_name, t.summary, n.title, n.duration, n.body, n.audio_text, n.audio_path
            FROM tour_translations t JOIN tour_narrations n ON n.location_id = t.location_id AND n.lang = t.lang
            WHERE t.location_id = ? AND t.lang = ? AND n.layer = ?');
        $select->execute([$id, $lang, $layer]);
        $row = $select->fetch();
    }
}
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>จัดการระบบนำชมพระราชวังจันทน์</title>
    <link rel="stylesheet" href="css/admin.css">
</head>
<body>
<main>
    <header><a href="index.html">พระราชวังจันทน์</a><h1>จัดการระบบนำชม</h1></header>
    <?php if ($error): ?><p class="error" role="alert"><?= h($error) ?></p><?php endif; ?>
    <?php if ($saved): ?><p class="notice" role="status">บันทึกและเผยแพร่การเปลี่ยนแปลงแล้ว</p><?php endif; ?>
    <?php if (!$admin): ?>
        <?php if ($hash): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="login">
            <label>รหัสผ่านผู้ดูแล <input type="password" name="password" required autocomplete="current-password"></label>
            <button>เข้าสู่ระบบ</button>
        </form>
        <?php endif; ?>
    <?php else: ?>
        <nav aria-label="หน้าจัดการ">
            <a href="admin.php" <?= $tab === 'tour' ? 'aria-current="page"' : '' ?>>เนื้อหานำชม</a>
            <a href="admin.php?tab=reviews" <?= $tab === 'reviews' ? 'aria-current="page"' : '' ?>>ผลประเมิน</a>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="logout">
                <button class="secondary">ออกจากระบบ</button>
            </form>
        </nav>
        <?php if ($tab === 'reviews'): ?>
        <h2>ผลประเมินจาก MySQL</h2>
        <p>จำนวน <?= count($reviews) ?> รายการ · เวลาแสดงเป็นเวลาประเทศไทย</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>วันเวลา</th><th>ชื่อ</th><th>กลุ่มผู้ตอบ</th><th>คะแนน</th><th>ข้อเสนอแนะ</th></tr></thead>
                <tbody>
                <?php foreach ($reviews as $review): ?>
                    <tr>
                        <td><?= h((new DateTimeImmutable($review['timestamp']))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d H:i:s')) ?></td>
                        <td><?= h($review['name']) ?></td>
                        <td><?= h(['tourist' => 'นักท่องเที่ยว', 'student' => 'นักเรียน/นักศึกษา', 'public' => 'ประชาชนทั่วไป', 'expert' => 'ผู้เชี่ยวชาญ'][$review['role_key']] ?? '') ?></td>
                        <td>
                            <details><summary>คะแนนรายข้อ</summary>
                            <?php foreach ($review['scores'] as $dimension => $scores): ?>
                                <div><?= h($dimension) ?> · <?= h(implode(', ', $scores)) ?></div>
                            <?php endforeach; ?>
                            </details>
                        </td>
                        <td class="feedback"><?= h($review['feedback']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <form method="get" class="filters">
            <label>จุดนำชม<select name="id">
                <?php foreach ($points as $point): ?><option value="<?= h($point['id']) ?>" <?= $id === $point['id'] ? 'selected' : '' ?>><?= h($point['name']) ?></option><?php endforeach; ?>
            </select></label>
            <label>ภาษา<select name="lang">
                <?php foreach (['th' => 'ไทย', 'en' => 'English', 'zh' => '中文'] as $key => $label): ?><option value="<?= h($key) ?>" <?= $lang === $key ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
            </select></label>
            <label>ระดับ<select name="layer">
                <option value="overview" <?= $layer === 'overview' ? 'selected' : '' ?>>ข้อมูลทั่วไป</option>
                <option value="deep_dive" <?= $layer === 'deep_dive' ? 'selected' : '' ?>>ข้อมูลเจาะลึก</option>
            </select></label>
            <button>เปิดรายการ</button>
        </form>
        <?php if ($row): ?>
        <form method="post" enctype="multipart/form-data" action="admin.php?<?= h(http_build_query(compact('id', 'lang', 'layer'))) ?>">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="save">
            <h2><?= h($row['name']) ?> · <?= h($lang) ?> · <?= $layer === 'overview' ? 'ข้อมูลทั่วไป' : 'ข้อมูลเจาะลึก' ?></h2>
            <div class="fields">
                <label>ชื่อจุดนำชม <input name="name" value="<?= h($row['name']) ?>" maxlength="255" required></label>
                <label>ชื่อย่อ <input name="short_name" value="<?= h($row['short_name']) ?>" maxlength="255" required></label>
                <label class="wide">คำอธิบายจุดนำชม <textarea name="summary" maxlength="10000"><?= h($row['summary']) ?></textarea></label>
                <label>หัวข้อบทบรรยาย <input name="title" value="<?= h($row['title']) ?>" maxlength="255" required></label>
                <label>ระยะเวลาโดยประมาณ <input name="duration" value="<?= h($row['duration']) ?>" maxlength="64"></label>
                <label class="wide">บทบรรยายที่แสดง <textarea name="body" rows="6" maxlength="10000"><?= h($row['body']) ?></textarea></label>
                <label class="wide">ข้อความที่ใช้สร้างเสียง <textarea name="audio_text" rows="6" maxlength="10000"><?= h($row['audio_text']) ?></textarea></label>
                <label class="wide">เปลี่ยนเสียงระดับนี้ (.mp3) <input type="file" name="audio" accept=".mp3,audio/mpeg"></label>
                <audio class="wide" controls preload="none" src="<?= h($row['audio_path']) ?>"></audio>
                <p class="wide">ภาพใช้ร่วมกันทุกภาษาและระดับ หากเปลี่ยนภาพหลักโดยไม่เลือกภาพ HD ระบบจะแสดงภาพหลักในทุกอุปกรณ์</p>
                <label>ภาพหลัก (.jpg) <input type="file" name="image" accept=".jpg,.jpeg,image/jpeg"></label>
                <label>ภาพความละเอียดสูง (.jpg) <input type="file" name="image_hd" accept=".jpg,.jpeg,image/jpeg"></label>
                <label>ภาพย่อ (.jpg) <input type="file" name="thumbnail" accept=".jpg,.jpeg,image/jpeg"></label>
            </div>
            <button>บันทึกและเผยแพร่</button>
        </form>
        <?php else: ?><p>ยังไม่มีข้อมูลนำชม กรุณานำเข้าข้อมูลเริ่มต้น</p><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
