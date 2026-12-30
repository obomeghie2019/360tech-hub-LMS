<?php
/* Starter course content: modules, lessons, practical labs and module assessments for the tech skills.
   The text lives in includes/starter_content.txt. It is copied into the database once for a course that has no content yet,
   and from then on it is ordinary, editable course content (Admin → Courses → Modules). */

/** Reads starter_content.txt into [key => [ module => [title, summary, lessons[], labs[], questions[]] ]]. */
function starter_parse(): array
{
    $file = __DIR__ . '/starter_content.txt';
    if (!is_file($file)) return [];
    $data = []; $course = null; $mod = null; $cur = null; $fence = false;
    $flush = function () use (&$cur, &$mod) {
        if ($cur === null || $mod === null) { $cur = null; return; }
        if ($cur['type'] === 'lesson') $mod['lessons'][] = ['title' => $cur['title'], 'content' => starter_html($cur['body'])];
        elseif ($cur['type'] === 'lab') $mod['labs'][] = ['kind' => $cur['kind'], 'title' => $cur['title'], 'instructions' => starter_html($cur['body']), 'rubric' => $cur['rubric'] ?? '', 'submit' => $cur['submit'] ?? 'any'];
        elseif ($cur['type'] === 'q' && isset($cur['opts']['a'], $cur['opts']['b'], $cur['answer'])) $mod['questions'][] = ['q' => $cur['title'], 'opts' => $cur['opts'], 'answer' => $cur['answer']];
        $cur = null;
    };
    $closeMod = function () use (&$mod, &$course, &$data, &$flush) {
        $flush();
        if ($mod !== null && $course !== null) $data[$course][] = $mod;
        $mod = null;
    };
    foreach (preg_split('/\R/', (string)file_get_contents($file)) as $line) {
        if ($cur !== null && $cur['type'] !== 'q' && strncmp($line, '```', 3) === 0) $fence = !$fence;
        if (!$fence || strncmp($line, '```', 3) === 0) {
            if (strncmp($line, '#COURSE ', 8) === 0) { $closeMod(); $course = trim(substr($line, 8)); continue; }
            if (strncmp($line, '##MODULE ', 9) === 0) {
                $closeMod();
                [$t, $s] = array_pad(explode('::', substr($line, 9), 2), 2, '');
                $mod = ['title' => trim($t), 'summary' => trim($s), 'lessons' => [], 'labs' => [], 'questions' => []];
                continue;
            }
            if (strncmp($line, '###LESSON ', 10) === 0) { $flush(); $cur = ['type' => 'lesson', 'title' => trim(substr($line, 10)), 'body' => []]; continue; }
            if (strncmp($line, '###LAB ', 7) === 0) {
                $flush();
                [$k, $t] = array_pad(explode('::', substr($line, 7), 2), 2, '');
                $cur = ['type' => 'lab', 'kind' => trim($k) === 'task' ? 'task' : 'lab', 'title' => trim($t), 'body' => []];
                continue;
            }
            if (strncmp($line, '###Q ', 5) === 0) { $flush(); $cur = ['type' => 'q', 'title' => trim(substr($line, 5)), 'opts' => []]; continue; }
            if ($cur !== null && strncmp($line, '@RUBRIC ', 8) === 0) { $cur['rubric'] = trim(substr($line, 8)); continue; }
            if ($cur !== null && strncmp($line, '@SUBMIT ', 8) === 0) { $cur['submit'] = trim(substr($line, 8)); continue; }
            if ($cur !== null && strncmp($line, '@ANS ', 5) === 0) { $cur['answer'] = strtolower(trim(substr($line, 5))); continue; }
        }
        if ($cur === null) continue;
        if ($cur['type'] === 'q') {
            if (preg_match('/^([a-d])\)\s*(.*)$/', $line, $m)) $cur['opts'][$m[1]] = trim($m[2]);
        } else {
            $cur['body'][] = $line;
        }
    }
    $closeMod();
    return $data;
}

/** Plain starter text → HTML: paragraphs, "- " bullets, ``` code blocks, `inline code`. */
function starter_html(array $lines): string
{
    $out = ''; $list = false; $code = null;
    foreach ($lines as $l) {
        if (strncmp($l, '```', 3) === 0) {
            if ($code === null) { if ($list) { $out .= '</ul>'; $list = false; } $code = []; }
            else { $out .= '<pre><code>' . htmlspecialchars(implode("\n", $code), ENT_QUOTES) . '</code></pre>'; $code = null; }
            continue;
        }
        if ($code !== null) { $code[] = $l; continue; }
        $t = trim($l);
        if ($t === '') continue;
        $inline = fn(string $x) => preg_replace('/`([^`]+)`/', '<code>$1</code>', htmlspecialchars($x, ENT_QUOTES));
        if (strncmp($t, '- ', 2) === 0) { if (!$list) { $out .= '<ul>'; $list = true; } $out .= '<li>' . $inline(substr($t, 2)) . '</li>'; continue; }
        if ($list) { $out .= '</ul>'; $list = false; }
        $out .= '<p>' . $inline($t) . '</p>';
    }
    return $out . ($list ? '</ul>' : '');
}

/** Which starter content sets belong to a course title. */
function starter_keys_for_title(string $title): array
{
    $t = strtolower($title);
    if (str_contains($t, 'mobile app')) return (str_contains($t, 'playstore') || str_contains($t, 'play store')) ? ['mobile', 'mobileplay_extra'] : ['mobile'];
    if (str_contains($t, 'computer appreciation')) return ['computer'];
    if (str_contains($t, 'frontend')) return ['frontend'];
    if (str_contains($t, 'backend')) return ['backend'];
    if (str_contains($t, 'python')) return ['python'];
    if (str_contains($t, 'cybersecurity essential')) return ['cyberess'];
    if (str_contains($t, 'cybersecurity fundamentals')) return ['cyberfun'];
    return [];
}

/**
 * Copies the starter modules into a course that has no modules, lessons, labs or questions yet.
 * Returns the number of modules created (0 if the course already has content or no set matches).
 */
function seed_starter_content(int $courseId): int
{
    $c = row('SELECT id, title FROM courses WHERE id = ?', [$courseId]);
    if (!$c) return 0;
    $keys = starter_keys_for_title($c['title']);
    if (!$keys) return 0;
    $has = (int)val('SELECT (SELECT COUNT(*) FROM modules WHERE course_id = ?) + (SELECT COUNT(*) FROM lessons WHERE course_id = ?) + (SELECT COUNT(*) FROM labs WHERE course_id = ?) + (SELECT COUNT(*) FROM questions WHERE course_id = ?)', [$courseId, $courseId, $courseId, $courseId]);
    if ($has > 0) return 0;
    $all = starter_parse();
    $made = 0; $order = 0;
    foreach ($keys as $k) {
        foreach ($all[$k] ?? [] as $m) {
            $order++;
            q('INSERT INTO modules (course_id, title, summary, sort_order, is_published) VALUES (?,?,?,?,1)', [$courseId, $m['title'], mb_substr($m['summary'], 0, 400), $order]);
            $mid = (int)db()->lastInsertId();
            foreach ($m['lessons'] as $i => $l) {
                q('INSERT INTO lessons (course_id, module_id, title, content, sort_order) VALUES (?,?,?,?,?)', [$courseId, $mid, $l['title'], $l['content'], $i + 1]);
            }
            foreach ($m['labs'] as $i => $l) {
                q("INSERT INTO labs (course_id, module_id, kind, title, instructions, submit_mode, rubric, pass_score, is_required, is_published, sort_order) VALUES (?,?,?,?,?,?,?,50,1,1,?)",
                    [$courseId, $mid, $l['kind'], $l['title'], $l['instructions'], in_array($l['submit'], ['any', 'text', 'upload', 'github'], true) ? $l['submit'] : 'any', $l['rubric'], $i + 1]);
            }
            foreach ($m['questions'] as $i => $qn) {
                // Mix up the answer positions so that the right answer is not always the same letter (the same mix every time).
                $letters = ['a', 'b', 'c', 'd'];
                $opts = [];
                foreach ($letters as $L) if (isset($qn['opts'][$L])) $opts[] = [$L, $qn['opts'][$L]];
                mt_srand(crc32($qn['q']));
                for ($j = count($opts) - 1; $j > 0; $j--) { $r = mt_rand(0, $j); [$opts[$j], $opts[$r]] = [$opts[$r], $opts[$j]]; }
                $ans = 'a';
                foreach ($opts as $pos => $o) if ($o[0] === $qn['answer']) $ans = $letters[$pos];
                $col = fn($n) => $opts[$n][1] ?? null;
                q("INSERT INTO questions (course_id, module_id, qtype, question, option_a, option_b, option_c, option_d, answer, points, sort_order) VALUES (?,?,'mcq',?,?,?,?,?,?,1,?)",
                    [$courseId, $mid, $qn['q'], $col(0), $col(1), $col(2), $col(3), $ans, $i + 1]);
            }
            $made++;
        }
    }
    return $made;
}

/** Runs seed_starter_content for every course that came from a tech skill. Returns [courses filled, modules created]. */
function seed_all_starter_content(): array
{
    $courses = 0; $mods = 0;
    foreach (rows('SELECT id FROM courses WHERE skill_id IS NOT NULL ORDER BY id') as $r) {
        $n = seed_starter_content((int)$r['id']);
        if ($n) { $courses++; $mods += $n; }
    }
    return [$courses, $mods];
}
