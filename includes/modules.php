<?php
/*
 * Modules: course structure, module assessments, step-by-step unlocking and learner progress.
 *
 * A course has modules. Each module has lessons, practical labs/tasks and one assessment (its quiz questions).
 * A learner finishes a module when they have: done every lesson, passed every REQUIRED lab/task, and passed the
 * module assessment (if it has questions). The next module stays locked until then. The course is finished
 * when every module is finished.
 */

function course_modules(int $cid, bool $includeHidden = false): array
{
    return rows('SELECT * FROM modules WHERE course_id = ?' . ($includeHidden ? '' : ' AND is_published = 1') . ' ORDER BY sort_order, id', [$cid]);
}

/** Relative path of the course page (for redirect()). */
function learn_path(int $cid, string $extra = ''): string
{
    return 'student/learn.php?course=' . $cid . ($extra !== '' ? '&' . $extra : '');
}

/** Full link of the course page (for href). */
function learn_url(int $cid, string $extra = ''): string
{
    return url(learn_path($cid, $extra));
}

/**
 * The whole course for one learner in one structure. Used by the lesson, lab, quiz and dashboard pages.
 *
 * Returns ['modules' => [...], 'totals' => [...], 'complete' => bool, 'next' => ['kind','label','url']|null].
 * $unlockAll opens every module (staff preview, and learners who already finished the course).
 */
function course_flow(int $uid, int $cid, bool $unlockAll = false): array
{
    $mods = course_modules($cid);
    $lessons = rows('SELECT id, module_id, title FROM lessons WHERE course_id = ? ORDER BY sort_order, id', [$cid]);
    $doneIds = array_flip(array_column(rows('SELECT lp.lesson_id FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id WHERE lp.user_id = ? AND l.course_id = ?', [$uid, $cid]), 'lesson_id'));
    $labs = rows('SELECT * FROM labs WHERE course_id = ? AND is_published = 1 ORDER BY sort_order, id', [$cid]);
    $qcount = array_column(rows('SELECT module_id, COUNT(*) AS n FROM questions WHERE course_id = ? GROUP BY module_id', [$cid]), 'n', 'module_id');
    $att = [];
    foreach (rows("SELECT module_id, MAX(passed) AS passed, MAX(score) AS best, COUNT(*) AS n, MAX(status = 'needs_review' AND score IS NULL) AS pend
                   FROM quiz_attempts WHERE user_id = ? AND course_id = ? GROUP BY module_id", [$uid, $cid]) as $a) {
        $att[(int)$a['module_id']] = $a;
    }

    $out = [];
    $prevComplete = true;
    $blockTitle = '';   // the first module that is not finished yet
    $T = ['lessons' => [0, 0], 'labs' => [0, 0], 'assess' => [0, 0]];
    foreach ($mods as $i => $m) {
        $mid = (int)$m['id'];
        $ml = array_values(array_filter($lessons, fn($l) => (int)$l['module_id'] === $mid));
        foreach ($ml as &$l) $l['done'] = isset($doneIds[$l['id']]);
        unset($l);
        $lDone = count(array_filter($ml, fn($l) => $l['done']));

        $mlabs = [];
        $reqTotal = 0;
        $reqDone = 0;
        foreach ($labs as $lab) {
            if ((int)$lab['module_id'] !== $mid) continue;
            $res = lab_result($lab, $uid);
            $req = (bool)$lab['is_required'];
            $mlabs[] = ['lab' => $lab, 'res' => $res, 'required' => $req];
            if ($req) { $reqTotal++; if ($res['passed']) $reqDone++; }
        }

        $qn = (int)($qcount[$mid] ?? 0);
        $a = $att[$mid] ?? null;
        $aPassed = $a && (int)$a['passed'] === 1;
        $assess = [
            'questions' => $qn,
            'passed' => $aPassed,
            'best' => $a && $a['best'] !== null ? (int)$a['best'] : null,
            'attempts' => $a ? (int)$a['n'] : 0,
            'pending' => $a && !$aPassed && (int)$a['pend'] === 1,
        ];

        $stepsTotal = count($ml) + $reqTotal + ($qn > 0 ? 1 : 0);
        $stepsDone = $lDone + $reqDone + ($qn > 0 && $aPassed ? 1 : 0);
        $complete = $stepsDone >= $stepsTotal;
        $unlocked = $unlockAll || $prevComplete;

        $out[] = $m + [
            'number' => $i + 1,
            'lessons' => $ml, 'lessons_total' => count($ml), 'lessons_done' => $lDone,
            'labs' => $mlabs, 'labs_total' => $reqTotal, 'labs_done' => $reqDone,
            'assess' => $assess,
            'assess_ready' => $lDone >= count($ml),     // the assessment opens once every lesson is done
            'steps_total' => $stepsTotal, 'steps_done' => $stepsDone,
            'percent' => $stepsTotal ? (int)round($stepsDone / $stepsTotal * 100) : 100,
            'complete' => $complete,
            'unlocked' => $unlocked,
            'state' => !$unlocked ? 'locked' : ($complete ? 'done' : 'open'),
            'lock_reason' => $unlocked ? '' : 'Finish "' . $blockTitle . '" first: complete its lessons, practical labs and assessment to unlock this module.',
        ];

        $T['lessons'][0] += $lDone;           $T['lessons'][1] += count($ml);
        $T['labs'][0] += $reqDone;            $T['labs'][1] += $reqTotal;
        $T['assess'][0] += ($qn > 0 && $aPassed) ? 1 : 0;  $T['assess'][1] += $qn > 0 ? 1 : 0;

        if ($prevComplete && !$complete) $blockTitle = $m['title'];
        $prevComplete = $prevComplete && $complete;
    }
    $steps = $T['lessons'][1] + $T['labs'][1] + $T['assess'][1];
    $done = $T['lessons'][0] + $T['labs'][0] + $T['assess'][0];
    $T['steps_total'] = $steps;
    $T['steps_done'] = $done;
    $T['percent'] = $steps ? (int)round($done / $steps * 100) : 0;
    $T['modules_total'] = count(array_filter($out, fn($m) => $m['steps_total'] > 0));
    $T['modules_done'] = count(array_filter($out, fn($m) => $m['steps_total'] > 0 && $m['complete']));

    $flow = ['modules' => $out, 'totals' => $T, 'complete' => $steps > 0 && $prevComplete, 'next' => null];
    $flow['next'] = flow_next($flow, $cid);
    return $flow;
}

/** The next thing for the learner to do: first unfinished lesson, then lab/task, then the assessment. */
function flow_next(array $flow, int $cid): ?array
{
    foreach ($flow['modules'] as $m) {
        if (!$m['unlocked'] || $m['complete']) continue;
        foreach ($m['lessons'] as $l) {
            if (!$l['done']) return ['kind' => 'lesson', 'label' => 'Lesson: ' . $l['title'], 'url' => learn_url($cid, 'lesson=' . (int)$l['id'])];
        }
        foreach ($m['labs'] as $x) {
            if ($x['required'] && !$x['res']['passed'] && !$x['res']['pending']) {
                return ['kind' => 'lab', 'label' => ($x['lab']['kind'] === 'lab' ? 'Practical lab: ' : 'Task: ') . $x['lab']['title'], 'url' => url('student/lab.php?id=' . (int)$x['lab']['id'])];
            }
        }
        if ($m['assess']['questions'] > 0 && !$m['assess']['passed'] && !$m['assess']['pending']) {
            return ['kind' => 'quiz', 'label' => 'Assessment: ' . $m['title'], 'url' => url('student/quiz.php?module=' . (int)$m['id'])];
        }
        return ['kind' => 'wait', 'label' => 'Waiting for your work to be marked', 'url' => learn_url($cid, 'module=' . (int)$m['id'])];
    }
    return null;
}

/** [allowed, message] for opening anything that sits inside a module. */
function module_gate(array $flow, int $moduleId): array
{
    foreach ($flow['modules'] as $m) {
        if ((int)$m['id'] !== $moduleId) continue;
        return $m['unlocked'] ? [true, ''] : [false, $m['lock_reason']];
    }
    return [false, 'That part of the course is not available.'];
}

/** What is still missing in a module, as short phrases. */
function module_remaining(array $m): array
{
    $todo = [];
    $left = $m['lessons_total'] - $m['lessons_done'];
    if ($left > 0) $todo[] = $left . ($left === 1 ? ' lesson' : ' lessons');
    foreach ($m['labs'] as $x) if ($x['required'] && !$x['res']['passed']) $todo[] = ($x['lab']['kind'] === 'lab' ? 'the practical lab "' : 'the task "') . $x['lab']['title'] . '"';
    if ($m['assess']['questions'] > 0 && !$m['assess']['passed']) $todo[] = 'the module assessment';
    return $todo;
}

/** Average of the learner's best assessment scores, or null if none. */
function assessment_average(int $uid, int $cid): ?int
{
    $v = val('SELECT AVG(b) FROM (SELECT MAX(score) AS b FROM quiz_attempts WHERE user_id = ? AND course_id = ? AND score IS NOT NULL AND module_id IS NOT NULL GROUP BY module_id) t', [$uid, $cid]);
    return $v === null || $v === false ? null : (int)round((float)$v);
}

/**
 * Marks the course finished when every module is done (and the learner is allowed a certificate).
 * Returns ['done' => bool, 'reason' => ?string]; reason explains why a finished course could not be completed.
 */
function course_try_finish(array $user, ?array $enr, int $cid): array
{
    if (!$enr) return ['done' => false, 'reason' => null];
    if ($enr['status'] === 'completed') return ['done' => true, 'reason' => null];
    if ($enr['status'] !== 'active') return ['done' => false, 'reason' => null];
    $flow = course_flow((int)$user['id'], $cid);
    if (!$flow['complete']) return ['done' => false, 'reason' => null];
    if ($why = certificate_block_reason($user, $cid)) return ['done' => false, 'reason' => $why];
    q("UPDATE enrollments SET status = 'completed', completed_at = COALESCE(completed_at, NOW()), quiz_score = ? WHERE id = ?",
        [assessment_average((int)$user['id'], $cid), $enr['id']]);
    return ['done' => true, 'reason' => null];
}

/* ---------- Small pieces of screen shared by several pages ---------- */

function progress_bar(int $pct, string $class = ''): string
{
    $pct = max(0, min(100, $pct));
    return '<div class="progress ' . e($class) . '" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><span style="width:' . $pct . '%"></span></div>';
}

/** "Lessons 3/8 · Practical labs 1/2 · Assessments 0/3" */
function flow_breakdown(array $t): string
{
    $parts = [];
    if ($t['lessons'][1]) $parts[] = 'Lessons ' . $t['lessons'][0] . '/' . $t['lessons'][1];
    if ($t['labs'][1]) $parts[] = 'Practical labs ' . $t['labs'][0] . '/' . $t['labs'][1];
    if ($t['assess'][1]) $parts[] = 'Assessments ' . $t['assess'][0] . '/' . $t['assess'][1];
    return implode(' · ', $parts);
}
