<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('admin', 'pm');
$canEdit = $u['role'] === 'admin';
$pageTitle = 'Manajemen Data Engineer';
$activeMenu = 'engineers';
$pdo = db();
$th = threshold();
$ws = week_start();

if (is_post()) {
    if (!$canEdit) {
        http_response_code(403);
        exit('Hanya Admin/HR yang dapat mengubah data engineer.');
    }
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $active = !empty($_POST['is_active']) ? 1 : 0;
        $skillIds = array_merge(int_list($_POST['skills'] ?? []), skills_from_text($_POST['new_skills'] ?? ''));
        if ($name === '') {
            flash('error', 'Nama engineer wajib diisi.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Format email tidak valid.');
        } else {
            if ($id) {
                $pdo->prepare('UPDATE engineers SET name = ?, position = ?, email = ?, is_active = ? WHERE id = ?')->execute([$name, $position, $email ?: null, $active, $id]);
            } else {
                $pdo->prepare('INSERT INTO engineers (name, position, email, is_active) VALUES (?, ?, ?, ?)')->execute([$name, $position, $email ?: null, $active]);
                $id = (int) $pdo->lastInsertId();
            }
            sync_skills('engineer_skills', 'engineer_id', $id, $skillIds);
            flash('success', 'Data engineer <b>' . h($name) . '</b> disimpan.');
        }
    } elseif ($action === 'toggle') {
        $pdo->prepare('UPDATE engineers SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        flash('success', 'Status engineer diperbarui.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM engineers WHERE id = ?')->execute([$id]);
        flash('success', 'Engineer dan seluruh alokasinya dihapus.');
    }
    redirect('engineers.php');
}

// --- Filter: pencarian, multi-tag skill (AND), status ---
$q = trim($_GET['q'] ?? '');
$filterSkills = int_list($_GET['skills'] ?? []);
$status = $_GET['status'] ?? 'aktif';

$sql = 'SELECT e.*, (SELECT COALESCE(SUM(a.hours),0) FROM allocations a WHERE a.engineer_id = e.id AND a.week_start = ?) AS week_hours FROM engineers e WHERE 1=1';
$params = [$ws];
if ($q !== '') {
    $sql .= ' AND (e.name LIKE ? OR e.position LIKE ? OR e.email LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($status === 'aktif') $sql .= ' AND e.is_active = 1';
if ($status === 'nonaktif') $sql .= ' AND e.is_active = 0';
foreach ($filterSkills as $sid) {
    $sql .= ' AND EXISTS (SELECT 1 FROM engineer_skills es WHERE es.engineer_id = e.id AND es.skill_id = ?)';
    $params[] = $sid;
}
$sql .= ' ORDER BY e.is_active DESC, e.name';
$st = $pdo->prepare($sql);
$st->execute($params);
$engineers = $st->fetchAll();

$skills = all_skills();
$skillsMap = skills_by_engineer();
$skillCounts = $pdo->query('SELECT s.id, COUNT(es.engineer_id) FROM skills s LEFT JOIN engineer_skills es ON es.skill_id = s.id GROUP BY s.id')->fetchAll(PDO::FETCH_KEY_PAIR);

$edit = null;
if ($canEdit && !empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM engineers WHERE id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$openForm = $canEdit && ($edit || isset($_GET['new']));

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <form method="get" class="filters" id="filterForm">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari nama, posisi, atau email…" class="search">
    <select name="status" onchange="this.form.submit()">
      <option value="aktif" <?= $status === 'aktif' ? 'selected' : '' ?>>Aktif</option>
      <option value="nonaktif" <?= $status === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua status</option>
    </select>
    <button class="btn btn-secondary" type="submit">Terapkan</button>
    <?php if ($q !== '' || $filterSkills || $status !== 'aktif'): ?><a class="btn btn-ghost" href="engineers.php">Reset</a><?php endif; ?>
    <div class="chips chips-filter">
      <span class="muted small">Filter skill (harus memiliki semua):</span>
      <?php foreach ($skills as $sid => $sname): ?>
        <label class="chip"><input type="checkbox" name="skills[]" value="<?= $sid ?>" <?= in_array($sid, $filterSkills) ? 'checked' : '' ?> onchange="this.form.submit()"><span><?= h($sname) ?> <em><?= (int) ($skillCounts[$sid] ?? 0) ?></em></span></label>
      <?php endforeach; ?>
    </div>
  </form>
  <?php if ($canEdit): ?>
    <div class="toolbar-actions"><a class="btn btn-primary" href="engineers.php?new=1"><?= icon('plus') ?>Tambah engineer</a></div>
  <?php endif; ?>
</div>

<section class="card">
  <div class="card-head"><h2>Direktori engineer</h2><span class="muted small"><?= count($engineers) ?> engineer · beban minggu <?= h(week_label($ws)) ?></span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Engineer</th><th>Skill</th><th>Status</th><th class="num">Jam minggu ini</th><th style="width:150px">Utilisasi</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php if (!$engineers): ?><tr><td colspan="6" class="muted center">Tidak ada engineer yang cocok dengan filter.</td></tr><?php endif; ?>
    <?php foreach ($engineers as $e): $wh = (float) $e['week_hours']; ?>
      <tr class="<?= $e['is_active'] ? '' : 'row-muted' ?>">
        <td><div class="person"><div class="avatar sm"><?= h(initials($e['name'])) ?></div><div><b><?= h($e['name']) ?></b><div class="muted small"><?= h($e['position']) ?><?= $e['email'] ? ' · ' . h($e['email']) : '' ?></div></div></div></td>
        <td><div class="tags"><?php foreach ($skillsMap[$e['id']] ?? [] as $sid => $s): ?><span class="tag<?= in_array($sid, $filterSkills) ? ' tag-hit' : '' ?>"><?= h($s) ?></span><?php endforeach; ?></div></td>
        <td><?= $e['is_active'] ? '<span class="badge badge-optimal">Aktif</span>' : '<span class="badge badge-muted">Nonaktif</span>' ?></td>
        <td class="num"><?= jam($wh) ?></td>
        <td><?= $e['is_active'] ? util_bar($wh, $th) . status_badge(util_status($wh, $th)) : '<span class="muted">—</span>' ?></td>
        <?php if ($canEdit): ?>
        <td class="actions">
          <a class="btn btn-ghost btn-sm" href="engineers.php?edit=<?= $e['id'] ?>">Ubah</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $e['id'] ?>">
            <button class="btn btn-ghost btn-sm"><?= $e['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
          <form method="post" data-confirm="Hapus permanen <?= h($e['name']) ?> beserta seluruh riwayat alokasinya? Gunakan Nonaktifkan jika hanya ingin menyembunyikan."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $e['id'] ?>">
            <button class="btn btn-ghost btn-sm text-danger">Hapus</button></form>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php if ($canEdit): $eSkills = $edit ? array_keys($skillsMap[$edit['id']] ?? []) : []; ?>
<dialog class="modal" id="engineerModal" <?= $openForm ? 'data-autoopen' : '' ?>>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="modal-head"><h2><?= $edit ? 'Ubah profil engineer' : 'Tambah engineer' ?></h2><a class="btn btn-ghost btn-icon" href="engineers.php" aria-label="Tutup">✕</a></div>
    <label class="field"><span>Nama lengkap</span><input name="name" required value="<?= h($edit['name'] ?? '') ?>"></label>
    <div class="form-row">
      <label class="field"><span>Posisi / peran</span><input name="position" value="<?= h($edit['position'] ?? '') ?>" placeholder="mis. Backend Developer"></label>
      <label class="field"><span>Email</span><input type="email" name="email" value="<?= h($edit['email'] ?? '') ?>"></label>
    </div>
    <div class="field"><span>Skill (multi-tag)</span>
      <div class="chips">
        <?php foreach ($skills as $sid => $sname): ?>
          <label class="chip"><input type="checkbox" name="skills[]" value="<?= $sid ?>" <?= in_array($sid, $eSkills) ? 'checked' : '' ?>><span><?= h($sname) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <label class="field"><span>Tambah skill baru (pisahkan dengan koma)</span><input name="new_skills" placeholder="mis. Rust, Svelte"></label>
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>> Engineer aktif (dapat dialokasikan)</label>
    <div class="form-actions"><a class="btn btn-ghost" href="engineers.php">Batal</a><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</dialog>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
