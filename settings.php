<?php
require __DIR__ . '/includes/bootstrap.php';

$u = require_role('admin');
$pageTitle = 'Pengaturan Sistem';
$activeMenu = 'settings';
$pdo = db();

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'threshold') {
        $v = round((float) str_replace(',', '.', $_POST['threshold'] ?? '40'), 1);
        if ($v < 1 || $v > 80) {
            flash('error', 'Ambang batas harus di antara 1 dan 80 jam per minggu.');
        } else {
            $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('threshold_hours', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([(string) $v]);
            $pdo->exec('DELETE FROM ai_summary_cache');
            flash('success', 'Ambang batas diperbarui menjadi <b>' . jam($v) . ' jam/minggu</b>. Status utilisasi dan ringkasan AI dihitung ulang.');
        }
    } elseif ($action === 'clear_cache') {
        $pdo->exec('DELETE FROM ai_summary_cache');
        flash('success', 'Cache ringkasan AI dikosongkan.');
    }
    redirect('settings.php');
}

$th = threshold();
$cache = $pdo->query("SELECT COUNT(*) AS n, SUM(source = 'llm') AS llm, MAX(created_at) AS last FROM ai_summary_cache")->fetch();
$aiReady = AI_API_KEY !== '' && function_exists('curl_init');

include __DIR__ . '/includes/header.php';
?>
<div class="grid-2">
  <section class="card">
    <div class="card-head"><h2>Ambang batas jam kerja (threshold)</h2></div>
    <p class="muted">Developer yang total alokasi mingguannya lintas proyek melewati nilai ini akan berstatus <span class="badge badge-over">Overbooked</span> dan memicu peringatan. Standar: 8 jam × 5 hari = 40 jam/minggu.</p>
    <form method="post" class="form">
      <?= csrf_field() ?><input type="hidden" name="action" value="threshold">
      <label class="field"><span>Jam per minggu</span><input type="number" name="threshold" min="1" max="80" step="0.5" value="<?= h($th) ?>" required></label>
      <div class="scale">
        <div><span class="dot dot-idle"></span>Idle &lt; <?= jam($th * 0.5) ?> jam</div>
        <div><span class="dot dot-optimal"></span>Optimal <?= jam($th * 0.5) ?>–<?= jam($th * 0.85) ?> jam</div>
        <div><span class="dot dot-near"></span>Mendekati batas s.d. <?= jam($th) ?> jam</div>
        <div><span class="dot dot-over"></span>Overbooked &gt; <?= jam($th) ?> jam</div>
      </div>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Simpan ambang batas</button></div>
    </form>
  </section>

  <section class="card">
    <div class="card-head"><h2><span class="ai-label"><?= icon('sparkle') ?>Layanan AI</span></h2></div>
    <dl class="meta">
      <div><dt>AI-01 Rekomendasi Top-3</dt><dd><span class="badge badge-optimal">Aktif</span> Service ranking internal (tanpa biaya token)</dd></div>
      <div><dt>AI-02 Ringkasan naratif</dt><dd><?= $aiReady ? '<span class="badge badge-ai">LLM aktif</span> Model ' . h(AI_MODEL) : '<span class="badge badge-near">Mode template</span> API key belum diisi' ?></dd></div>
      <div><dt>Cache ringkasan</dt><dd><?= (int) $cache['n'] ?> entri (<?= (int) $cache['llm'] ?> dari LLM) · terakhir <?= h(tgl_jam($cache['last'])) ?></dd></div>
    </dl>
    <?php if (!$aiReady): ?>
      <p class="muted small">Untuk mengaktifkan ringkasan LLM, isi environment variable <code>ANTHROPIC_API_KEY</code> di server (atau konstanta <code>AI_API_KEY</code> di <code>config.php</code>). Tanpa API key, dashboard tetap berjalan normal dengan ringkasan berbasis template.</p>
    <?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear_cache"><button class="btn btn-secondary" type="submit"><?= icon('refresh') ?>Kosongkan cache ringkasan</button></form>
  </section>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
