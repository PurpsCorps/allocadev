<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('pm', 'admin');
$isAdmin = $u['role'] === 'admin';
$pageTitle = 'Proyek';
$activeMenu = 'projects';
$pdo = db();
$ws = week_start();

function can_manage(array $p, array $u): bool
{
    return $u['role'] === 'admin' || (int) $p['pm_user_id'] === (int) $u['id'];
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $existing = null;
    if ($id) {
        $st = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
        $st->execute([$id]);
        $existing = $st->fetch();
        if (!$existing || !can_manage($existing, $u)) {
            flash('error', 'Anda hanya dapat mengubah proyek yang Anda kelola.');
            redirect('projects.php');
        }
    }

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $client = trim($_POST['client'] ?? '');
        $start = $_POST['start_date'] ?: null;
        $end = $_POST['end_date'] ?: null;
        $status = in_array($_POST['status'] ?? '', ['aktif', 'ditunda', 'selesai'], true) ? $_POST['status'] : 'aktif';
        $pm = $isAdmin ? ((int) ($_POST['pm_user_id'] ?? 0) ?: null) : (int) $u['id'];
        $skillIds = array_merge(int_list($_POST['skills'] ?? []), skills_from_text($_POST['new_skills'] ?? ''));
        if ($name === '') {
            flash('error', 'Nama proyek wajib diisi.');
        } elseif ($start && $end && $end < $start) {
            flash('error', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        } else {
            if ($id) {
                $pdo->prepare('UPDATE projects SET name = ?, client = ?, pm_user_id = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?')
                    ->execute([$name, $client ?: null, $pm, $start, $end, $status, $id]);
            } else {
                $pdo->prepare('INSERT INTO projects (name, client, pm_user_id, start_date, end_date, status) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$name, $client ?: null, $pm, $start, $end, $status]);
                $id = (int) $pdo->lastInsertId();
            }
            sync_skills('project_skills', 'project_id', $id, $skillIds);
            flash('success', 'Proyek <b>' . h($name) . '</b> disimpan.');
        }
    } elseif ($action === 'delete' && $existing) {
        $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
        flash('success', 'Proyek dan seluruh alokasinya dihapus.');
    }
    redirect('projects.php');
}

$st = $pdo->prepare('SELECT p.*, u.name AS pm_name,
        (SELECT COALESCE(SUM(a.hours),0) FROM allocations a WHERE a.project_id = p.id AND a.week_start = ?) AS week_hours,
        (SELECT COUNT(*) FROM allocations a WHERE a.project_id = p.id AND a.week_start = ?) AS week_people
    FROM projects p LEFT JOIN users u ON u.id = p.pm_user_id ORDER BY FIELD(p.status, \'aktif\', \'ditunda\', \'selesai\'), p.name');
$st->execute([$ws, $ws]);
$projects = $st->fetchAll();
$projectSkills = skills_by_project();
$skills = all_skills();
$pms = $pdo->query("SELECT id, name FROM users WHERE role = 'pm' AND is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);

$edit = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
    if ($edit && !can_manage($edit, $u)) $edit = null;
}
$openForm = $edit || isset($_GET['new']);
$statusBadge = ['aktif' => 'badge-optimal', 'ditunda' => 'badge-near', 'selesai' => 'badge-muted'];

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <p class="muted">Semua proyek ditampilkan agar koordinasi antar-PM transparan. Anda hanya dapat mengubah proyek yang Anda kelola.</p>
  <div class="toolbar-actions"><a class="btn btn-primary" href="projects.php?new=1"><?= icon('plus') ?>Proyek baru</a></div>
</div>

<div class="project-grid">
<?php foreach ($projects as $p): $mine = can_manage($p, $u); ?>
  <article class="card project-card">
    <div class="project-top">
      <span class="badge <?= $statusBadge[$p['status']] ?>"><?= ucfirst($p['status']) ?></span>
      <?php if ((int) $p['pm_user_id'] === (int) $u['id']): ?><span class="badge badge-info">Proyek saya</span><?php endif; ?>
    </div>
    <h3><?= h($p['name']) ?></h3>
    <div class="muted small"><?= h($p['client'] ?: '—') ?></div>
    <dl class="meta">
      <div><dt>PM</dt><dd><?= h($p['pm_name'] ?? 'Belum ditentukan') ?></dd></div>
      <div><dt>Periode</dt><dd><?= h(tgl($p['start_date'])) ?> – <?= h(tgl($p['end_date'])) ?></dd></div>
      <div><dt>Minggu ini</dt><dd><?= jam($p['week_hours']) ?> jam · <?= (int) $p['week_people'] ?> engineer</dd></div>
    </dl>
    <div class="tags"><?php foreach ($projectSkills[$p['id']] ?? [] as $s): ?><span class="tag"><?= h($s) ?></span><?php endforeach; ?></div>
    <?php if ($mine): ?>
    <div class="project-actions">
      <?php if ($u['role'] === 'pm'): ?><a class="btn btn-secondary btn-sm" href="allocations.php">Alokasikan</a><?php endif; ?>
      <a class="btn btn-ghost btn-sm" href="projects.php?edit=<?= $p['id'] ?>">Ubah</a>
      <form method="post" data-confirm="Hapus proyek <?= h($p['name']) ?> beserta seluruh alokasinya?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-ghost btn-sm text-danger">Hapus</button></form>
    </div>
    <?php endif; ?>
  </article>
<?php endforeach; ?>
</div>

<?php $pSkills = $edit ? array_keys($projectSkills[$edit['id']] ?? []) : []; ?>
<dialog class="modal" id="projectModal" <?= $openForm ? 'data-autoopen' : '' ?>>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="modal-head"><h2><?= $edit ? 'Ubah proyek' : 'Proyek baru' ?></h2><a class="btn btn-ghost btn-icon" href="projects.php" aria-label="Tutup">✕</a></div>
    <label class="field"><span>Nama proyek</span><input name="name" required value="<?= h($edit['name'] ?? '') ?>"></label>
    <div class="form-row">
      <label class="field"><span>Klien</span><input name="client" value="<?= h($edit['client'] ?? '') ?>"></label>
      <?php if ($isAdmin): ?>
      <label class="field"><span>Project Manager</span>
        <select name="pm_user_id"><option value="">— Belum ditentukan —</option>
          <?php foreach ($pms as $pid => $pname): ?><option value="<?= $pid ?>" <?= (int) ($edit['pm_user_id'] ?? 0) === (int) $pid ? 'selected' : '' ?>><?= h($pname) ?></option><?php endforeach; ?>
        </select></label>
      <?php endif; ?>
    </div>
    <div class="form-row">
      <label class="field"><span>Tanggal mulai</span><input type="date" name="start_date" value="<?= h($edit['start_date'] ?? '') ?>"></label>
      <label class="field"><span>Tanggal selesai</span><input type="date" name="end_date" value="<?= h($edit['end_date'] ?? '') ?>"></label>
      <label class="field"><span>Status</span>
        <select name="status"><?php foreach (['aktif', 'ditunda', 'selesai'] as $s): ?><option value="<?= $s ?>" <?= ($edit['status'] ?? 'aktif') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="field"><span>Kebutuhan skill proyek</span>
      <div class="chips">
        <?php foreach ($skills as $sid => $sname): ?>
          <label class="chip"><input type="checkbox" name="skills[]" value="<?= $sid ?>" <?= in_array($sid, $pSkills) ? 'checked' : '' ?>><span><?= h($sname) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <label class="field"><span>Skill baru (pisahkan dengan koma)</span><input name="new_skills"></label>
    <div class="form-actions"><a class="btn btn-ghost" href="projects.php">Batal</a><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</dialog>
<?php include __DIR__ . '/includes/footer.php'; ?>
