<?php
// ---------------------------------------------------------------------
// Helper umum
// ---------------------------------------------------------------------
function h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(csrf_token(), (string)$t)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.');
    }
}

function int_list($v): array
{
    if (!is_array($v)) return [];
    return array_values(array_unique(array_filter(array_map('intval', $v), fn($x) => $x > 0)));
}

// ---------------------------------------------------------------------
// Pengaturan
// ---------------------------------------------------------------------
function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$key] ?? $default;
}

function threshold(): float
{
    return (float) setting('threshold_hours', 40);
}

// ---------------------------------------------------------------------
// Tanggal & minggu kerja (Senin - Jumat)
// ---------------------------------------------------------------------
const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function week_start(?string $date = null): string
{
    $ts = ($date && strtotime($date) !== false) ? strtotime($date) : time();
    $dow = (int) date('N', $ts);
    return date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $ts));
}

function week_shift(string $ws, int $weeks): string
{
    return date('Y-m-d', strtotime(($weeks >= 0 ? '+' : '') . $weeks . ' weeks', strtotime($ws)));
}

function tgl(?string $d, bool $year = true): string
{
    if (!$d) return '-';
    $ts = strtotime($d);
    return date('d', $ts) . ' ' . BULAN[(int) date('n', $ts) - 1] . ($year ? ' ' . date('Y', $ts) : '');
}

function tgl_jam(?string $d): string
{
    if (!$d) return '-';
    return tgl($d) . ', ' . date('H:i', strtotime($d));
}

function week_label(string $ws): string
{
    return tgl($ws, false) . ' – ' . tgl(date('Y-m-d', strtotime($ws . ' +4 days')));
}

function jam($n): string
{
    $n = (float) $n;
    return floor($n) == $n ? number_format($n, 0, ',', '.') : number_format($n, 1, ',', '.');
}

// ---------------------------------------------------------------------
// Status utilisasi (Design System Tabel 9.1)
// Idle < 50% | Optimal 50-85% | Mendekati Batas 86-100% | Overbooked > 100%
// ---------------------------------------------------------------------
function util_status(float $hours, ?float $th = null): array
{
    $th = $th ?? threshold();
    $pct = $th > 0 ? $hours / $th * 100 : 0;
    if ($pct > 100)      { $key = 'over';    $label = 'Overbooked'; }
    elseif ($pct > 85)   { $key = 'near';    $label = 'Mendekati Batas'; }
    elseif ($pct >= 50)  { $key = 'optimal'; $label = 'Optimal'; }
    else                 { $key = 'idle';    $label = 'Idle'; }
    return ['key' => $key, 'label' => $label, 'pct' => (int) round($pct)];
}

function status_badge(array $st): string
{
    return '<span class="badge badge-' . $st['key'] . '">' . h($st['label']) . '</span>';
}

function util_bar(float $hours, float $th): string
{
    $st = util_status($hours, $th);
    $w = $th > 0 ? min(100, $hours / $th * 100) : 0;
    return '<div class="bar" title="' . jam($hours) . ' / ' . jam($th) . ' jam"><span class="bar-fill fill-' . $st['key'] . '" style="width:' . round($w, 1) . '%"></span></div>';
}

// ---------------------------------------------------------------------
// Data beban kerja
// ---------------------------------------------------------------------
function all_skills(): array
{
    return db()->query('SELECT id, name FROM skills ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** engineer_id => [skill_id => skill_name] */
function skills_by_engineer(): array
{
    $map = [];
    $rows = db()->query('SELECT es.engineer_id, s.id, s.name FROM engineer_skills es JOIN skills s ON s.id = es.skill_id ORDER BY s.name')->fetchAll();
    foreach ($rows as $r) {
        $map[(int) $r['engineer_id']][(int) $r['id']] = $r['name'];
    }
    return $map;
}

/** project_id => [skill_id => skill_name] */
function skills_by_project(): array
{
    $map = [];
    $rows = db()->query('SELECT ps.project_id, s.id, s.name FROM project_skills ps JOIN skills s ON s.id = ps.skill_id ORDER BY s.name')->fetchAll();
    foreach ($rows as $r) {
        $map[(int) $r['project_id']][(int) $r['id']] = $r['name'];
    }
    return $map;
}

/** Total jam mingguan engineer lintas proyek, opsional mengecualikan satu baris alokasi / proyek. */
function engineer_hours(int $eid, string $ws, ?int $excludeAllocId = null, ?int $excludeProjectId = null): float
{
    $sql = 'SELECT COALESCE(SUM(hours),0) FROM allocations WHERE engineer_id = ? AND week_start = ?';
    $p = [$eid, $ws];
    if ($excludeAllocId) { $sql .= ' AND id <> ?'; $p[] = $excludeAllocId; }
    if ($excludeProjectId) { $sql .= ' AND project_id <> ?'; $p[] = $excludeProjectId; }
    $st = db()->prepare($sql);
    $st->execute($p);
    return (float) $st->fetchColumn();
}

/** Beban kerja seluruh engineer aktif pada satu minggu. */
function workload_rows(string $ws): array
{
    $st = db()->prepare(
        'SELECT e.id, e.name, e.position, COALESCE(SUM(a.hours),0) AS total, COUNT(a.id) AS project_count
         FROM engineers e
         LEFT JOIN allocations a ON a.engineer_id = e.id AND a.week_start = ?
         WHERE e.is_active = 1
         GROUP BY e.id, e.name, e.position
         ORDER BY total DESC, e.name'
    );
    $st->execute([$ws]);
    $th = threshold();
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['total'] = (float) $r['total'];
        $r['status'] = util_status($r['total'], $th);
    }
    return $rows;
}

/** Simpan relasi multi-tag skill (engineer_skills / project_skills). */
function sync_skills(string $table, string $col, int $ownerId, array $skillIds): void
{
    if (!in_array($table, ['engineer_skills', 'project_skills'], true)) return;
    $pdo = db();
    $pdo->prepare("DELETE FROM $table WHERE $col = ?")->execute([$ownerId]);
    $ins = $pdo->prepare("INSERT IGNORE INTO $table ($col, skill_id) VALUES (?, ?)");
    foreach ($skillIds as $sid) {
        $ins->execute([$ownerId, (int) $sid]);
    }
}

/** Ubah teks "Rust, Svelte" menjadi id skill (membuat skill baru bila belum ada). */
function skills_from_text(string $text): array
{
    $ids = [];
    $pdo = db();
    foreach (array_filter(array_map('trim', explode(',', $text))) as $name) {
        $name = mb_substr($name, 0, 60);
        $st = $pdo->prepare('SELECT id FROM skills WHERE name = ?');
        $st->execute([$name]);
        $id = $st->fetchColumn();
        if (!$id) {
            $pdo->prepare('INSERT INTO skills (name) VALUES (?)')->execute([$name]);
            $id = $pdo->lastInsertId();
        }
        $ids[] = (int) $id;
    }
    return $ids;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $s = mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1);
    return mb_strtoupper($s ?: '?');
}

function icon(string $name): string
{
    $p = [
        'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'folder'   => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'bell'     => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'file'     => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'sparkle'  => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
        'alert'    => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5M12 15V3"/>',
        'chevron-left'  => '<path d="M15 18l-6-6 6-6"/>',
        'chevron-right' => '<path d="M9 18l6-6-6-6"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'print'    => '<path d="M6 9V2h12v7"/><rect x="6" y="14" width="12" height="8"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

/** Navigasi minggu (sebelumnya / pilih tanggal / berikutnya). */
function week_nav(string $page, string $ws, array $extra = []): string
{
    $q = fn($w) => h($page . '?' . http_build_query(array_merge($extra, ['week' => $w])));
    $hidden = '';
    foreach ($extra as $k => $v) {
        $hidden .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    return '<div class="week-nav">'
        . '<a class="btn btn-ghost btn-icon" href="' . $q(week_shift($ws, -1)) . '" title="Minggu sebelumnya">' . icon('chevron-left') . '</a>'
        . '<form method="get" action="' . h($page) . '" class="week-form">' . $hidden
        . '<input type="date" name="week" value="' . h($ws) . '" onchange="this.form.submit()" aria-label="Pilih minggu">'
        . '<span class="week-label">' . h(week_label($ws)) . '</span></form>'
        . '<a class="btn btn-ghost btn-icon" href="' . $q(week_shift($ws, 1)) . '" title="Minggu berikutnya">' . icon('chevron-right') . '</a>'
        . ($ws !== week_start() ? '<a class="btn btn-ghost btn-sm" href="' . $q(week_start()) . '">Minggu ini</a>' : '')
        . '</div>';
}
