<?php
/* Tasks, practical labs (VS Code for the Web), submissions and AI marking */

const LAB_MAX_CHARS = 14000;      // text sent to the AI per submission (keeps within free-tier limits)
const LAB_MAX_UPLOAD = 5242880;   // 5 MB per file
const LAB_MAX_FILES = 5;
const LAB_TEXT_EXT = ['txt', 'md', 'py', 'js', 'mjs', 'jsx', 'ts', 'tsx', 'php', 'html', 'htm', 'css', 'scss', 'json', 'xml', 'yml', 'yaml', 'sql', 'java', 'c', 'h', 'cpp', 'cs', 'go', 'rs', 'rb', 'kt', 'swift', 'dart', 'sh', 'bat', 'ps1', 'csv', 'vue', 'ini', 'ipynb', 'gradle', 'cfg', 'toml'];

/* ---------- Links ---------- */

/** Parses a GitHub repository link: ['owner'=>, 'repo'=>, 'branch'=>?]. */
function github_parse(string $url): ?array
{
    if (!preg_match('#^https://(?:www\.)?github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?(?:/tree/([^/?\#]+))?(?:[/?\#].*)?$#', trim($url), $m)) return null;
    return ['owner' => $m[1], 'repo' => $m[2], 'branch' => $m[3] ?? null];
}

/** Where the "Open online lab" button goes: the starter repo in vscode.dev if there is one, else an empty vscode.dev. */
function vscode_url(?string $starterRepo): string
{
    $g = $starterRepo ? github_parse($starterRepo) : null;
    if (!$g) return 'https://vscode.dev';
    return 'https://vscode.dev/github/' . $g['owner'] . '/' . $g['repo'] . ($g['branch'] ? '/tree/' . $g['branch'] : '');
}

/**
 * Address of the editor that is shown INSIDE the lab page. vscode.dev refuses to be shown in a frame
 * (it sends "frame-ancestors 'none'"), so the in-page lab uses StackBlitz, a VS Code-style browser editor
 * that allows it. With a starter GitHub repo the learner gets that project; otherwise a blank web project.
 */
function lab_embed_url(?string $starterRepo): string
{
    $opts = 'embed=1&view=editor&hideNavigation=1&ctl=1';
    $g = $starterRepo ? github_parse($starterRepo) : null;
    if ($g) return 'https://stackblitz.com/github/' . $g['owner'] . '/' . $g['repo'] . ($g['branch'] ? '/tree/' . rawurlencode($g['branch']) : '') . '?' . $opts;
    return 'https://stackblitz.com/edit/web-platform?' . $opts;
}

/* ---------- Scores ---------- */

function sub_score(array $s): ?int
{
    return $s['final_score'] !== null ? (int)$s['final_score'] : ($s['ai_score'] !== null ? (int)$s['ai_score'] : null);
}

/** Best result so far for a learner on a lab: ['best'=>?int, 'passed'=>bool, 'attempts'=>int, 'pending'=>bool]. */
function lab_result(array $lab, int $uid): array
{
    $best = null;
    $pending = false;
    $subs = rows('SELECT * FROM lab_submissions WHERE lab_id = ? AND user_id = ?', [$lab['id'], $uid]);
    foreach ($subs as $s) {
        $sc = sub_score($s);
        if ($sc === null) $pending = true;
        elseif ($best === null || $sc > $best) $best = $sc;
    }
    $need = (int)$lab['pass_score'];
    return ['best' => $best, 'passed' => $best !== null && $best >= $need, 'attempts' => count($subs), 'pending' => $pending && $best === null];
}

/** Required tasks/labs of a course that the learner has not passed yet. */
function labs_outstanding(int $uid, int $cid): array
{
    $out = [];
    foreach (rows('SELECT * FROM labs WHERE course_id = ? AND is_required = 1 AND is_published = 1 ORDER BY sort_order, id', [$cid]) as $lab) {
        if (!lab_result($lab, $uid)['passed']) $out[] = $lab;
    }
    return $out;
}

/* ---------- Files and repositories → text for the marker ---------- */

function lab_ext(string $name): string
{
    return strtolower(pathinfo($name, PATHINFO_EXTENSION));
}

/** Saves uploaded files from <input name="files[]">. Returns [list, errors]. */
function lab_store_uploads(int $uid, string $field = 'files'): array
{
    $saved = [];
    $errors = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) return [$saved, $errors];
    $dir = 'uploads/submissions/' . $uid . '/' . date('Y/m');
    $n = 0;
    foreach ($_FILES[$field]['name'] as $i => $orig) {
        $err = $_FILES[$field]['error'][$i];
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if (++$n > LAB_MAX_FILES) { $errors[] = 'You can upload at most ' . LAB_MAX_FILES . ' files.'; break; }
        $orig = basename((string)$orig);
        if ($err !== UPLOAD_ERR_OK) { $errors[] = "$orig: the upload failed."; continue; }
        if ($_FILES[$field]['size'][$i] > LAB_MAX_UPLOAD) { $errors[] = "$orig is larger than 5 MB."; continue; }
        $ext = lab_ext($orig);
        if ($ext !== 'zip' && !in_array($ext, LAB_TEXT_EXT, true)) { $errors[] = "$orig: only code, text and .zip files can be marked."; continue; }
        if (!is_dir(ROOT . '/' . $dir)) mkdir(ROOT . '/' . $dir, 0755, true);
        $path = $dir . '/' . bin2hex(random_bytes(10)) . '.' . $ext . '.dat';
        if (!move_uploaded_file($_FILES[$field]['tmp_name'][$i], ROOT . '/' . $path)) { $errors[] = "$orig could not be saved."; continue; }
        $saved[] = ['name' => mb_substr($orig, 0, 120), 'path' => $path, 'size' => (int)$_FILES[$field]['size'][$i]];
    }
    $guard = ROOT . '/uploads/submissions/.htaccess';
    if (!is_file($guard) && is_dir(ROOT . '/uploads/submissions')) @file_put_contents($guard, "Require all denied\nDeny from all\n");
    return [$saved, $errors];
}

function lab_skip_path(string $p): bool
{
    return (bool)preg_match('~(^|/)(node_modules|vendor|\.git|dist|build|__pycache__|\.idea|\.vscode|\.next|bin|obj|Pods)/|(^|/)(package-lock\.json|yarn\.lock|composer\.lock|pnpm-lock\.yaml)$|\.min\.(js|css)$~i', $p);
}

/** Reads source files out of a zip (an upload or a downloaded repository) into one text block. */
function zip_material(string $zipPath, string $label, int $budget): string
{
    if (!class_exists('ZipArchive')) return "[$label: the server cannot open .zip files]\n";
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) return "[$label: this zip file could not be opened]\n";
    $cands = [];
    $limit = min($z->numFiles, 3000);
    for ($i = 0; $i < $limit; $i++) {
        $st = $z->statIndex($i);
        $name = (string)$st['name'];
        if (str_ends_with($name, '/') || lab_skip_path($name) || $st['size'] > 200000) continue;
        $short = preg_replace('~^[^/]+/~', '', $name); // drop the "repo-main/" prefix
        if (!in_array(lab_ext($name), LAB_TEXT_EXT, true)) continue;
        $cands[] = ['i' => $i, 'name' => $short !== '' ? $short : $name, 'depth' => substr_count($short, '/'), 'readme' => stripos(basename($name), 'readme') === 0 ? 0 : 1];
    }
    usort($cands, fn($a, $b) => [$a['readme'], $a['depth'], $a['name']] <=> [$b['readme'], $b['depth'], $b['name']]);
    $tree = implode("\n", array_map(fn($c) => $c['name'], array_slice($cands, 0, 60)));
    $out = "[$label] files:\n$tree\n\n";
    foreach ($cands as $c) {
        if (mb_strlen($out) >= $budget) { $out .= "\n[more files were not sent: size limit reached]\n"; break; }
        $txt = (string)$z->getFromIndex($c['i']);
        if (strpos($txt, "\0") !== false) continue;
        $out .= "--- FILE: {$c['name']} ---\n" . mb_substr($txt, 0, 3500) . "\n\n";
    }
    $z->close();
    return $out;
}

/** Downloads a public GitHub repository and returns its text for marking: [text, error]. */
function github_material(string $url, int $budget): array
{
    $g = github_parse($url);
    if (!$g) return ['', 'That is not a GitHub repository link.'];
    $branches = $g['branch'] ? [$g['branch']] : ['main', 'master'];
    foreach ($branches as $b) {
        $res = http_call('GET', "https://codeload.github.com/{$g['owner']}/{$g['repo']}/zip/refs/heads/" . rawurlencode($b), [], null, 40, 8 * 1024 * 1024);
        if ($res['status'] === 200 && $res['body'] !== '') {
            $tmp = tempnam(sys_get_temp_dir(), 'th');
            file_put_contents($tmp, $res['body']);
            $txt = zip_material($tmp, 'GitHub: ' . $g['owner'] . '/' . $g['repo'], $budget);
            @unlink($tmp);
            return [$txt, ''];
        }
        if ($res['error'] !== '' && $res['status'] === 0) return ['', 'GitHub could not be reached: ' . $res['error']];
    }
    return ['', 'The repository was not found. Make sure it is public and the link is correct.'];
}

/** Builds the text the AI will read. Returns [text, notes[]]. */
function lab_material(array $sub): array
{
    $parts = [];
    $notes = [];
    $budget = LAB_MAX_CHARS;
    if (trim((string)$sub['answer_text']) !== '') {
        $t = mb_substr(trim($sub['answer_text']), 0, 6000);
        $parts[] = "[Learner's written answer / pasted code]\n" . $t;
        $budget -= mb_strlen($t);
    }
    foreach (json_decode((string)$sub['files'], true) ?: [] as $f) {
        $abs = ROOT . '/' . $f['path'];
        if (!is_file($abs) || $budget < 500) continue;
        if (lab_ext($f['name']) === 'zip') {
            $t = zip_material($abs, 'Upload: ' . $f['name'], $budget);
        } else {
            $raw = (string)file_get_contents($abs, false, null, 0, 40000);
            if (strpos($raw, "\0") !== false) { $notes[] = $f['name'] . ' looks like a binary file and was skipped.'; continue; }
            if (lab_ext($f['name']) === 'ipynb' && ($nb = json_decode($raw, true)) && isset($nb['cells'])) {
                $raw = implode("\n\n", array_map(fn($c) => (is_array($c['source'] ?? null) ? implode('', $c['source']) : (string)($c['source'] ?? '')), $nb['cells']));
            }
            $t = "--- FILE: {$f['name']} ---\n" . mb_substr($raw, 0, min(6000, $budget)) . "\n";
        }
        $parts[] = $t;
        $budget -= mb_strlen($t);
    }
    if (trim((string)$sub['github_url']) !== '' && $budget > 500) {
        [$t, $err] = github_material($sub['github_url'], $budget);
        if ($err !== '') $notes[] = $err; else $parts[] = $t;
    }
    return [mb_substr(implode("\n\n", $parts), 0, LAB_MAX_CHARS + 2000), $notes];
}

/** Runs the AI on a stored submission and saves the outcome. Safe to call again to retry. */
function lab_grade_submission(int $subId): array
{
    $sub = row('SELECT * FROM lab_submissions WHERE id = ?', [$subId]);
    if (!$sub) return ['ok' => false, 'error' => 'Submission not found.'];
    $lab = row('SELECT * FROM labs WHERE id = ?', [$sub['lab_id']]);
    if (!ai_ready()) {
        q("UPDATE lab_submissions SET status = 'needs_review', ai_note = ? WHERE id = ?", ['Waiting for your instructor to mark it.', $subId]);
        return ['ok' => false, 'error' => 'AI marking is switched off.'];
    }
    [$material, $notes] = lab_material($sub);
    if (trim($material) === '') {
        q("UPDATE lab_submissions SET status = 'needs_review', ai_note = ? WHERE id = ?", [mb_substr(implode(' ', $notes) ?: 'There was nothing readable to mark.', 0, 250), $subId]);
        return ['ok' => false, 'error' => implode(' ', $notes) ?: 'There was nothing readable to mark.'];
    }
    $r = ai_grade_work($lab, $material);
    if (!$r['ok']) {
        q("UPDATE lab_submissions SET status = 'needs_review', ai_note = ?, ai_model = ? WHERE id = ?", [mb_substr($r['error'], 0, 250), $r['model'], $subId]);
        return ['ok' => false, 'error' => $r['error']];
    }
    $score = (int)round($r['score']);
    q("UPDATE lab_submissions SET status = 'graded', ai_score = ?, ai_feedback = ?, ai_model = ?, ai_note = ? WHERE id = ?",
        [$score, $r['feedback'], $r['model'], $notes ? mb_substr(implode(' ', $notes), 0, 250) : null, $subId]);
    return ['ok' => true, 'score' => $score];
}
