<?php
/* Streams an uploaded learner file to staff. Files are stored outside direct web access. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();
$s = row('SELECT files FROM lab_submissions WHERE id = ?', [(int)($_GET['s'] ?? 0)]);
$files = $s ? (json_decode((string)$s['files'], true) ?: []) : [];
$f = $files[(int)($_GET['i'] ?? -1)] ?? null;
if (!$f || !is_file(ROOT . '/' . $f['path']) || strpos($f['path'], '..') !== false) { http_response_code(404); exit('File not found.'); }
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['name']) . '"');
header('Content-Length: ' . filesize(ROOT . '/' . $f['path']));
readfile(ROOT . '/' . $f['path']);
