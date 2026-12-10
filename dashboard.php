<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ai.php';

$u = require_login();
$ws = week_start($_GET['week'] ?? null);
$th = threshold();
$activeMenu = 'dashboard';

if ($u['role'] === 'engineer') {
    $pageTitle = 'Beban Kerja Saya';
    include __DIR__ . '/includes/dashboard_engineer.php';
    exit;
}

$pageTitle = 'Dashboard Beban Kerja';

if (is_post() && isset($_POST['refresh_ai'])) {
    csrf_check();
    ai_summary($ws, true);
    flash('success', 'Ringkasan AI diperbarui.');
    redirect('dashboard.php?week=' . $ws);
}

$rows = workload_rows($ws);
$counts = ['idle' => 0, 'optimal' => 0, 'near' => 0, 'over' => 0];
$sumPct = 0;
$sumHours = 0;
foreach ($rows as $r) {
    $counts[$r['status']['key']]++;
    $sumPct += $r['status']['pct'];
    $sumHours += $r['total'];
}
$avgPct = $rows ? round($sumPct / count($rows)) : 0;
$summary = ai_summary($ws);
$skillsMap = skills_by_engineer();

// Distribusi jam per proyek per engineer (stacked bar)
$st = db()->prepare('SELECT a.engineer_id, p.id AS pid, p.name AS project, a.hours FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.week_start = ? ORDER BY p.name');
$st->execute([$ws]);
$byProject = [];
$engineerProjects = [];
foreach ($st->fetchAll() as $a) {
    $byProject[$a['project']][(int) $a['engineer_id']] = (float) $a['hours'];
    $engineerProjects[(int) $a['engineer_id']][] = $a['project'] . ' (' . jam($a['hours']) . ')';
}
$labels = array_map(fn($r) => $r['name'], $rows);
$datasets = [];
foreach ($byProject as $pname => $map) {
    $datasets[] = ['label' => $pname, 'data' => array_map(fn($r) => $map[$r['id']] ?? 0, $rows)];
}

// Tren 8 minggu: jumlah overbooked & idle
$from = week_shift($ws, -7);
$st = db()->prepare('SELECT a.week_start, a.engineer_id, SUM(a.hours) AS t FROM allocations a JOIN engineers e ON e.id = a.engineer_id AND e.is_active = 1 WHERE a.week_start BETWEEN ? AND ? GROUP BY a.week_start, a.engineer_id');
$st->execute([$from, $ws]);
$weekly = [];
foreach ($st->fetchAll() as $r) {
    $weekly[$r['week_start']][] = (float) $r['t'];
}
$activeCount = count($rows);
$trend = ['labels' => [], 'over' => [], 'idle' => [], 'avg' => []];
for ($i = -7; $i <= 0; $i++) {
    $w = week_shift($ws, $i);
    $list = $weekly[$w] ?? [];
    $over = count(array_filter($list, fn($t) => $t > $th));
    $busy = count(array_filter($list, fn($t) => $t >= $th * 0.5));
    $trend['labels'][] = tgl($w, false);
    $trend['over'][] = $over;
    $trend['idle'][] = max(0, $activeCount - $busy);
    $trend['avg'][] = $activeCount ? round(array_sum($list) / ($activeCount * $th) * 100) : 0;
}

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <div>
    <div class="eyebrow">Minggu kerja</div>
    <?= week_nav('dashboard.php', $ws) ?>
  </div>
  <div class="toolbar-actions">
    <?php if (has_role('pm')): ?><a class="btn btn-primary" href="allocations.php?week=<?= h($ws) ?>"><?= icon('plus') ?>Tambah alokasi</a><?php endif; ?>
    <?php if (has_role('pm', 'admin', 'manajemen')): ?><a class="btn btn-secondary" href="reports.php"><?= icon('download') ?>Laporan</a><?php endif; ?>
  </div>
</div>

<section class="ai-box">
  <div class="ai-head">
    <span class="ai-label"><?= icon('sparkle') ?>Ringkasan AI (Saran)</span>
    <span class="ai-meta">
      <?= $summary['source'] === 'llm' ? 'Dihasilkan LLM' : 'Ringkasan template (fallback)' ?> ·
      Diperbarui <?= h(tgl_jam($summary['created_at'])) ?>
    </span>
    <form method="post" class="ai-refresh">
      <?= csrf_field() ?><button class="btn btn-ghost btn-sm" name="refresh_ai" value="1" title="Buat ulang ringkasan"><?= icon('refresh') ?>Perbarui</button>
    </form>
  </div>
  <p class="ai-text"><?= nl2br(h($summary['summary'])) ?></p>
  <div class="ai-foot">Ringkasan bersifat saran. Keputusan penugasan tetap di tangan Project Manager.</div>
</section>

<section class="kpi-grid">
  <div class="kpi">
    <div class="kpi-label">Engineer aktif</div>
    <div class="kpi-value"><?= count($rows) ?></div>
    <div class="kpi-sub"><?= jam($sumHours) ?> jam teralokasi</div>
  </div>
  <div class="kpi">
    <div class="kpi-label">Rata-rata utilisasi</div>
    <div class="kpi-value"><?= $avgPct ?>%</div>
    <div class="kpi-sub">dari kapasitas <?= jam($th) ?> jam/minggu</div>
  </div>
  <div class="kpi kpi-over">
    <div class="kpi-label">Overbooked</div>
    <div class="kpi-value"><?= $counts['over'] ?></div>
    <div class="kpi-sub"><?= $counts['near'] ?> mendekati batas</div>
  </div>
  <div class="kpi kpi-idle">
    <div class="kpi-label">Idle (&lt; 50%)</div>
    <div class="kpi-value"><?= $counts['idle'] ?></div>
    <div class="kpi-sub"><?= $counts['optimal'] ?> berstatus optimal</div>
  </div>
</section>

<?php if ($counts['over'] > 0): ?>
<div class="warn-banner">
  <?= icon('alert') ?>
  <div><b><?= $counts['over'] ?> engineer melewati ambang batas <?= jam($th) ?> jam</b> pada minggu ini:
    <?= h(implode(', ', array_map(fn($r) => $r['name'] . ' (' . jam($r['total']) . ' jam)', array_filter($rows, fn($r) => $r['status']['key'] === 'over')))) ?>.
    <?php if (has_role('pm', 'admin', 'manajemen')): ?><a href="alerts.php?week=<?= h($ws) ?>">Lihat peringatan</a><?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Distribusi jam kerja mingguan per proyek</h2><span class="muted small">Garis merah = ambang batas</span></div>
    <div class="chart-wrap tall"><canvas id="chartWorkload"></canvas></div>
  </section>
  <section class="card">
    <div class="card-head"><h2>Tren 8 minggu terakhir</h2></div>
    <div class="chart-wrap tall"><canvas id="chartTrend"></canvas></div>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <h2>Status utilisasi developer</h2>
    <div class="legend">
      <span><i class="dot dot-idle"></i>Idle &lt;50%</span><span><i class="dot dot-optimal"></i>Optimal 50–85%</span>
      <span><i class="dot dot-near"></i>Mendekati 86–100%</span><span><i class="dot dot-over"></i>Overbooked &gt;100%</span>
    </div>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Engineer</th><th>Skill</th><th>Proyek minggu ini</th><th class="num">Jam</th><th style="width:180px">Utilisasi</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="person"><div class="avatar sm"><?= h(initials($r['name'])) ?></div><div><b><?= h($r['name']) ?></b><div class="muted small"><?= h($r['position']) ?></div></div></div></td>
          <td><div class="tags"><?php foreach (array_slice($skillsMap[$r['id']] ?? [], 0, 3) as $s): ?><span class="tag"><?= h($s) ?></span><?php endforeach; ?><?php if (count($skillsMap[$r['id']] ?? []) > 3): ?><span class="tag tag-more">+<?= count($skillsMap[$r['id']]) - 3 ?></span><?php endif; ?></div></td>
          <td class="small"><?= h(implode(', ', $engineerProjects[$r['id']] ?? ['—'])) ?></td>
          <td class="num"><b><?= jam($r['total']) ?></b><span class="muted">/<?= jam($th) ?></span></td>
          <td><?= util_bar($r['total'], $th) ?><div class="muted small"><?= $r['status']['pct'] ?>%</div></td>
          <td><?= status_badge($r['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
const TH = <?= json_encode($th) ?>;
const palette = ['#2563EB', '#7C3AED', '#0891B2', '#16A34A', '#D97706', '#DB2777', '#4F46E5', '#65A30D'];
const labels = <?= json_encode($labels, JSON_UNESCAPED_UNICODE) ?>;
const ds = <?= json_encode($datasets, JSON_UNESCAPED_UNICODE) ?>.map((d, i) => ({...d, type: 'bar', backgroundColor: palette[i % palette.length], borderRadius: 3, stack: 'jam'}));
ds.push({type: 'line', label: 'Ambang batas', data: labels.map(() => TH), borderColor: '#DC2626', borderDash: [6, 4], pointRadius: 0, borderWidth: 2});
if (window.Chart) {
  Chart.defaults.font.family = "'Plus Jakarta Sans', system-ui, sans-serif";
  Chart.defaults.color = '#475569';
  new Chart(document.getElementById('chartWorkload'), {
    data: {labels, datasets: ds},
    options: {maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}, tooltip: {mode: 'index', intersect: false}},
      scales: {x: {stacked: true, ticks: {autoSkip: false, maxRotation: 60, callback(v) { return this.getLabelForValue(v).split(' ')[0]; }}}, y: {stacked: true, beginAtZero: true, title: {display: true, text: 'Jam / minggu'}}}}
  });
  const tr = <?= json_encode($trend, JSON_UNESCAPED_UNICODE) ?>;
  new Chart(document.getElementById('chartTrend'), {
    data: {labels: tr.labels, datasets: [
      {type: 'bar', label: 'Overbooked', data: tr.over, backgroundColor: '#DC2626', borderRadius: 3, yAxisID: 'y'},
      {type: 'bar', label: 'Idle', data: tr.idle, backgroundColor: '#0284C7', borderRadius: 3, yAxisID: 'y'},
      {type: 'line', label: 'Rata-rata utilisasi (%)', data: tr.avg, borderColor: '#16A34A', backgroundColor: '#16A34A', tension: .3, yAxisID: 'y1'}
    ]},
    options: {maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 12}}},
      scales: {y: {beginAtZero: true, ticks: {precision: 0}, title: {display: true, text: 'Jumlah engineer'}}, y1: {position: 'right', beginAtZero: true, max: 120, grid: {drawOnChartArea: false}, title: {display: true, text: '%'}}}}
  });
}
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
