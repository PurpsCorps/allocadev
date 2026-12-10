<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/recommend.php';

$u = require_role('pm');
$pageTitle = 'Manajemen Alokasi Proyek';
$activeMenu = 'allocations';
$th = threshold();
$pdo = db();

$ws = week_start($_GET['week'] ?? ($_POST['week'] ?? null));
$errors = [];
$old = [];

/** Pastikan proyek milik PM yang login. */
function own_project(int $pid, int $uid): ?array
{
    $st = db()->prepare('SELECT * FROM projects WHERE id = ? AND pm_user_id = ?');
    $st->execute([$pid, $uid]);
    return $st->fetch() ?: null;
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT a.id FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.id = ? AND p.pm_user_id = ?');
        $st->execute([$id, $u['id']]);
        if ($st->fetch()) {
            $pdo->prepare('DELETE FROM allocations WHERE id = ?')->execute([$id]);
            flash('success', 'Alokasi dihapus.');
        } else {
            flash('error', 'Alokasi tidak ditemukan atau bukan milik proyek Anda.');
        }
        redirect('allocations.php?week=' . $ws);
    }

    if ($action === 'save') {
        $editId = (int) ($_POST['id'] ?? 0);
        $pid = (int) ($_POST['project_id'] ?? 0);
        $eid = (int) ($_POST['engineer_id'] ?? 0);
        $hours = round((float) str_replace(',', '.', $_POST['hours'] ?? '0'), 1);
        $notes = trim($_POST['notes'] ?? '');
        $skills = int_list($_POST['skills'] ?? []);
        $old = compact('editId', 'pid', 'eid', 'hours', 'notes', 'skills');

        $project = own_project($pid, (int) $u['id']);
        if (!$project) $errors[] = 'Pilih proyek yang Anda kelola.';
        $st = $pdo->prepare('SELECT * FROM engineers WHERE id = ? AND is_active = 1');
        $st->execute([$eid]);
        $engineer = $st->fetch();
        if (!$engineer) $errors[] = 'Pilih engineer aktif.';
        if ($hours <= 0 || $hours > 80) $errors[] = 'Jam kerja harus di antara 0,5 dan 80 jam.';

        $existing = null;
        if ($editId) {
            $st = $pdo->prepare('SELECT a.* FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.id = ? AND p.pm_user_id = ?');
            $st->execute([$editId, $u['id']]);
            $existing = $st->fetch();
            if (!$existing) $errors[] = 'Alokasi yang diubah tidak ditemukan.';
        }

        if (!$errors) {
            // Total jam lintas proyek setelah alokasi ini disimpan
            $current = $editId
                ? engineer_hours($eid, $ws, $editId)
                : engineer_hours($eid, $ws, null, $pid);
            if ($editId) {
                // jika baris lain dengan kombinasi yang sama sudah ada, tolak agar tidak dobel
                $st = $pdo->prepare('SELECT id FROM allocations WHERE project_id = ? AND engineer_id = ? AND week_start = ? AND id <> ?');
                $st->execute([$pid, $eid, $ws, $editId]);
                if ($st->fetch()) $errors[] = 'Engineer ini sudah memiliki alokasi pada proyek dan minggu yang sama. Ubah baris tersebut saja.';
            }
            $after = $current + $hours;
            if (!$errors && $after > $th && empty($_POST['confirm_over'])) {
                $errors[] = sprintf('Alokasi ini membuat %s mencapai %s jam (batas %s jam). Centang konfirmasi jika tetap ingin menyimpan.', h($engineer['name']), jam($after), jam($th));
                $old['needConfirm'] = true;
            }
        }

        if (!$errors) {
            if ($editId) {
                $pdo->prepare('UPDATE allocations SET project_id = ?, engineer_id = ?, week_start = ?, hours = ?, notes = ? WHERE id = ?')
                    ->execute([$pid, $eid, $ws, $hours, $notes ?: null, $editId]);
                $allocId = $editId;
            } else {
                $pdo->prepare('INSERT INTO allocations (project_id, engineer_id, week_start, hours, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE hours = VALUES(hours), notes = VALUES(notes), created_by = VALUES(created_by)')
                    ->execute([$pid, $eid, $ws, $hours, $notes ?: null, $u['id']]);
                $allocId = (int) $pdo->lastInsertId();
            }

            // Riwayat rekomendasi untuk audit keputusan (FR-09)
            $rec = recommend_engineers($skills, $hours, $ws, $pid);
            $top = array_map(fn($i) => ['id' => $i['id'], 'name' => $i['name'], 'score' => $i['score'], 'skill_match' => $i['skill_match'], 'remaining' => $i['remaining']], $rec['items']);
            $inTop = in_array($eid, array_column($top, 'id'), true);
            $skillNames = array_intersect_key(all_skills(), array_flip($skills));
            $pdo->prepare('INSERT INTO recommendation_logs (project_id, week_start, required_skills, hours, results, chosen_engineer_id, chosen_in_top3, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$pid, $ws, implode(', ', $skillNames) ?: null, $hours, json_encode($top, JSON_UNESCAPED_UNICODE), $eid, $inTop ? 1 : 0, $u['id']]);

            // Peringatan threshold (FR-05)
            if ($after > $th) {
                $pdo->prepare('INSERT INTO alerts (engineer_id, week_start, total_hours, threshold, project_id, triggered_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$eid, $ws, $after, $th, $pid, $u['id']]);
                flash('warning', sprintf('Alokasi disimpan, namun <b>%s overbooked</b>: %s jam dari batas %s jam. Peringatan dicatat.', h($engineer['name']), jam($after), jam($th)));
            } else {
                flash('success', sprintf('Alokasi %s ke <b>%s</b> disimpan. Total minggu ini: %s / %s jam.', h($engineer['name']), h($project['name']), jam($after), jam($th)));
            }
            redirect('allocations.php?week=' . $ws);
        }
    }
}

// --- Data untuk form ---
$st = $pdo->prepare("SELECT * FROM projects WHERE pm_user_id = ? AND status = 'aktif' ORDER BY name");
$st->execute([$u['id']]);
$myProjects = $st->fetchAll();
$projectSkills = skills_by_project();
$skills = all_skills();
$engineers = $pdo->query('SELECT id, name, position FROM engineers WHERE is_active = 1 ORDER BY name')->fetchAll();

$edit = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT a.* FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.id = ? AND p.pm_user_id = ?');
    $st->execute([(int) $_GET['edit'], $u['id']]);
    $edit = $st->fetch() ?: null;
    if ($edit) {
        $ws = $edit['week_start'];
        $old = [
            'editId' => (int) $edit['id'], 'pid' => (int) $edit['project_id'], 'eid' => (int) $edit['engineer_id'],
            'hours' => (float) $edit['hours'], 'notes' => $edit['notes'],
            'skills' => array_keys($projectSkills[(int) $edit['project_id']] ?? []),
        ];
    }
}
$oldPid = $old['pid'] ?? ($myProjects[0]['id'] ?? 0);
$oldSkills = $old['skills'] ?? array_keys($projectSkills[$oldPid] ?? []);

// Alokasi minggu ini pada proyek saya + total lintas proyek engineer (termasuk proyek PM lain)
$st = $pdo->prepare('SELECT a.*, p.name AS project, e.name AS engineer, e.position,
                        (SELECT SUM(a2.hours) FROM allocations a2 WHERE a2.engineer_id = a.engineer_id AND a2.week_start = a.week_start) AS week_total,
                        (SELECT COUNT(DISTINCT p2.pm_user_id) FROM allocations a3 JOIN projects p2 ON p2.id = a3.project_id WHERE a3.engineer_id = a.engineer_id AND a3.week_start = a.week_start) AS pm_count
                     FROM allocations a JOIN projects p ON p.id = a.project_id JOIN engineers e ON e.id = a.engineer_id
                     WHERE a.week_start = ? AND p.pm_user_id = ? ORDER BY p.name, e.name');
$st->execute([$ws, $u['id']]);
$allocs = $st->fetchAll();

include __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <div>
    <div class="eyebrow">Minggu alokasi</div>
    <?= week_nav('allocations.php', $ws) ?>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash flash-error"><?= implode('<br>', $errors) ?></div>
<?php endif; ?>

<?php if (!$myProjects): ?>
  <div class="card empty-state"><div class="empty-icon"><?= icon('folder') ?></div><h2>Belum ada proyek aktif</h2><p>Buat proyek terlebih dahulu sebelum menyusun alokasi.</p><a class="btn btn-primary" href="projects.php">Kelola proyek</a></div>
<?php else: ?>
<div class="split">
  <section class="card">
    <div class="card-head"><h2><?= $edit || !empty($old['editId']) ? 'Ubah alokasi' : 'Form penugasan developer' ?></h2>
      <?php if ($edit || !empty($old['editId'])): ?><a class="btn btn-ghost btn-sm" href="allocations.php?week=<?= h($ws) ?>">Batal ubah</a><?php endif; ?></div>
    <form method="post" class="form" id="allocForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($old['editId'] ?? 0) ?>">
      <input type="hidden" name="week" value="<?= h($ws) ?>" id="weekInput">

      <div class="form-row">
        <label class="field"><span>Proyek</span>
          <select name="project_id" id="projectSelect" required>
            <?php foreach ($myProjects as $p): ?>
              <option value="<?= $p['id'] ?>" data-skills="<?= h(json_encode(array_keys($projectSkills[$p['id']] ?? []))) ?>" <?= (int) $p['id'] === (int) $oldPid ? 'selected' : '' ?>><?= h($p['name']) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="field"><span>Minggu / periode</span>
          <input type="text" value="<?= h(week_label($ws)) ?>" readonly class="readonly"></label>
      </div>

      <div class="field"><span>Kebutuhan skill</span>
        <div class="chips" id="skillChips">
          <?php foreach ($skills as $sid => $sname): ?>
            <label class="chip"><input type="checkbox" name="skills[]" value="<?= $sid ?>" <?= in_array($sid, $oldSkills) ? 'checked' : '' ?>><span><?= h($sname) ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-row">
        <label class="field"><span>Alokasi jam / minggu</span>
          <input type="number" name="hours" id="hoursInput" min="0.5" max="80" step="0.5" value="<?= h($old['hours'] ?? 16) ?>" required></label>
        <label class="field"><span>Engineer</span>
          <select name="engineer_id" id="engineerSelect" required>
            <option value="">— Pilih engineer —</option>
            <?php foreach ($engineers as $e): ?>
              <option value="<?= $e['id'] ?>" <?= (int) ($old['eid'] ?? 0) === (int) $e['id'] ? 'selected' : '' ?>><?= h($e['name']) ?> · <?= h($e['position']) ?></option>
            <?php endforeach; ?>
          </select></label>
      </div>

      <div class="preview" id="preview" hidden>
        <div class="preview-head"><span>Pratinjau total jam pasca-alokasi</span><b id="previewText"></b></div>
        <div class="bar lg"><span class="bar-fill" id="previewBar"></span></div>
        <div class="preview-sub" id="previewSub"></div>
      </div>
      <div class="warn-banner" id="overWarn" hidden>
        <?= icon('alert') ?>
        <div><b>Melewati ambang batas <?= jam($th) ?> jam/minggu.</b> <span id="overText"></span>
          <label class="check mt-8"><input type="checkbox" name="confirm_over" value="1" id="confirmOver" <?= !empty($_POST['confirm_over']) ? 'checked' : '' ?>> Saya memahami risikonya dan tetap menyimpan alokasi ini</label>
        </div>
      </div>

      <label class="field"><span>Catatan (opsional)</span>
        <input type="text" name="notes" maxlength="255" value="<?= h($old['notes'] ?? '') ?>" placeholder="mis. sprint integrasi pembayaran"></label>

      <div class="form-actions">
        <button class="btn btn-primary" type="submit">Simpan alokasi</button>
      </div>
    </form>
  </section>

  <aside class="card ai-panel">
    <div class="card-head">
      <h2><span class="ai-label"><?= icon('sparkle') ?>Rekomendasi Top-3 Engineer</span></h2>
    </div>
    <p class="muted small">Skor = 70% kecocokan skill + 30% sisa kapasitas. Engineer yang akan overbooked otomatis dikeluarkan. Keputusan tetap di tangan Anda.</p>
    <div id="recList" class="rec-list"><div class="muted">Memuat rekomendasi…</div></div>
    <div id="recMeta" class="muted small"></div>
  </aside>
</div>
<?php endif; ?>

<section class="card">
  <div class="card-head"><h2>Alokasi proyek Anda · <?= h(week_label($ws)) ?></h2><span class="muted small">Total jam dihitung lintas seluruh proyek, termasuk proyek PM lain</span></div>
  <?php if (!$allocs): ?>
    <p class="muted">Belum ada alokasi pada minggu ini.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Proyek</th><th>Engineer</th><th class="num">Jam proyek</th><th class="num">Total lintas proyek</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($allocs as $a): $stt = util_status((float) $a['week_total'], $th); ?>
      <tr>
        <td><b><?= h($a['project']) ?></b><?= $a['notes'] ? '<div class="muted small">' . h($a['notes']) . '</div>' : '' ?></td>
        <td><?= h($a['engineer']) ?><div class="muted small"><?= h($a['position']) ?><?= (int) $a['pm_count'] > 1 ? ' · <span class="text-near">dipakai ' . (int) $a['pm_count'] . ' PM</span>' : '' ?></div></td>
        <td class="num"><?= jam($a['hours']) ?></td>
        <td class="num"><b><?= jam($a['week_total']) ?></b><span class="muted">/<?= jam($th) ?></span></td>
        <td><?= status_badge($stt) ?></td>
        <td class="actions">
          <a class="btn btn-ghost btn-sm" href="allocations.php?edit=<?= $a['id'] ?>">Ubah</a>
          <form method="post" data-confirm="Hapus alokasi <?= h($a['engineer']) ?> pada <?= h($a['project']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><input type="hidden" name="week" value="<?= h($ws) ?>">
            <button class="btn btn-ghost btn-sm text-danger">Hapus</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(() => {
  const form = document.getElementById('allocForm');
  if (!form) return;
  const TH = <?= json_encode($th) ?>;
  const editId = <?= (int) ($old['editId'] ?? 0) ?>;
  const editEngineer = <?= (int) ($edit['engineer_id'] ?? 0) ?>;
  const editHours = <?= json_encode((float) ($edit['hours'] ?? 0)) ?>;
  const editProject = <?= (int) ($edit['project_id'] ?? 0) ?>;
  const projectSel = document.getElementById('projectSelect');
  const engineerSel = document.getElementById('engineerSelect');
  const hoursIn = document.getElementById('hoursInput');
  const chips = document.getElementById('skillChips');
  let loads = {};
  let timer;

  const fmt = n => (Math.round(n * 10) / 10).toLocaleString('id-ID');
  const status = pct => pct > 100 ? ['over', 'Overbooked'] : pct > 85 ? ['near', 'Mendekati Batas'] : pct >= 50 ? ['optimal', 'Optimal'] : ['idle', 'Idle'];
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

  projectSel.addEventListener('change', () => {
    const want = JSON.parse(projectSel.selectedOptions[0].dataset.skills || '[]').map(String);
    chips.querySelectorAll('input').forEach(c => c.checked = want.includes(c.value));
    refresh();
  });
  chips.addEventListener('change', refresh);
  hoursIn.addEventListener('input', () => { preview(); refresh(); });
  engineerSel.addEventListener('change', preview);

  function refresh() {
    clearTimeout(timer);
    timer = setTimeout(load, 250);
  }

  async function load() {
    const params = new URLSearchParams({project_id: projectSel.value, week: document.getElementById('weekInput').value, hours: hoursIn.value || 0});
    chips.querySelectorAll('input:checked').forEach(c => params.append('skills[]', c.value));
    const list = document.getElementById('recList');
    try {
      const res = await fetch('api/recommend.php?' + params);
      const data = await res.json();
      if (data.error) throw new Error(data.error);
      loads = data.loads || {};
      // saat mengubah alokasi lama ke proyek lain, jam lama milik engineer tetap tercatat pada proyek asalnya
      if (editId && editProject && editProject !== +projectSel.value && editEngineer) {
        loads[editEngineer] = Math.max(0, (loads[editEngineer] || 0) - editHours);
      }
      render(data);
      preview();
    } catch (e) {
      list.innerHTML = '<div class="muted">Rekomendasi tidak tersedia: ' + esc(e.message) + '. Anda tetap dapat memilih engineer secara manual.</div>';
    }
  }

  function render(data) {
    const list = document.getElementById('recList');
    if (!data.items.length) {
      list.innerHTML = '<div class="empty-rec">Tidak ada engineer yang cocok dan masih memiliki kapasitas. Kurangi jam atau ubah kebutuhan skill.</div>';
    } else {
      list.innerHTML = data.items.map((it, i) => {
        const pctAfter = it.after / TH * 100;
        const [k] = status(pctAfter);
        return `<div class="rec-card">
          <div class="rec-rank">#${i + 1}</div>
          <div class="rec-body">
            <div class="rec-top"><b>${esc(it.name)}</b><span class="score">${fmt(it.score)}</span></div>
            <div class="muted small">${esc(it.position || '')}</div>
            <div class="rec-badges"><span class="badge badge-ai">Skill ${it.skill_match}%</span>
              ${it.matched_skills.map(s => `<span class="tag">${esc(s)}</span>`).join('')}
              ${it.missing_skills.map(s => `<span class="tag tag-missing" title="Tidak dimiliki">${esc(s)}</span>`).join('')}</div>
            <div class="rec-cap"><span>Sisa jam: <b>${fmt(it.remaining)}</b></span><span>Setelah: ${fmt(it.after)}/${fmt(TH)}</span></div>
            <div class="bar"><span class="bar-fill fill-${k}" style="width:${Math.min(100, pctAfter)}%"></span></div>
          </div>
          <button type="button" class="btn btn-secondary btn-sm" data-pick="${it.id}">Pilih</button>
        </div>`;
      }).join('');
      list.querySelectorAll('[data-pick]').forEach(b => b.addEventListener('click', () => {
        engineerSel.value = b.dataset.pick;
        preview();
        engineerSel.focus();
      }));
    }
    document.getElementById('recMeta').textContent = `${data.candidates} kandidat memenuhi syarat · ${data.excluded_overbooked} dikeluarkan karena akan melewati batas`
      + (data.already_assigned ? ` · ${data.already_assigned} sudah bertugas di proyek ini.` : '.');
  }

  function preview() {
    const eid = engineerSel.value;
    const box = document.getElementById('preview');
    const warn = document.getElementById('overWarn');
    if (!eid) { box.hidden = true; warn.hidden = true; return; }
    const cur = loads[eid] || 0;
    const h = parseFloat(hoursIn.value) || 0;
    const after = cur + h;
    const pct = after / TH * 100;
    const [k, label] = status(pct);
    box.hidden = false;
    box.className = 'preview preview-' + k;
    document.getElementById('previewText').textContent = `${fmt(after)} / ${fmt(TH)} jam (${Math.round(pct)}%) · ${label}`;
    const bar = document.getElementById('previewBar');
    bar.className = 'bar-fill fill-' + k;
    bar.style.width = Math.min(100, pct) + '%';
    document.getElementById('previewSub').textContent = `Sudah teralokasi ${fmt(cur)} jam di proyek lain minggu ini + ${fmt(h)} jam baru.`;
    warn.hidden = pct <= 100;
    document.getElementById('overText').textContent = `Total akan menjadi ${fmt(after)} jam.`;
  }

  load();
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
