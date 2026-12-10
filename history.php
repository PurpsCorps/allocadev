<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('pm', 'admin');
$pageTitle = 'Riwayat Rekomendasi AI';
$activeMenu = 'history';
$pdo = db();

$sql = 'SELECT r.*, p.name AS project, e.name AS chosen, us.name AS by_name FROM recommendation_logs r
        LEFT JOIN projects p ON p.id = r.project_id LEFT JOIN engineers e ON e.id = r.chosen_engineer_id LEFT JOIN users us ON us.id = r.created_by';
$params = [];
if ($u['role'] === 'pm') {
    $sql .= ' WHERE r.created_by = ?';
    $params[] = $u['id'];
}
$sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 100';
$st = $pdo->prepare($sql);
$st->execute($params);
$logs = $st->fetchAll();

$total = count($logs);
$inTop = count(array_filter($logs, fn($l) => $l['chosen_in_top3']));

include __DIR__ . '/includes/header.php';
?>
<section class="kpi-grid kpi-3">
  <div class="kpi"><div class="kpi-label">Keputusan tercatat</div><div class="kpi-value"><?= $total ?></div><div class="kpi-sub"><?= $u['role'] === 'pm' ? 'oleh Anda' : 'seluruh PM' ?></div></div>
  <div class="kpi kpi-ai"><div class="kpi-label">Memilih dari Top-3</div><div class="kpi-value"><?= $total ? round($inTop / $total * 100) : 0 ?>%</div><div class="kpi-sub"><?= $inTop ?> dari <?= $total ?> keputusan</div></div>
  <div class="kpi"><div class="kpi-label">Di luar rekomendasi</div><div class="kpi-value"><?= $total - $inTop ?></div><div class="kpi-sub">keputusan manual PM</div></div>
</section>

<section class="card">
  <div class="card-head"><h2>Jejak audit rekomendasi Top-3</h2><span class="muted small">Dicatat setiap kali alokasi disimpan</span></div>
  <?php if (!$logs): ?>
    <p class="muted">Belum ada riwayat. Riwayat akan muncul setelah PM menyimpan alokasi melalui form alokasi.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Waktu</th><th>Proyek &amp; kebutuhan</th><th>Rekomendasi Top-3</th><th>Dipilih PM</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): $items = json_decode($l['results'], true) ?: []; ?>
      <tr>
        <td class="small"><?= h(tgl_jam($l['created_at'])) ?><div class="muted"><?= h($l['by_name'] ?? '-') ?></div></td>
        <td><b><?= h($l['project'] ?? '(proyek dihapus)') ?></b><div class="muted small"><?= h(week_label($l['week_start'])) ?> · <?= jam($l['hours']) ?> jam</div><div class="small"><?= h($l['required_skills'] ?: 'Tanpa syarat skill') ?></div></td>
        <td><ol class="rec-mini"><?php foreach ($items as $it): ?><li class="<?= (int) $it['id'] === (int) $l['chosen_engineer_id'] ? 'picked' : '' ?>"><?= h($it['name']) ?> <span class="muted">· skor <?= h($it['score']) ?> · skill <?= (int) $it['skill_match'] ?>%</span></li><?php endforeach; ?>
          <?php if (!$items): ?><li class="muted">Tidak ada kandidat</li><?php endif; ?></ol></td>
        <td><b><?= h($l['chosen'] ?? '-') ?></b><div><?= $l['chosen_in_top3'] ? '<span class="badge badge-ai">Dari Top-3</span>' : '<span class="badge badge-muted">Pilihan manual</span>' ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
