<?php
// ---------------------------------------------------------------------
// Autentikasi & Role-Based Access Control 4 peran (FR-01)
// ---------------------------------------------------------------------
const ROLE_LABELS = [
    'pm'        => 'Project Manager',
    'admin'     => 'Admin / HR',
    'engineer'  => 'Engineer',
    'manajemen' => 'Manajemen',
];

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
            $st->execute([$_SESSION['uid']]);
            $u = $st->fetch() ?: null;
        }
    }
    return $u;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        $pageTitle = 'Akses Ditolak';
        $activeMenu = '';
        include __DIR__ . '/header.php';
        echo '<div class="card empty-state"><div class="empty-icon">' . icon('shield') . '</div>'
            . '<h2>Akses ditolak</h2><p>Halaman ini tidak tersedia untuk peran <b>' . h(ROLE_LABELS[$u['role']]) . '</b>.</p>'
            . '<a class="btn btn-primary" href="dashboard.php">Kembali ke Dashboard</a></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
    return $u;
}

function api_require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u || !in_array($u['role'], $roles, true)) {
        http_response_code($u ? 403 : 401);
        header('Content-Type: application/json');
        echo json_encode(['error' => $u ? 'Akses ditolak' : 'Silakan login']);
        exit;
    }
    return $u;
}

function menu_items(): array
{
    return [
        ['key' => 'dashboard',   'label' => 'Dashboard',           'href' => 'dashboard.php',   'icon' => 'grid',     'roles' => ['pm', 'admin', 'engineer', 'manajemen']],
        ['key' => 'engineers',   'label' => 'Data Engineer',       'href' => 'engineers.php',   'icon' => 'users',    'roles' => ['admin', 'pm']],
        ['key' => 'projects',    'label' => 'Proyek',              'href' => 'projects.php',    'icon' => 'folder',   'roles' => ['pm', 'admin']],
        ['key' => 'allocations', 'label' => 'Alokasi Proyek',      'href' => 'allocations.php', 'icon' => 'calendar', 'roles' => ['pm']],
        ['key' => 'alerts',      'label' => 'Peringatan',          'href' => 'alerts.php',      'icon' => 'bell',     'roles' => ['pm', 'admin', 'manajemen']],
        ['key' => 'reports',     'label' => 'Laporan & Rekap',     'href' => 'reports.php',     'icon' => 'file',     'roles' => ['pm', 'admin', 'manajemen']],
        ['key' => 'history',     'label' => 'Riwayat Rekomendasi', 'href' => 'history.php',     'icon' => 'clock',    'roles' => ['pm', 'admin']],
        ['key' => 'users',       'label' => 'Pengguna',            'href' => 'users.php',       'icon' => 'shield',   'roles' => ['admin']],
        ['key' => 'settings',    'label' => 'Pengaturan',          'href' => 'settings.php',    'icon' => 'settings', 'roles' => ['admin']],
    ];
}
