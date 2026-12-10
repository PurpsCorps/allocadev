<?php
// Tampilan dashboard pribadi untuk peran Engineer (FR-04, cakupan pribadi)
$eid = (int) ($u['engineer_id'] ?? 0);
$engineer = null;
if ($eid) {
    $st = db()->prepare('SELECT * FROM engineers WHERE id = ?');
    $st->execute([$eid]);
    $engineer = $st->fetch();
}

include __DIR__ . '/header.php';

if (!$engineer) {
    echo '<div class="card empty-state"><div class="empty-icon">' . icon('users') . '</div><h2>Akun belum terhubung ke data engineer</h2>'
        . '<p>Minta Admin/HR menghubungkan akun Anda dengan profil engineer pada menu Pengguna.</p></div>';
    include __DIR__ . '/footer.php';
    return;
}

$st = db()->prepare('SELECT a.*, p.name AS project, p.client, u.name AS pm_name FROM allocations a JOIN projects p ON p.id = a.project_id LEFT JOIN users u ON u.id = p.pm_user_id WHERE a.engineer_id = ? AND a.week_start = ? ORDER BY a.hours DESC');
$st->execute([$eid, $ws]);
$mine = $st->fetchAll();
$total = array_sum(array_map(fn($a) => (float) $a['hours'], $mine));
$status = util_status($total, $th);
$mySkills = skills_by_engineer()[$eid] ?? [];

// 8 minggu lalu + 4 minggu ke depan
$from = week_shift($ws, -7);
$to = week_shift($ws, 4);
$st = db()->prepare('SELECT a.week_start, SUM(a.hours) AS t, GROUP_CONCAT(CONCAT(p.name, \' (\', a.hours + 0, \' jam)\') ORDER BY p.name SEPARATOR \', \') AS projects
                     FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.engineer_id = ? AND a.week_start BETWEEN ? AND ? GROUP BY a.week_start');
$st->execute([$eid, $from, $to]);
$byWeek = [];
foreach ($st->fetchAll() as $r) {
    $byWeek[$r['week_start']] = $r;
}
$chart = ['labels' => [], 'data' => [], 'colors' => []];
$colors = ['idle' => '#0284C7', 'optimal' => '#16A34A', 'near' => '#D97706', 'over' => '#DC2626'];
for ($i = -7; $i <= 4; $i++) {
    $w = week_shift($ws, $i);
    $t = (float) ($byWeek[$w]['t'] ?? 0);
    $chart['labels'][] = tgl($w, false);
    $chart['data'][] = $t;
    $chart['colors'][] = $colors[util_status($t, $th)['key']];
}
?>
<div class="toolbar">
  <div>
    <div class="eyebrow">Minggu kerja</div>
    <?= week_nav('dashboard.php', $ws) ?>
  </div>
</div>

<section class="profile-card card">
  <div class="person lg">
    <div class="avatar lg"><?= h(initials($engineer['name'])) ?></div>
    <div>
      <h2><?= h($engineer['name']) ?></h2>
      <div class="muted"><?= h($engineer['position']) ?></div>
      <div class="tags mt-8"><?php foreach ($mySkills as $s): ?><span class="tag"><?= h($s) ?></span><?php endforeach; ?></div>
    </div>
  </div>
  <div class="profile-status">
    <div class="muted small">Status minggu ini</div>
    <?= status_badge($status) ?>
  </div>
</section>

<section class="kpi-grid">
  <div class="kpi"><div class="kpi-label">Jam minggu ini</div><div class="kpi-value"><?= jam($total) ?></div><div class="kpi-sub">dari batas <?= jam($th) ?> jam</div></div>
  <div class="kpi kpi-<?= $status['key'] ?>"><div class="kpi-label">Utilisasi</div><div class="kpi-value"><?= $status['pct'] ?>%</div><div class="kpi-sub"><?= h($status['label']) ?></div></div>
  <div class="kpi"><div class="kpi-label">Proyek aktif</div><div class="kpi-value"><?= count($mine) ?></div><div class="kpi-sub">pada minggu ini</div></div>
  <div class="kpi"><div class="kpi-label">Sisa kapasitas</div><div class="kpi-value"><?= jam(max(0, $th - $total)) ?></div><div class="kpi-sub">jam tersedia</div></div>
</section>

<?php if ($status['key'] === 'over'): ?>
<div class="warn-banner"><?= icon('alert') ?><div><b>Beban kerja Anda melewati ambang batas.</b> Total alokasi <?= jam($total) ?> jam dari batas <?= jam($th) ?> jam. Project Manager terkait sudah menerima peringatan.</div></div>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Penugasan minggu <?= h(week_label($ws)) ?></h2></div>
    <?php if (!$mine): ?>
      <p class="muted">Belum ada penugasan pada minggu ini.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Proyek</th><th>Project Manager</th><th class="num">Jam</th></tr></thead>
      <tbody>
      <?php foreach ($mine as $a): ?>
        <tr><td><b><?= h($a['project']) ?></b><div class="muted small"><?= h($a['client']) ?><?= $a['notes'] ? ' · ' . h($a['notes']) : '' ?></div></td>
            <td><?= h($a['pm_name'] ?? '-') ?></td><td class="num"><?= jam($a['hours']) ?></td></tr>
      <?php endforeach; ?>
      <tr class="row-total"><td colspan="2">Total lintas proyek</td><td class="num"><?= jam($total) ?></td></tr>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Jam kerja 8 minggu lalu &amp; 4 minggu ke depan</h2></div>
    <div class="chart-wrap"><canvas id="chartMine"></canvas></div>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2>Jadwal penugasan mendatang</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Minggu</th><th>Proyek</th><th class="num">Total jam</th><th>Status</th></tr></thead>
    <tbody>
    <?php for ($i = 1; $i <= 4; $i++): $w = week_shift($ws, $i); $t = (float) ($byWeek[$w]['t'] ?? 0); ?>
      <tr><td><?= h(week_label($w)) ?></td><td class="small"><?= h($byWeek[$w]['projects'] ?? '—') ?></td><td class="num"><?= jam($t) ?></td><td><?= status_badge(util_status($t, $th)) ?></td></tr>
    <?php endfor; ?>
    </tbody>
  </table></div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
if (window.Chart) {
  Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
  const c = <?= json_encode($chart, JSON_UNESCAPED_UNICODE) ?>;
  new Chart(document.getElementById('chartMine'), {
    data: {labels: c.labels, datasets: [
      {type: 'bar', label: 'Jam', data: c.data, backgroundColor: c.colors, borderRadius: 4},
      {type: 'line', label: 'Ambang batas', data: c.labels.map(() => <?= json_encode($th) ?>), borderColor: '#DC2626', borderDash: [6, 4], pointRadius: 0}
    ]},
    options: {maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {y: {beginAtZero: true}}}
  });
}
</script>
<?php include __DIR__ . '/footer.php'; ?>
