<?php
// Endpoint JSON rekomendasi Top-3 engineer (AI-01) untuk form alokasi
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/recommend.php';

$u = api_require_role('pm');
header('Content-Type: application/json; charset=utf-8');

$ws = week_start($_GET['week'] ?? null);
$hours = max(0, (float) ($_GET['hours'] ?? 0));
$pid = (int) ($_GET['project_id'] ?? 0) ?: null;
$skills = int_list($_GET['skills'] ?? []);

$result = recommend_engineers($skills, $hours, $ws, $pid);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
