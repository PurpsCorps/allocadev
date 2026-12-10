<?php
/**
 * Installer: membuat database, tabel, dan data awal (demo).
 * Jalankan sekali di lingkungan lokal (Laragon), lalu hapus / ganti nama file ini di produksi.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/helpers.php';
session_name('SIALOKASI');
session_start();

$message = '';
$done = false;
$installed = false;

try {
    $root = new PDO(
        (DB_SOCKET !== '' ? 'mysql:unix_socket=' . DB_SOCKET : 'mysql:host=' . DB_HOST . ';port=' . DB_PORT) . ';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $exists = $root->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $root->quote(DB_NAME) . " AND table_name = 'users'")->fetchColumn();
    $installed = (bool) $exists;
} catch (PDOException $e) {
    $message = 'Tidak dapat terhubung ke MySQL: ' . $e->getMessage();
    $root = null;
}

if ($root && is_post()) {
    csrf_check();
    if ($installed && empty($_POST['reset'])) {
        $message = 'Database sudah terpasang.';
    } else {
        try {
            install_database($root);
            $done = true;
            $installed = true;
        } catch (Throwable $e) {
            $message = 'Instalasi gagal: ' . $e->getMessage();
        }
    }
}

function install_database(PDO $root): void
{
    $db = str_replace('`', '', DB_NAME);
    $root->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $root->exec("USE `$db`");

    $sql = file_get_contents(__DIR__ . '/database/schema.sql');
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $root->exec($stmt);
    }
    seed($root);
}

function seed(PDO $pdo): void
{
    $pdo->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('threshold_hours', '40')");

    // --- Skill ---
    $skillNames = ['PHP', 'Laravel', 'JavaScript', 'React', 'Vue.js', 'Node.js', 'Flutter', 'Kotlin', 'Python', 'Go',
        'MySQL', 'PostgreSQL', 'UI/UX', 'DevOps', 'Docker', 'QA Testing', 'Machine Learning'];
    $skill = [];
    $st = $pdo->prepare('INSERT INTO skills (name) VALUES (?)');
    foreach ($skillNames as $n) { $st->execute([$n]); $skill[$n] = (int) $pdo->lastInsertId(); }

    // --- Engineer ---
    $engineers = [
        ['Andi Pratama',    'Backend Developer',   ['PHP', 'Laravel', 'MySQL', 'Docker'], 1],
        ['Siti Nurhaliza',  'Frontend Developer',  ['JavaScript', 'React', 'Vue.js', 'UI/UX'], 1],
        ['Budi Santoso',    'Fullstack Developer', ['PHP', 'Laravel', 'JavaScript', 'Vue.js', 'MySQL'], 1],
        ['Dewi Lestari',    'Mobile Developer',    ['Flutter', 'Kotlin'], 1],
        ['Rizky Hidayat',   'Backend Developer',   ['Go', 'PostgreSQL', 'Docker', 'DevOps'], 1],
        ['Nabila Putri',    'UI/UX Designer',      ['UI/UX'], 1],
        ['Fajar Nugroho',   'Data Engineer',       ['Python', 'Machine Learning', 'PostgreSQL'], 1],
        ['Intan Permata',   'QA Engineer',         ['QA Testing', 'JavaScript'], 1],
        ['Yoga Saputra',    'DevOps Engineer',     ['DevOps', 'Docker', 'Go'], 1],
        ['Ayu Wulandari',   'Frontend Developer',  ['React', 'JavaScript', 'Node.js'], 1],
        ['Hendra Wijaya',   'Fullstack Developer', ['Node.js', 'React', 'MySQL'], 1],
        ['Maya Sari',       'Mobile Developer',    ['Flutter', 'Kotlin', 'UI/UX'], 1],
        ['Gilang Ramadhan', 'Fullstack Developer', ['Laravel', 'Vue.js', 'MySQL', 'React', 'Node.js'], 1],
        ['Rani Oktaviani',  'Mobile & QA Engineer', ['Flutter', 'UI/UX', 'QA Testing'], 1],
        ['Rudi Hartono',    'Backend Developer',   ['PHP', 'MySQL'], 0],
    ];
    $eng = [];
    $insE = $pdo->prepare('INSERT INTO engineers (name, position, email, is_active) VALUES (?, ?, ?, ?)');
    $insES = $pdo->prepare('INSERT INTO engineer_skills (engineer_id, skill_id) VALUES (?, ?)');
    foreach ($engineers as [$name, $pos, $skills, $active]) {
        $first = strtolower(strtok($name, ' '));
        $insE->execute([$name, $pos, $first . '@sialokasi.test', $active]);
        $id = (int) $pdo->lastInsertId();
        $eng[$first] = $id;
        foreach ($skills as $s) { $insES->execute([$id, $skill[$s]]); }
    }

    // --- Pengguna (password demo: password123) ---
    $hash = password_hash('password123', PASSWORD_DEFAULT);
    $insU = $pdo->prepare('INSERT INTO users (name, email, password_hash, role, engineer_id) VALUES (?, ?, ?, ?, ?)');
    $insU->execute(['Bima Aditya', 'pm@sialokasi.test', $hash, 'pm', null]);              $pm1 = (int) $pdo->lastInsertId();
    $insU->execute(['Citra Maharani', 'pm2@sialokasi.test', $hash, 'pm', null]);          $pm2 = (int) $pdo->lastInsertId();
    $insU->execute(['Rina Kartika', 'admin@sialokasi.test', $hash, 'admin', null]);
    $insU->execute(['Direktur Operasional', 'manajemen@sialokasi.test', $hash, 'manajemen', null]);
    foreach ($engineers as [$name, , , $active]) {
        if (!$active) continue;
        $first = strtolower(strtok($name, ' '));
        $insU->execute([$name, $first . '@sialokasi.test', $hash, 'engineer', $eng[$first]]);
    }

    // --- Proyek ---
    $ws = week_start();
    $projects = [
        'ecom'   => ['E-Commerce Batik Nusantara',  'PT Batik Nusantara',   $pm1, ['Laravel', 'Vue.js', 'MySQL']],
        'klinik' => ['Aplikasi Mobile Klinik Sehat', 'Klinik Sehat Utama',   $pm1, ['Flutter', 'UI/UX']],
        'logis'  => ['Dashboard Analitik Logistik', 'PT Kirim Cepat',       $pm2, ['Python', 'PostgreSQL', 'React']],
        'erp'    => ['Sistem ERP Manufaktur',       'PT Baja Kuat',         $pm2, ['PHP', 'Laravel', 'MySQL', 'DevOps']],
        'portal' => ['Portal Akademik Kampus',      'Universitas Harapan',  $pm1, ['React', 'Node.js', 'QA Testing']],
    ];
    $proj = [];
    $insP = $pdo->prepare('INSERT INTO projects (name, client, pm_user_id, start_date, end_date, status) VALUES (?, ?, ?, ?, ?, ?)');
    $insPS = $pdo->prepare('INSERT INTO project_skills (project_id, skill_id) VALUES (?, ?)');
    foreach ($projects as $key => [$name, $client, $pm, $skills]) {
        $insP->execute([$name, $client, $pm, week_shift($ws, -8), date('Y-m-d', strtotime(week_shift($ws, 10) . ' +4 days')), 'aktif']);
        $proj[$key] = (int) $pdo->lastInsertId();
        foreach ($skills as $s) { $insPS->execute([$proj[$key], $skill[$s]]); }
    }

    // --- Alokasi jam mingguan (8 minggu ke belakang s.d. 3 minggu ke depan) ---
    $base = [
        ['ecom', 'andi', 24], ['ecom', 'budi', 20], ['ecom', 'siti', 16], ['ecom', 'intan', 8],
        ['klinik', 'dewi', 32], ['klinik', 'maya', 28], ['klinik', 'nabila', 8],
        ['logis', 'fajar', 30], ['logis', 'ayu', 20], ['logis', 'rizky', 10],
        ['erp', 'andi', 22], ['erp', 'budi', 16], ['erp', 'yoga', 12], ['erp', 'rizky', 20],
        ['portal', 'hendra', 30], ['portal', 'ayu', 14], ['portal', 'intan', 8], ['portal', 'siti', 14],
        ['logis', 'rani', 6],
    ];
    $factor = [-7 => 0.6, -6 => 0.7, -5 => 0.8, -4 => 0.95, -3 => 1.0, -2 => 0.85, -1 => 0.95, 0 => 1.0, 1 => 0.9, 2 => 0.6, 3 => 0.4];
    $insA = $pdo->prepare('INSERT INTO allocations (project_id, engineer_id, week_start, hours, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)');
    $pmOf = array_map(fn($p) => $p[2], $projects);
    $totals = [];
    foreach ($factor as $off => $f) {
        $w = week_shift($ws, $off);
        foreach ($base as $i => [$pk, $ek, $h]) {
            $jitter = $off === 0 ? 0 : ((($i + $off + 7) % 3) - 1) * 2;
            $hours = max(0, round($h * $f / 2) * 2 + $jitter);
            if ($hours <= 0) continue;
            $insA->execute([$proj[$pk], $eng[$ek], $w, $hours, null, $pmOf[$pk]]);
            $totals[$w][$ek] = ($totals[$w][$ek] ?? 0) + $hours;
        }
    }

    // --- Log peringatan untuk minggu yang overbooked ---
    $insAl = $pdo->prepare('INSERT INTO alerts (engineer_id, week_start, total_hours, threshold, project_id, triggered_by, is_read) VALUES (?, ?, ?, 40, ?, ?, ?)');
    foreach ($totals as $w => $list) {
        foreach ($list as $ek => $t) {
            if ($t > 40 && $w <= $ws) {
                $insAl->execute([$eng[$ek], $w, $t, $proj['erp'], $pm2, $w < $ws ? 1 : 0]);
            }
        }
    }
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalasi · <?= APP_NAME ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-body">
<div class="auth-card">
  <div class="brand brand-dark"><div class="brand-mark">SA</div><div><div class="brand-name"><?= APP_NAME ?></div><div class="brand-sub">Instalasi database</div></div></div>
  <?php if ($message): ?><div class="flash flash-<?= $done ? 'success' : 'error' ?>"><?= h($message) ?></div><?php endif; ?>
  <?php if ($done): ?>
    <div class="flash flash-success">Database <b><?= h(DB_NAME) ?></b> berhasil dibuat beserta data awal.</div>
    <p class="muted">Semua akun demo memakai kata sandi yang tertulis di README. Demi keamanan, hapus atau ganti nama <code>install.php</code> setelah selesai.</p>
    <a class="btn btn-primary btn-block" href="login.php">Masuk ke aplikasi</a>
  <?php elseif ($root): ?>
    <p>Database tujuan: <b><?= h(DB_NAME) ?></b> di <?= h(DB_SOCKET ?: DB_HOST . ':' . DB_PORT) ?></p>
    <form method="post">
      <?= csrf_field() ?>
      <?php if ($installed): ?>
        <div class="flash flash-warning">Database sudah terpasang. Instal ulang akan <b>menghapus seluruh data</b> dan mengisi ulang data demo.</div>
        <label class="check"><input type="checkbox" name="reset" value="1" required> Ya, hapus dan instal ulang</label>
        <button class="btn btn-danger btn-block" type="submit">Instal ulang</button>
        <a class="btn btn-ghost btn-block" href="login.php">Ke halaman login</a>
      <?php else: ?>
        <p class="muted">Installer akan membuat tabel dan mengisi data demo (15 engineer, 5 proyek, alokasi 11 minggu).</p>
        <button class="btn btn-primary btn-block" type="submit">Pasang sekarang</button>
      <?php endif; ?>
    </form>
  <?php else: ?>
    <p class="muted">Periksa pengaturan koneksi di <code>config.php</code> dan pastikan MySQL di Laragon sudah berjalan.</p>
  <?php endif; ?>
</div>
</body>
</html>
