<?php
/**
 * AI-01 · Service Ranking Rekomendasi Top-3 Engineer (FR-07)
 * Algoritma Weighted Skill-Match & Capacity Scoring (backend internal).
 *
 * 1. Hard filter: engineer yang sudah / akan melewati threshold dikeluarkan.
 * 2. Skor = 70% kecocokan skill + 30% sisa kapasitas setelah alokasi.
 * 3. Diambil 3 teratas. Keputusan akhir tetap di tangan PM (human-in-the-loop).
 */
function recommend_engineers(array $skillIds, float $hours, string $ws, ?int $projectId = null, int $limit = 3): array
{
    $th = threshold();
    $skillIds = int_list($skillIds);
    $skillsMap = skills_by_engineer();
    $allSkills = all_skills();

    // Jam berjalan minggu ini (alokasi pada proyek yang sama tidak dihitung karena akan ditimpa)
    $sql = 'SELECT engineer_id, SUM(hours) FROM allocations WHERE week_start = ?' . ($projectId ? ' AND project_id <> ?' : '') . ' GROUP BY engineer_id';
    $st = db()->prepare($sql);
    $st->execute($projectId ? [$ws, $projectId] : [$ws]);
    $loads = array_map('floatval', $st->fetchAll(PDO::FETCH_KEY_PAIR));

    $engineers = db()->query('SELECT id, name, position FROM engineers WHERE is_active = 1 ORDER BY name')->fetchAll();

    // Engineer yang sudah bertugas di proyek ini pada minggu yang sama tidak direkomendasikan lagi
    $assigned = [];
    if ($projectId) {
        $st = db()->prepare('SELECT engineer_id FROM allocations WHERE project_id = ? AND week_start = ?');
        $st->execute([$projectId, $ws]);
        $assigned = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    $items = [];
    $excluded = 0;
    foreach ($engineers as $e) {
        $id = (int) $e['id'];
        if (in_array($id, $assigned, true)) {
            continue;
        }
        $current = $loads[$id] ?? 0.0;
        if ($current + $hours > $th) {      // hard filter overbooked
            $excluded++;
            continue;
        }
        $own = array_keys($skillsMap[$id] ?? []);
        $matched = array_values(array_intersect($skillIds, $own));
        if ($skillIds && !$matched) {
            continue;                        // tidak punya satu pun skill yang dibutuhkan
        }
        $skillScore = $skillIds ? count($matched) / count($skillIds) : 1.0;
        $remaining = $th - $current;
        $capScore = $th > 0 ? max(0, $remaining - $hours) / $th : 0;
        $score = round((0.7 * $skillScore + 0.3 * $capScore) * 100, 1);
        $after = $current + $hours;

        $items[] = [
            'id'             => $id,
            'name'           => $e['name'],
            'position'       => $e['position'],
            'current'        => $current,
            'remaining'      => $remaining,
            'after'          => $after,
            'skill_match'    => (int) round($skillScore * 100),
            'matched_skills' => array_map(fn($sid) => $allSkills[$sid] ?? '', $matched),
            'missing_skills' => array_values(array_map(fn($sid) => $allSkills[$sid] ?? '', array_diff($skillIds, $own))),
            'score'          => $score,
            'status_after'   => util_status($after, $th),
        ];
    }

    usort($items, fn($a, $b) => [$b['score'], $b['remaining']] <=> [$a['score'], $a['remaining']]);

    return [
        'items'               => array_slice($items, 0, $limit),
        'candidates'          => count($items),
        'excluded_overbooked' => $excluded,
        'already_assigned'    => count($assigned),
        'threshold'           => $th,
        'loads'               => $loads,
    ];
}
