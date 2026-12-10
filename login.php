<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';
if (is_post()) {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pw = $_POST['password'] ?? '';
    $st = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
    $st->execute([$email]);
    $user = $st->fetch();
    if ($user && password_verify($pw, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $user['id'];
        redirect('dashboard.php');
    }
    $error = 'Email atau kata sandi salah.';
}

$demo = [
    ['pm', 'pm@sialokasi.test', 'Menyusun alokasi + rekomendasi AI'],
    ['admin', 'admin@sialokasi.test', 'Data engineer, threshold, akun'],
    ['engineer', 'andi@sialokasi.test', 'Beban kerja pribadi'],
    ['manajemen', 'manajemen@sialokasi.test', 'Rekap utilisasi & laporan'],
];
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-body">
<div class="auth-wrap">
  <section class="auth-hero">
    <div class="brand"><div class="brand-mark">SA</div><div><div class="brand-name"><?= APP_NAME ?></div><div class="brand-sub">Alokasi Multi-Proyek</div></div></div>
    <h1>Satu tempat untuk alokasi developer lintas proyek.</h1>
    <p>Cegah developer overbooked dan bentrok penugasan antar-PM dengan pencatatan jam kerja terpusat, peringatan threshold, serta rekomendasi engineer berbasis AI.</p>
    <ul class="hero-points">
      <li><span class="dot dot-over"></span>Peringatan dini saat alokasi melewati 40 jam/minggu</li>
      <li><span class="dot dot-ai"></span>Rekomendasi Top-3 engineer &amp; ringkasan naratif AI</li>
      <li><span class="dot dot-optimal"></span>Dashboard utilisasi untuk PM, Admin/HR, Engineer, Manajemen</li>
    </ul>
    <div class="hero-foot">Proyek UAS Manajemen Proyek Sistem Informasi · Kelompok 4 SIBIL 5B · Universitas Sriwijaya</div>
  </section>

  <section class="auth-card">
    <h2>Masuk</h2>
    <p class="muted">Gunakan akun sesuai peran Anda.</p>
    <?php if ($error): ?><div class="flash flash-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post" class="form" autocomplete="on">
      <?= csrf_field() ?>
      <label class="field"><span>Email</span>
        <input type="email" name="email" id="email" value="<?= h($email) ?>" required autofocus></label>
      <label class="field"><span>Kata sandi</span>
        <input type="password" name="password" id="password" required></label>
      <button class="btn btn-primary btn-block" type="submit">Masuk</button>
    </form>

    <div class="demo-box">
      <div class="demo-title">Akun demo (klik untuk mengisi email)</div>
      <?php foreach ($demo as [$role, $mail, $desc]): ?>
        <button type="button" class="demo-item" data-email="<?= h($mail) ?>">
          <span class="role-badge role-<?= $role ?>"><?= h(ROLE_LABELS[$role]) ?></span>
          <span class="demo-mail"><?= h($mail) ?></span>
          <span class="demo-desc"><?= h($desc) ?></span>
        </button>
      <?php endforeach; ?>
      <div class="demo-note">Kata sandi akun demo tercantum di README.</div>
    </div>
  </section>
</div>
<script>
document.querySelectorAll('.demo-item').forEach(b => b.addEventListener('click', () => {
  document.getElementById('email').value = b.dataset.email;
  document.getElementById('password').focus();
}));
</script>
</body>
</html>
