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
    ['pm', 'pm@allocadev.test', 'Menyusun alokasi + rekomendasi AI'],
    ['admin', 'admin@allocadev.test', 'Data engineer, threshold, akun'],
    ['engineer', 'andi@allocadev.test', 'Beban kerja pribadi'],
    ['manajemen', 'manajemen@allocadev.test', 'Rekap utilisasi & laporan'],
];
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-body">
<main class="auth">
  <div class="auth-head">
    <div class="brand-name"><?= APP_NAME ?></div>
    <p>Alokasi jam kerja developer lintas proyek.</p>
  </div>

  <section class="auth-card">
    <h2>Masuk</h2>
    <?php if ($error): ?><div class="flash flash-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post" class="form" autocomplete="on">
      <?= csrf_field() ?>
      <label class="field"><span>Email</span>
        <input type="email" name="email" id="email" value="<?= h($email) ?>" required autofocus></label>
      <label class="field"><span>Kata sandi</span>
        <input type="password" name="password" id="password" required></label>
      <button class="btn btn-primary btn-block" type="submit">Masuk</button>
    </form>

    <div class="demo">
      <div class="label">Akun demo</div>
      <table class="demo-table">
        <?php foreach ($demo as [$role, $mail, $desc]): ?>
          <tr><td><?= h(ROLE_LABELS[$role]) ?></td><td><button type="button" class="demo-item" data-email="<?= h($mail) ?>" title="<?= h($desc) ?>"><?= h($mail) ?></button></td></tr>
        <?php endforeach; ?>
      </table>
      <div class="demo-note">Klik email untuk mengisinya. Kata sandi demo ada di README.</div>
    </div>
  </section>

  <div class="auth-foot">UAS Manajemen Proyek Sistem Informasi<br>Kelompok 4 · SI Bilingual 5B · Universitas Sriwijaya</div>
</main>
<script>
document.querySelectorAll('.demo-item').forEach(b => b.addEventListener('click', () => {
  document.getElementById('email').value = b.dataset.email;
  document.getElementById('password').focus();
}));
</script>
</body>
</html>
