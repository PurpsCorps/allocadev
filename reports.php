<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('pm', 'admin', 'manajemen');
$pageTitle = 'Laporan & Rekap Histori';
$activeMenu = 'reports';
$pdo = db();
$th = threshold();

$to = week_start($_GET['to'] ?? null);
$from = week_start($_GET['from'] ?? week_shift($to, -7));
if ($from > $to) [$from, $to] = [$to, $from];
$projectId = (int) ($_GET['project_id'] ?? 0);
$engineerId = (int) ($_GET['engineer_id'] ?? 0);

$where = 'a.week_start BETWEEN ? AND ?';
$params = [$from, $to];
if ($projectId) { $where .= ' AND a.project_id = ?'; $params[] = $projectId; }
if ($engineerId) { $where .= ' AND a.engineer_id = ?'; $params[] = $engineerId; }

// Detail alokasi
$st = $pdo->prepare("SELECT a.week_start, e.name AS engineer, e.position, p.name AS project, u.name AS pm, a.hours
    FROM allocations a JOIN engineers e ON e.id = a.engineer_id JOIN projects p ON p.id = a.project_id LEFT JOIN users u ON u.id = p.pm_user_id
    WHERE $where ORDER BY a.week_start DESC, e.name, p.name");
$st->execute($params);
$detail = $st->fetchAll();

// Rekap per engineer (total mingguan lintas proyek)
$st = $pdo->prepare("SELECT a.engineer_id, e.name, e.position, a.week_start, SUM(a.hours) AS t
    FROM allocations a JOIN engineers e ON e.id = a.engineer_id WHERE $where GROUP BY a.engineer_id, e.name, e.position, a.week_start");
$st->execute($params);
$weeksInRange = (int) round((strtotime($to) - strtotime($from)) / (7 * 86400)) + 1;
$summary = [];
foreach ($st->fetchAll() as $r) {
    $id = (int) $r['engineer_id'];
    $t = (float) $r['t'];
    $summary[$id] ??= ['name' => $r['name'], 'position' => $r['position'], 'total' => 0, 'weeks' => 0, 'max' => 0, 'over' => 0, 'idle' => 0];
    $summary[$id]['total'] += $t;
    $summary[$id]['weeks']++;
    $summary[$id]['max'] = max($summary[$id]['max'], $t);
    if ($t > $th) $summary[$id]['over']++;
}
foreach ($summary as &$s) {
    $s['avg'] = $s['total'] / $weeksInRange;
    $s['util'] = $th > 0 ? round($s['avg'] / $th * 100) : 0;
    $s['idle'] = $weeksInRange - $s['weeks'];
}
unset($s);
uasort($summary, fn($a, $b) => $b['total'] <=> $a['total']);

$totalHours = array_sum(array_column($summary, 'total'));
$overWeeks = array_sum(array_column($summary, 'over'));

// --- Unduh CSV ---
if (isset($_GET['export'])) {
    $type = $_GET['export'] === 'detail' ? 'detail' : 'rekap';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-alokasi-' . $type . '-' . $from . '-sd-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    if ($type === 'detail') {
        fputcsv($out, ['Minggu mulai', 'Engineer', 'Posisi', 'Proyek', 'Project Manager', 'Jam'], ';');
        foreach ($detail as $d) {
            fputcsv($out, [$d['week_start'], $d['engineer'], $d['position'], $d['project'], $d['pm'], str_replace('.', ',', (string) (float) $d['hours'])], ';');
        }
    } else {
        fputcsv($out, ['Engineer', 'Posisi', 'Total jam', 'Rata-rata jam/minggu', 'Utilisasi rata-rata (%)', 'Puncak jam/minggu', 'Minggu overbooked', 'Minggu tanpa alokasi'], ';');
        foreach ($summary as $s) {
            fputcsv($out, [$s['name'], $s['position'], jam($s['total']), jam(round($s['avg'], 1)), $s['util'], jam($s['max']), $s['over'], $s['idle']], ';');
        }
    }
    fclose($out);
    exit;
}

$projects = $pdo->query('SELECT id, name FROM projects ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$engineers = $pdo->query('SELECT id, name FROM engineers ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$qs = fn($extra) => h('reports.php?' . http_build_query(array_merge(['from' => $from, 'to' => $to, 'project_id' => $projectId ?: null, 'engineer_id' => $engineerId ?: null], $extra)));

include __DIR__ . '/includes/header.php';
?>
<section class="card no-print">
  <form method="get" class="filters filters-grid">
    <label class="field"><span>Dari minggu</span><input type="date" name="from" value="<?= h($from) ?>"></label>
    <label class="field"><span>Sampai minggu</span><input type="date" name="to" value="<?= h($to) ?>"></label>
    <label class="field"><span>Proyek</span><select name="project_id"><option value="">Semua proyek</option>
      <?php foreach ($projects as $id => $n): ?><option value="<?= $id ?>" <?= $projectId === (int) $id ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>Engineer</span><select name="engineer_id"><option value="">Semua engineer</option>
      <?php foreach ($engineers as $id => $n): ?><option value="<?= $id ?>" <?= $engineerId === (int) $id ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></label>
    <div class="filter-actions">
      <button class="btn btn-primary" type="submit">Tampilkan</button>
      <a class="btn btn-ghost" href="reports.php">Reset</a>
    </div>
  </form>
</section>

<div class="toolbar">
  <div>
    <div class="eyebrow">Periode laporan</div>
    <h2 class="period"><?= h(week_label($from)) ?> s.d. <?= h(week_label($to)) ?> <span class="muted">(<?= $weeksInRange ?> minggu)</span></h2>
    <?php if ($projectId || $engineerId): ?><div class="muted small">Filter: <?= h(implode(' · ', array_filter([$projectId ? $projects[$projectId] ?? '' : '', $engineerId ? $engineers[$engineerId] ?? '' : '']))) ?><?= $projectId ? ' — utilisasi hanya menghitung jam pada proyek terpilih' : '' ?></div><?php endif; ?>
  </div>
  <div class="toolbar-actions no-print">
    <a class="btn btn-secondary" href="<?= $qs(['export' => 'rekap']) ?>"><?= icon('download') ?>Unduh rekap (CSV)</a>
    <a class="btn btn-secondary" href="<?= $qs(['export' => 'detail']) ?>"><?= icon('download') ?>Unduh detail (CSV)</a>
    <button class="btn btn-ghost" onclick="window.print()"><?= icon('print') ?>Cetak</button>
  </div>
</div>

<section class="kpi-grid">
  <div class="kpi"><div class="kpi-label">Total jam teralokasi</div><div class="kpi-value"><?= jam($totalHours) ?></div><div class="kpi-sub"><?= count($detail) ?> baris alokasi</div></div>
  <div class="kpi"><div class="kpi-label">Engineer terlibat</div><div class="kpi-value"><?= count($summary) ?></div><div class="kpi-sub">pada periode ini</div></div>
  <div class="kpi kpi-over"><div class="kpi-label">Kejadian overbooked</div><div class="kpi-value"><?= $overWeeks ?></div><div class="kpi-sub">engineer-minggu &gt; <?= jam($th) ?> jam</div></div>
  <div class="kpi"><div class="kpi-label">Rata-rata utilisasi</div><div class="kpi-value"><?= $summary ? round(array_sum(array_column($summary, 'util')) / count($summary)) : 0 ?>%</div><div class="kpi-sub">engineer terlibat</div></div>
</section>

<section class="card">
  <div class="card-head"><h2>Rekap utilisasi per engineer</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Engineer</th><th class="num">Total jam</th><th class="num">Rata-rata/minggu</th><th style="width:160px">Utilisasi rata-rata</th><th class="num">Puncak</th><th class="num">Minggu overbooked</th><th class="num">Minggu kosong</th></tr></thead>
    <tbody>
    <?php if (!$summary): ?><tr><td colspan="7" class="muted center">Tidak ada data pada periode/filter ini.</td></tr><?php endif; ?>
    <?php foreach ($summary as $s): ?>
      <tr>
        <td><b><?= h($s['name']) ?></b><div class="muted small"><?= h($s['position']) ?></div></td>
        <td class="num"><?= jam($s['total']) ?></td>
        <td class="num"><?= jam(round($s['avg'], 1)) ?></td>
        <td><?= util_bar($s['avg'], $th) ?><div class="small"><?= $s['util'] ?>% · <?= h(util_status($s['avg'], $th)['label']) ?></div></td>
        <td class="num<?= $s['max'] > $th ? ' text-over' : '' ?>"><?= jam($s['max']) ?></td>
        <td class="num<?= $s['over'] ? ' text-over' : '' ?>"><b><?= $s['over'] ?></b></td>
        <td class="num"><?= $s['idle'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Detail alokasi</h2><span class="muted small"><?= count($detail) ?> baris</span></div>
  <div class="table-wrap scroll-y"><table class="table">
    <thead><tr><th>Minggu</th><th>Engineer</th><th>Proyek</th><th>PM</th><th class="num">Jam</th></tr></thead>
    <tbody>
    <?php foreach ($detail as $d): ?>
      <tr><td class="small"><?= h(week_label($d['week_start'])) ?></td><td><?= h($d['engineer']) ?></td><td><?= h($d['project']) ?></td><td class="small"><?= h($d['pm'] ?? '-') ?></td><td class="num"><?= jam($d['hours']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
