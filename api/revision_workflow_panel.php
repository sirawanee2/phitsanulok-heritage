<?php
// Included from the authenticated Admin workflow view, in the isolated lab only.
if (!isset($labWorkflow, $pdo, $csrf, $point) || $labWorkflow === null) return;
$state = $pdo->prepare('SELECT state FROM tour_location_publication WHERE location_id=?');
$state->execute([$point['id']]);
$status = $state->fetchColumn() ?: 'draft';
$chapters = $pdo->prepare("SELECT layer,title,body FROM tour_narrations WHERE location_id=? AND lang='th'");
$chapters->execute([$point['id']]);
?>
<details>
    <summary>Workflow ราย revision (ข้อมูลทดสอบ) · <?= h($status) ?></summary>
    <?php foreach ($chapters as $record): ?>
        <?php $revision = content_revision($record['title'], $record['body']); ?>
        <form method="post" action="api/revision_workflow_admin.php">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="id" value="<?= h($point['id']) ?>">
            <input type="hidden" name="action" value="record">
            <input type="hidden" name="lang" value="th">
            <input type="hidden" name="layer" value="<?= h($record['layer']) ?>">
            <input type="hidden" name="revision" value="<?= h($revision) ?>">
            <p><?= h($record['layer']) ?> · <?= h(substr($revision,0,12)) ?></p>
            <label>ชนิดหลักฐาน <select name="kind"><option value="language">ภาษา</option><option value="real_tts">เสียง fixture</option></select></label>
            <label>ผลตรวจ <select name="outcome"><option value="accepted">ผ่าน</option><option value="changes_required">ต้องแก้ไข</option></select></label>
            <label>ผู้ตรวจ <input name="reviewer_ref" required maxlength="160"></label>
            <label>รหัสอ้างอิง <input name="evidence_ref" required maxlength="255"></label>
            <label>รหัสสิทธิ์สำหรับเสียง <input type="number" min="1" name="rights_id"></label>
            <button>เพิ่มหลักฐานทดสอบ</button>
        </form>
    <?php endforeach; ?>
    <form method="post" action="api/revision_workflow_admin.php">
        <input type="hidden" name="csrf" value="<?= $csrf ?>">
        <input type="hidden" name="id" value="<?= h($point['id']) ?>">
        <label><input type="checkbox" name="confirm" value="yes" required> ยืนยันการเปลี่ยนสถานะทดสอบ</label>
        <button name="action" value="publish">เผยแพร่ในห้องทดสอบ</button>
        <button name="action" value="suspend">ระงับ</button>
    </form>
</details>

