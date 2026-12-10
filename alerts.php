<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('pm', 'admin', 'manajemen');
$pageTitle = 'Peringatan Threshold';
$activeMenu = 'alerts';
$pdo = db();
$th = threshold();
$ws = week_start($_GET['week'] ?? null);

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'read_all') {
        $pdo->exec('UPDATE alerts SET is_read = 1 WHERE is_read = 0');
        flash('success', 'Semua peringatan ditandai sudah dibaca.');
    } elseif (($_POST['action'] ?? '') === 'read') {
        $pdo->prepare('UPDATE alerts SET is_read = 1 WHERE id = ?')->execute([(int) $_POST['id']]);
    }
    redirect('alerts.php?week=' . $ws);
}

$rows = workload_rows($ws);
$flagged = array_values(array_filter($rows, fn($r) => in_array($r['status']['key'], ['over', 'near'], true)));

// rincian proyek per engineer yang ditandai
$detail = [];
if ($flagged) {
    $ids = array_column($flagged, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT a.engineer_id, p.name, a.hours, u.name AS pm FROM allocations a JOIN projects p ON p.id = a.project_id LEFT JOIN users u ON u.id = p.pm_user_id WHERE a.week_start = ? AND a.engineer_id IN ($in) ORDER BY a.hours DESC");
    $st->execute(array_merge([$ws], $ids));
    foreach ($st->fetchAll() as $r) {
        $detail[(int) $r['engineer_id']][] = $r;
    }
}

$log = $pdo->query('SELECT al.*, e.name AS engineer, p.name AS project, u.name AS by_name FROM alerts al
    JOIN engineers e ON e.id = al.engineer_id LEFT JOIN projects p ON p.id = al.project_id LEFT JOIN users u ON u.id = al.triggered_by
    ORDER BY al.is_read ASC, al.created_at DESC, al.id DESC LIMIT 50')->fetchAll();
$unread = count(array_filter($log, fn($l) => !$l['is_read']));

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <div><div class="eyebrow">Minggu kerja</div><?= week_nav('alerts.php', $ws) ?></div>
  <div class="toolbar-actions"><span class="pill">Ambang batas: <b><?= jam($th) ?> jam/minggu</b></span>
    <?php if (has_role('admin')): ?><a class="btn btn-ghost btn-sm" href="settings.php">Ubah</a><?php endif; ?></div>
</div>

<section class="card">
  <div class="card-head"><h2>Developer overbooked &amp; mendekati batas</h2><span class="muted small"><?= count($flagged) ?> developer perlu perhatian</span></div>
  <?php if (!$flagged): ?>
    <div class="ok-state"><span class="dot dot-optimal"></span>Tidak ada developer yang overbooked atau mendekati batas pada minggu ini.</div>
  <?php else: ?>
  <div class="alert-list">
    <?php foreach ($flagged as $r): $over = $r['total'] - $th; ?>
      <div class="alert-item alert-<?= $r['status']['key'] ?>">
        <div class="alert-main">
          <div class="person"><div class="avatar sm"><?= h(initials($r['name'])) ?></div><div><b><?= h($r['name']) ?></b><div class="muted small"><?= h($r['position']) ?></div></div></div>
          <div class="alert-num"><b><?= jam($r['total']) ?></b> / <?= jam($th) ?> jam <?= status_badge($r['status']) ?>
            <?php if ($over > 0): ?><div class="text-over small">Kelebihan <?= jam($over) ?> jam</div><?php else: ?><div class="text-near small">Sisa <?= jam(-$over) ?> jam</div><?php endif; ?></div>
        </div>
        <div class="alert-detail">
          <?php foreach ($detail[$r['id']] ?? [] as $d): ?>
            <span class="tag"><?= h($d['name']) ?> · <?= jam($d['hours']) ?> jam · PM <?= h($d['pm'] ?? '-') ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<section class="card">
  <div class="card-head"><h2>Notifikasi peringatan</h2>
    <?php if ($unread): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-ghost btn-sm">Tandai semua dibaca (<?= $unread ?>)</button></form><?php endif; ?>
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Waktu</th><th>Engineer</th><th>Minggu</th><th class="num">Total jam</th><th>Dipicu oleh</th><th></th></tr></thead>
    <tbody>
    <?php if (!$log): ?><tr><td colspan="6" class="muted center">Belum ada peringatan.</td></tr><?php endif; ?>
    <?php foreach ($log as $l): ?>
      <tr class="<?= $l['is_read'] ? 'row-muted' : 'row-unread' ?>">
        <td class="small"><?= h(tgl_jam($l['created_at'])) ?></td>
        <td><b><?= h($l['engineer']) ?></b></td>
        <td class="small"><?= h(week_label($l['week_start'])) ?></td>
        <td class="num text-over"><b><?= jam($l['total_hours']) ?></b><span class="muted">/<?= jam($l['threshold']) ?></span></td>
        <td class="small"><?= h($l['by_name'] ?? '-') ?><?= $l['project'] ? ' · ' . h($l['project']) : '' ?></td>
        <td class="actions"><?php if (!$l['is_read']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="btn btn-ghost btn-sm">Tandai dibaca</button></form><?php else: ?><span class="muted small">Dibaca</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
