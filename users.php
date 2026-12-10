<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('admin');
$pageTitle = 'Akun & Hak Akses Pengguna';
$activeMenu = 'users';
$pdo = db();

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? '';
        $engineerId = $role === 'engineer' ? ((int) ($_POST['engineer_id'] ?? 0) ?: null) : null;
        $password = $_POST['password'] ?? '';
        $active = !empty($_POST['is_active']) ? 1 : 0;

        $err = null;
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Nama dan email valid wajib diisi.';
        elseif (!isset(ROLE_LABELS[$role])) $err = 'Peran tidak valid.';
        elseif (!$id && strlen($password) < 8) $err = 'Kata sandi minimal 8 karakter.';
        elseif ($id && $password !== '' && strlen($password) < 8) $err = 'Kata sandi baru minimal 8 karakter.';
        elseif ($id === (int) $u['id'] && ($role !== 'admin' || !$active)) $err = 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.';
        else {
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $st->execute([$email, $id]);
            if ($st->fetch()) $err = 'Email sudah dipakai akun lain.';
        }

        if ($err) {
            flash('error', h($err));
        } else {
            if ($id) {
                $pdo->prepare('UPDATE users SET name = ?, email = ?, role = ?, engineer_id = ?, is_active = ? WHERE id = ?')->execute([$name, $email, $role, $engineerId, $active, $id]);
                if ($password !== '') {
                    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
                }
            } else {
                $pdo->prepare('INSERT INTO users (name, email, password_hash, role, engineer_id, is_active) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $engineerId, $active]);
            }
            flash('success', 'Akun <b>' . h($email) . '</b> disimpan.');
        }
    } elseif ($action === 'delete') {
        if ($id === (int) $u['id']) {
            flash('error', 'Anda tidak dapat menghapus akun sendiri.');
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            flash('success', 'Akun dihapus.');
        }
    }
    redirect('users.php');
}

$roleFilter = $_GET['role'] ?? '';
$sql = 'SELECT us.*, e.name AS engineer_name FROM users us LEFT JOIN engineers e ON e.id = us.engineer_id';
$params = [];
if (isset(ROLE_LABELS[$roleFilter])) { $sql .= ' WHERE us.role = ?'; $params[] = $roleFilter; }
$sql .= " ORDER BY FIELD(us.role, 'admin', 'manajemen', 'pm', 'engineer'), us.name";
$st = $pdo->prepare($sql);
$st->execute($params);
$users = $st->fetchAll();
$roleCounts = $pdo->query('SELECT role, COUNT(*) FROM users GROUP BY role')->fetchAll(PDO::FETCH_KEY_PAIR);
$engineers = $pdo->query('SELECT id, name FROM engineers WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);

$edit = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([(int) $_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$openForm = $edit || isset($_GET['new']);

$access = [
    'Dashboard beban kerja'        => ['pm' => 'Tim', 'admin' => 'Tim', 'engineer' => 'Pribadi', 'manajemen' => 'Tim'],
    'Data engineer & skill'        => ['pm' => 'Lihat', 'admin' => 'Kelola', 'engineer' => '—', 'manajemen' => '—'],
    'Proyek'                       => ['pm' => 'Kelola milik sendiri', 'admin' => 'Kelola', 'engineer' => '—', 'manajemen' => '—'],
    'Alokasi + rekomendasi Top-3'  => ['pm' => 'Kelola', 'admin' => '—', 'engineer' => '—', 'manajemen' => '—'],
    'Peringatan threshold'         => ['pm' => 'Lihat', 'admin' => 'Lihat', 'engineer' => '—', 'manajemen' => 'Lihat'],
    'Laporan & rekap (unduh)'      => ['pm' => 'Ya', 'admin' => 'Ya', 'engineer' => '—', 'manajemen' => 'Ya'],
    'Pengaturan threshold & akun'  => ['pm' => '—', 'admin' => 'Kelola', 'engineer' => '—', 'manajemen' => '—'],
];

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <div class="segmented">
    <a class="<?= $roleFilter === '' ? 'active' : '' ?>" href="users.php">Semua <em><?= array_sum($roleCounts) ?></em></a>
    <?php foreach (ROLE_LABELS as $r => $label): ?><a class="<?= $roleFilter === $r ? 'active' : '' ?>" href="users.php?role=<?= $r ?>"><?= h($label) ?> <em><?= (int) ($roleCounts[$r] ?? 0) ?></em></a><?php endforeach; ?>
  </div>
  <div class="toolbar-actions"><a class="btn btn-primary" href="users.php?new=1"><?= icon('plus') ?>Tambah akun</a></div>
</div>

<section class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Profil engineer</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $x): ?>
      <tr class="<?= $x['is_active'] ? '' : 'row-muted' ?>">
        <td><div class="person"><div class="avatar sm"><?= h(initials($x['name'])) ?></div><b><?= h($x['name']) ?></b></div></td>
        <td class="small"><?= h($x['email']) ?></td>
        <td><span class="role-badge role-<?= h($x['role']) ?>"><?= h(ROLE_LABELS[$x['role']]) ?></span></td>
        <td class="small"><?= h($x['engineer_name'] ?? '—') ?></td>
        <td><?= $x['is_active'] ? '<span class="badge badge-optimal">Aktif</span>' : '<span class="badge badge-muted">Nonaktif</span>' ?></td>
        <td class="actions">
          <a class="btn btn-ghost btn-sm" href="users.php?edit=<?= $x['id'] ?>">Ubah</a>
          <?php if ((int) $x['id'] !== (int) $u['id']): ?>
          <form method="post" data-confirm="Hapus akun <?= h($x['email']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $x['id'] ?>"><button class="btn btn-ghost btn-sm text-danger">Hapus</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="card">
  <div class="card-head"><h2>Matriks hak akses (RBAC 4 peran)</h2></div>
  <div class="table-wrap"><table class="table table-matrix">
    <thead><tr><th>Modul</th><?php foreach (ROLE_LABELS as $label): ?><th><?= h($label) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($access as $mod => $r): ?>
      <tr><td><b><?= h($mod) ?></b></td><?php foreach (array_keys(ROLE_LABELS) as $k): ?><td class="<?= $r[$k] === '—' ? 'muted' : '' ?>"><?= h($r[$k]) ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<dialog class="modal" id="userModal" <?= $openForm ? 'data-autoopen' : '' ?>>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <div class="modal-head"><h2><?= $edit ? 'Ubah akun' : 'Tambah akun' ?></h2><a class="btn btn-ghost btn-icon" href="users.php" aria-label="Tutup">✕</a></div>
    <label class="field"><span>Nama</span><input name="name" required value="<?= h($edit['name'] ?? '') ?>"></label>
    <label class="field"><span>Email</span><input type="email" name="email" required value="<?= h($edit['email'] ?? '') ?>"></label>
    <div class="form-row">
      <label class="field"><span>Peran</span>
        <select name="role" id="roleSelect"><?php foreach (ROLE_LABELS as $r => $label): ?><option value="<?= $r ?>" <?= ($edit['role'] ?? 'pm') === $r ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
      <label class="field" id="engineerField"><span>Hubungkan ke profil engineer</span>
        <select name="engineer_id"><option value="">— Tidak ada —</option><?php foreach ($engineers as $eid => $en): ?><option value="<?= $eid ?>" <?= (int) ($edit['engineer_id'] ?? 0) === (int) $eid ? 'selected' : '' ?>><?= h($en) ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="field"><span><?= $edit ? 'Kata sandi baru (kosongkan jika tidak diubah)' : 'Kata sandi (min. 8 karakter)' ?></span><input type="password" name="password" minlength="8" <?= $edit ? '' : 'required' ?> autocomplete="new-password"></label>
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>> Akun aktif</label>
    <div class="form-actions"><a class="btn btn-ghost" href="users.php">Batal</a><button class="btn btn-primary" type="submit">Simpan</button></div>
  </form>
</dialog>
<script>
const rs = document.getElementById('roleSelect'), ef = document.getElementById('engineerField');
const syncRole = () => ef.style.display = rs.value === 'engineer' ? '' : 'none';
rs.addEventListener('change', syncRole); syncRole();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
