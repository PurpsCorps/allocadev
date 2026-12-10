<?php
/**
 * AI-02 · Generator Ringkasan Naratif Beban Kerja (FR-08, FR-09)
 * Structured prompting ke LLM API (Anthropic Claude) via HTTPS REST/JSON + caching layer.
 * Jika API key kosong / layanan gagal, otomatis memakai ringkasan berbasis template (NFR-03).
 */

/** Data agregasi beban kerja tim (tanpa data pribadi sensitif seperti email). */
function workload_aggregate(string $ws): array
{
    $rows = workload_rows($ws);
    $th = threshold();
    $agg = [
        'minggu'                     => week_label($ws),
        'ambang_batas_jam_per_minggu' => $th,
        'jumlah_engineer_aktif'      => count($rows),
        'rata_rata_utilisasi_persen' => 0,
        'overbooked'                 => [],
        'mendekati_batas'            => [],
        'jumlah_optimal'             => 0,
        'idle'                       => [],
        'proyek_terpadat'            => null,
    ];
    $sumPct = 0;
    foreach ($rows as $r) {
        $sumPct += $r['status']['pct'];
        $item = ['nama' => $r['name'], 'jam' => $r['total']];
        switch ($r['status']['key']) {
            case 'over':    $agg['overbooked'][] = $item; break;
            case 'near':    $agg['mendekati_batas'][] = $item; break;
            case 'optimal': $agg['jumlah_optimal']++; break;
            default:        $agg['idle'][] = $item;
        }
    }
    $agg['rata_rata_utilisasi_persen'] = $rows ? (int) round($sumPct / count($rows)) : 0;
    usort($agg['idle'], fn($a, $b) => $a['jam'] <=> $b['jam']);

    $st = db()->prepare('SELECT p.name, SUM(a.hours) AS total, COUNT(*) AS n FROM allocations a JOIN projects p ON p.id = a.project_id WHERE a.week_start = ? GROUP BY p.id, p.name ORDER BY total DESC LIMIT 1');
    $st->execute([$ws]);
    if ($p = $st->fetch()) {
        $agg['proyek_terpadat'] = ['nama' => $p['name'], 'total_jam' => (float) $p['total'], 'jumlah_engineer' => (int) $p['n']];
    }
    return $agg;
}

function name_list(array $items, int $max = 3): string
{
    $parts = array_map(fn($i) => $i['nama'] . ' (' . jam($i['jam']) . ' jam)', array_slice($items, 0, $max));
    if (count($items) > $max) {
        $parts[] = (count($items) - $max) . ' lainnya';
    }
    if (count($parts) <= 1) return $parts[0] ?? '';
    $last = array_pop($parts);
    return implode(', ', $parts) . ' dan ' . $last;
}

/** Fallback ringkasan berbasis template. */
function template_summary(array $a): string
{
    $s = [];
    $s[] = sprintf(
        'Pada minggu %s, rata-rata utilisasi %d engineer aktif berada di %d%% dari ambang batas %s jam per minggu.',
        $a['minggu'], $a['jumlah_engineer_aktif'], $a['rata_rata_utilisasi_persen'], jam($a['ambang_batas_jam_per_minggu'])
    );
    if ($a['overbooked']) {
        $s[] = sprintf('%d engineer berstatus overbooked, yaitu %s, sehingga sebagian alokasinya perlu dikurangi atau dialihkan.', count($a['overbooked']), name_list($a['overbooked']));
    } else {
        $s[] = 'Tidak ada engineer yang berstatus overbooked minggu ini.';
    }
    if ($a['idle']) {
        $s[] = sprintf('Sebanyak %d engineer masih memiliki banyak kapasitas kosong (idle), di antaranya %s, dan dapat menjadi kandidat utama untuk menyeimbangkan beban.', count($a['idle']), name_list($a['idle']));
    }
    $tail = [];
    if ($a['mendekati_batas']) {
        $tail[] = sprintf('%s sudah mendekati batas sehingga sebaiknya tidak ditambah alokasinya', name_list($a['mendekati_batas'], 2));
    }
    if ($a['proyek_terpadat']) {
        $tail[] = sprintf('proyek dengan beban tertinggi adalah %s (%s jam)', $a['proyek_terpadat']['nama'], jam($a['proyek_terpadat']['total_jam']));
    }
    if ($tail) {
        $s[] = ucfirst(implode('; ', $tail)) . '.';
    }
    return implode(' ', array_slice($s, 0, 4));
}

/** Panggil Claude API untuk menyusun ringkasan naratif. Mengembalikan null bila tidak tersedia. */
function llm_summary(array $a): ?string
{
    if (AI_API_KEY === '' || !function_exists('curl_init')) {
        return null;
    }
    $prompt = "Berikut data agregasi beban kerja tim developer dalam format JSON:\n"
        . json_encode($a, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        . "\n\nTulis ringkasan naratif 2–4 kalimat dalam Bahasa Indonesia baku untuk dashboard Project Manager dan Manajemen. "
        . 'Sorot engineer yang overbooked dan engineer yang idle, lalu berikan saran penyeimbangan beban yang konkret. '
        . 'Gunakan hanya angka yang ada di data. Jawab berupa satu paragraf tanpa judul, daftar, atau format markdown.';

    $body = [
        'model'         => AI_MODEL,
        'max_tokens'    => 4000,
        'output_config' => ['effort' => 'low'],
        'fallbacks'     => 'default',
        'system'        => 'Kamu adalah asisten analis kapasitas tim pada sistem alokasi sumber daya multi-proyek. Ringkasanmu hanya bersifat saran; keputusan penugasan tetap di tangan Project Manager.',
        'messages'      => [['role' => 'user', 'content' => $prompt]],
    ];

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => AI_TIMEOUT,
        CURLOPT_HTTPHEADER     => [
            'content-type: application/json',
            'x-api-key: ' . AI_API_KEY,
            'anthropic-version: 2026-10-21',
            'anthropic-beta: server-side-fallback-2026-07-01',
        ],
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($res === false || $code !== 200) {
        error_log('[AlloCaDev] AI summary gagal (HTTP ' . $code . '): ' . ($err ?: substr((string) $res, 0, 300)));
        return null;
    }
    $data = json_decode($res, true);
    if (!is_array($data) || ($data['stop_reason'] ?? '') === 'refusal') {
        return null;
    }
    $text = '';
    foreach ($data['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text') {
            $text .= $block['text'];
        }
    }
    $text = trim($text);
    return $text !== '' ? $text : null;
}

/** Ringkasan dengan cache per minggu + hash data agregasi. */
function ai_summary(string $ws, bool $force = false): array
{
    $agg = workload_aggregate($ws);
    $hash = hash('sha256', json_encode($agg));
    $pdo = db();

    if (!$force) {
        $st = $pdo->prepare('SELECT summary, source, created_at FROM ai_summary_cache WHERE week_start = ? AND data_hash = ?');
        $st->execute([$ws, $hash]);
        if ($row = $st->fetch()) {
            return $row + ['cached' => true];
        }
    }

    $text = llm_summary($agg);
    $source = 'llm';
    if ($text === null) {
        $text = template_summary($agg);
        $source = 'template';
    }
    $pdo->prepare(
        'INSERT INTO ai_summary_cache (week_start, data_hash, summary, source) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE summary = VALUES(summary), source = VALUES(source), created_at = CURRENT_TIMESTAMP'
    )->execute([$ws, $hash, $text, $source]);

    return ['summary' => $text, 'source' => $source, 'created_at' => date('Y-m-d H:i:s'), 'cached' => false];
}
