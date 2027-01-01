<?php
/**
 * 360 GLOBAL NETWORK LIMITED — database migrations.
 *
 * Runs automatically (once) when the site is opened after new files are uploaded, and can also be run by hand
 * from /upgrade.php. Every step is safe to repeat: it checks before it changes anything, and it never deletes data.
 */
const SCHEMA_VERSION = 9;

function mg_col_exists(string $table, string $col): bool
{
    return (bool)val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $col]);
}

function mg_table_exists(string $table): bool
{
    return (bool)val('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
}

function mg_add_col(string $table, string $col, string $definition, array &$log): void
{
    if (!mg_table_exists($table) || mg_col_exists($table, $col)) return;
    db()->exec("ALTER TABLE `$table` ADD COLUMN `$col` $definition");
    $log[] = "Added $table.$col";
}

function mg_seed(string $key, string $value, array &$log): void
{
    if (val('SELECT COUNT(*) FROM settings WHERE k = ?', [$key]) == 0) {
        q('INSERT INTO settings (k, v) VALUES (?, ?)', [$key, $value]);
        $log[] = "Added setting $key";
    }
}

/** Reads the old free-text bank details and turns them into the first payment account. */
function mg_accounts_from_legacy(string $text): array
{
    $text = trim(str_replace("\r", '', $text));
    if ($text === '') return [];
    $acc = ['bank' => '', 'name' => '', 'number' => '', 'note' => ''];
    foreach (explode("\n", $text) as $line) {
        if (preg_match('/^\s*bank(?:\s*name)?\s*[:\-]\s*(.+)$/i', $line, $m)) $acc['bank'] = trim($m[1]);
        elseif (preg_match('/^\s*account\s*(?:number|no\.?)\s*[:\-]\s*(.+)$/i', $line, $m)) $acc['number'] = trim($m[1]);
        elseif (preg_match('/^\s*account\s*name\s*[:\-]\s*(.+)$/i', $line, $m)) $acc['name'] = trim($m[1]);
        else $acc['note'] .= ($acc['note'] !== '' ? "\n" : '') . trim($line);
    }
    if ($acc['number'] === '' && $acc['bank'] === '') return [['bank' => '', 'name' => '', 'number' => '', 'note' => $text]];
    return [$acc];
}

function run_migrations(): array
{
    $log = [];
    $locked = (int)val("SELECT GET_LOCK('techhub_migrate', 15)");
    try {
        /* ---------- Learner registrations: payment plan + link to LMS account ---------- */
        mg_add_col('learner_registrations', 'payment_plan', "ENUM('full','installment') NOT NULL DEFAULT 'full' AFTER `amount`", $log);
        mg_add_col('learner_registrations', 'user_id', 'INT UNSIGNED NULL DEFAULT NULL', $log);

        if (!mg_table_exists('learner_payments')) {
            db()->exec("CREATE TABLE `learner_payments` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `registration_id` INT UNSIGNED NOT NULL,
                `installment` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                `paid_on` DATE NOT NULL,
                `account` VARCHAR(160) DEFAULT NULL,
                `reference` VARCHAR(120) DEFAULT NULL,
                `receipt_no` VARCHAR(60) DEFAULT NULL,
                `note` VARCHAR(255) DEFAULT NULL,
                `recorded_by` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_reg` (`registration_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table learner_payments';
        }
        // Carry over money that was recorded before instalments existed (the old single "amount paid" box).
        if (val("SELECT COUNT(*) FROM settings WHERE k = 'mig_legacy_payments'") == 0) {
            foreach (rows('SELECT id, amount_paid, created_at FROM learner_registrations WHERE amount_paid > 0') as $r) {
                if (!val('SELECT COUNT(*) FROM learner_payments WHERE registration_id = ?', [$r['id']])) {
                    q('INSERT INTO learner_payments (registration_id, installment, amount, paid_on, note) VALUES (?,?,?,?,?)',
                        [$r['id'], 1, $r['amount_paid'], substr($r['created_at'], 0, 10), 'Brought forward from the earlier record']);
                }
            }
            q("INSERT INTO settings (k, v) VALUES ('mig_legacy_payments', '1')");
            $log[] = 'Carried over earlier payments';
        }

        /* ---------- Users: instructor profile ---------- */
        mg_add_col('users', 'headline', 'VARCHAR(120) NULL DEFAULT NULL', $log);
        mg_add_col('users', 'bio', 'TEXT NULL', $log);
        mg_add_col('users', 'photo', 'VARCHAR(255) NULL DEFAULT NULL', $log);

        /* ---------- Quiz: short-answer questions marked by AI ---------- */
        mg_add_col('questions', 'qtype', "ENUM('mcq','short') NOT NULL DEFAULT 'mcq'", $log);
        mg_add_col('questions', 'model_answer', 'TEXT NULL', $log);
        mg_add_col('questions', 'points', 'INT UNSIGNED NOT NULL DEFAULT 1', $log);
        // short-answer questions have no A/B options and no answer letter
        if (mg_col_exists('questions', 'answer')) {
            db()->exec("ALTER TABLE `questions` MODIFY `option_a` VARCHAR(255) NULL DEFAULT NULL, MODIFY `option_b` VARCHAR(255) NULL DEFAULT NULL, MODIFY `answer` ENUM('a','b','c','d') NULL DEFAULT NULL");
        }

        if (!mg_table_exists('quiz_attempts')) {
            db()->exec("CREATE TABLE `quiz_attempts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `course_id` INT UNSIGNED NOT NULL,
                `score` INT NULL DEFAULT NULL,
                `passed` TINYINT(1) NOT NULL DEFAULT 0,
                `status` ENUM('graded','needs_review') NOT NULL DEFAULT 'graded',
                `details` MEDIUMTEXT NULL,
                `ai_feedback` TEXT NULL,
                `ai_model` VARCHAR(120) NULL DEFAULT NULL,
                `instructor_note` TEXT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_user_course` (`user_id`, `course_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table quiz_attempts';
        }

        /* ---------- Tasks and practical labs ---------- */
        if (!mg_table_exists('labs')) {
            db()->exec("CREATE TABLE `labs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `course_id` INT UNSIGNED NOT NULL,
                `kind` ENUM('lab','task') NOT NULL DEFAULT 'lab',
                `title` VARCHAR(200) NOT NULL,
                `instructions` MEDIUMTEXT NULL,
                `starter_repo` VARCHAR(300) NULL DEFAULT NULL,
                `submit_mode` ENUM('any','text','upload','github') NOT NULL DEFAULT 'any',
                `rubric` TEXT NULL,
                `pass_score` INT UNSIGNED NOT NULL DEFAULT 50,
                `is_required` TINYINT(1) NOT NULL DEFAULT 0,
                `is_published` TINYINT(1) NOT NULL DEFAULT 1,
                `sort_order` INT NOT NULL DEFAULT 0,
                `explanation` MEDIUMTEXT NULL,
                `explanation_video` VARCHAR(300) NULL DEFAULT NULL,
                `explained_by` INT UNSIGNED NULL DEFAULT NULL,
                `explained_at` DATETIME NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_course` (`course_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table labs';
        }
        if (!mg_table_exists('lab_submissions')) {
            db()->exec("CREATE TABLE `lab_submissions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `lab_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `answer_text` MEDIUMTEXT NULL,
                `github_url` VARCHAR(300) NULL DEFAULT NULL,
                `files` TEXT NULL,
                `status` ENUM('graded','needs_review') NOT NULL DEFAULT 'needs_review',
                `ai_score` INT NULL DEFAULT NULL,
                `ai_feedback` TEXT NULL,
                `ai_model` VARCHAR(120) NULL DEFAULT NULL,
                `ai_note` VARCHAR(255) NULL DEFAULT NULL,
                `final_score` INT NULL DEFAULT NULL,
                `instructor_feedback` TEXT NULL,
                `graded_by` INT UNSIGNED NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_lab_user` (`lab_id`, `user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table lab_submissions';
        }

        /* ---------- Modules, module assessments, homepage courses (schema 4) ---------- */
        if (!mg_table_exists('modules')) {
            db()->exec("CREATE TABLE `modules` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `course_id` INT UNSIGNED NOT NULL,
                `title` VARCHAR(200) NOT NULL,
                `summary` VARCHAR(400) NULL DEFAULT NULL,
                `sort_order` INT NOT NULL DEFAULT 0,
                `is_published` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_course` (`course_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table modules';
        }
        foreach (['lessons', 'labs', 'questions', 'quiz_attempts'] as $t) {
            mg_add_col($t, 'module_id', 'INT UNSIGNED NULL DEFAULT NULL', $log);
        }
        mg_add_col('courses', 'show_home', 'TINYINT(1) NOT NULL DEFAULT 1', $log);
        mg_add_col('courses', 'created_by', 'INT UNSIGNED NULL DEFAULT NULL', $log);

        // Sample courses that came with the first install and that nobody uses stop appearing on the homepage.
        if (val("SELECT COUNT(*) FROM settings WHERE k = 'mig_show_home'") == 0) {
            q("UPDATE courses SET show_home = 0 WHERE slug IN ('computer-appreciation','web-development-bootcamp','cybersecurity-fundamentals','ai-automation-for-business')
               AND id NOT IN (SELECT course_id FROM enrollments)");
            q("INSERT INTO settings (k, v) VALUES ('mig_show_home', '1')");
            $log[] = 'Hid unused sample courses from the homepage';
        }

        // Existing lessons, labs and quiz questions that are not in a module yet go into "Module 1" of their course
        // (their old final quiz becomes that module's assessment). Safe to repeat: it only touches rows with no module.
        foreach (rows('SELECT DISTINCT course_id FROM (SELECT course_id FROM lessons WHERE module_id IS NULL UNION SELECT course_id FROM labs WHERE module_id IS NULL UNION SELECT course_id FROM questions WHERE module_id IS NULL) x') as $r) {
            $cid = (int)$r['course_id'];
            $mid = (int)val('SELECT id FROM modules WHERE course_id = ? ORDER BY sort_order, id LIMIT 1', [$cid]);
            if (!$mid) {
                q("INSERT INTO modules (course_id, title, sort_order, is_published) VALUES (?, 'Module 1', 1, 1)", [$cid]);
                $mid = (int)db()->lastInsertId();
                $log[] = "Created Module 1 for course $cid";
            }
            foreach (['lessons', 'labs', 'questions', 'quiz_attempts'] as $t) {
                q("UPDATE `$t` SET module_id = ? WHERE course_id = ? AND module_id IS NULL", [$mid, $cid]);
            }
        }

        /* ---------- Email verification, password reset, offline certificates, learning-mode switch (schema 5) ---------- */
        mg_add_col('users', 'email_verified_at', 'DATETIME NULL DEFAULT NULL', $log);
        mg_add_col('users', 'verify_hash', 'CHAR(64) NULL DEFAULT NULL', $log);
        mg_add_col('users', 'verify_sent_at', 'DATETIME NULL DEFAULT NULL', $log);
        // everybody who already has an account counts as verified (done once, so later sign-ups still have to verify)
        if (val("SELECT COUNT(*) FROM settings WHERE k = 'mig_verified'") == 0) {
            q('UPDATE users SET email_verified_at = COALESCE(created_at, NOW()) WHERE email_verified_at IS NULL');
            q("INSERT INTO settings (k, v) VALUES ('mig_verified', '1')");
            $log[] = 'Marked existing users as verified';
        }
        if (!mg_table_exists('password_resets')) {
            db()->exec("CREATE TABLE `password_resets` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `token_hash` CHAR(64) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL DEFAULT NULL,
                `ip` VARCHAR(45) NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_user` (`user_id`), KEY `idx_hash` (`token_hash`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table password_resets';
        }
        if (!mg_table_exists('mode_changes')) {
            db()->exec("CREATE TABLE `mode_changes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `registration_id` INT UNSIGNED NOT NULL,
                `from_mode` VARCHAR(40) NULL DEFAULT NULL,
                `to_mode` VARCHAR(40) NOT NULL,
                `status` ENUM('done','requested','declined') NOT NULL DEFAULT 'done',
                `requested_by` INT UNSIGNED NULL DEFAULT NULL,
                `decided_by` INT UNSIGNED NULL DEFAULT NULL,
                `note` VARCHAR(300) NULL DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_reg` (`registration_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table mode_changes';
        }
        mg_add_col('courses', 'offline_certificate', 'TINYINT(1) NOT NULL DEFAULT 0', $log);

        /* ---------- Settings ---------- */
        $legacy = '';
        $cur = row("SELECT v FROM settings WHERE k = 'bank_details'");
        if ($cur) $legacy = (string)$cur['v'];
        mg_seed('payment_accounts', json_encode(mg_accounts_from_legacy($legacy), JSON_UNESCAPED_UNICODE), $log);
        mg_seed('installment_first_percent', '70', $log);
        mg_seed('installment_note', 'The second installment (30%) is paid after the first, on a date agreed with the hub administrator.', $log);
        mg_seed('refund_disclaimer', 'NO REFUND POLICY: All payments made to 360 GLOBAL NETWORK LIMITED are final and non-refundable once paid, whether in full or in installments. Please read this slip carefully before you pay.', $log);
        mg_seed('logo', '', $log);
        mg_seed('logo_mark', '', $log);
        mg_seed('ai_enabled', '0', $log);
        mg_seed('ai_provider', 'groq', $log);
        mg_seed('ai_api_key', '', $log);
        mg_seed('ai_model', 'llama-3.3-70b-versatile', $log);
        mg_seed('ai_base_url', '', $log);
        mg_seed('lab_pass_mark', '50', $log);
        mg_seed('offline_cert_mode', 'course', $log);   // off | all | course
        mg_seed('require_email_verification', '1', $log);
        mg_seed('site_url', '', $log);
        mg_seed('mail_driver', 'mail', $log);            // mail | smtp
        mg_seed('mail_from_email', '', $log);
        mg_seed('mail_from_name', '', $log);
        mg_seed('smtp_host', '', $log);
        mg_seed('smtp_port', '587', $log);
        mg_seed('smtp_secure', 'tls', $log);             // tls | ssl | none
        mg_seed('smtp_user', '', $log);
        mg_seed('smtp_pass', '', $log);

        /* ---------- Tech skills appear as courses (schema 6) ---------- */
        mg_add_col('courses', 'skill_id', 'INT UNSIGNED NULL DEFAULT NULL', $log);
        $made = sync_skill_courses();
        if ($made) $log[] = "Created $made course(s) from tech skills";

        /* ---------- Attendance Station staff login and fingerprint reset log (schema 8) ---------- */
        if (!mg_table_exists('station_login_attempts')) {
            db()->exec("CREATE TABLE `station_login_attempts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `email` VARCHAR(190) NOT NULL,
                `ip` VARCHAR(64) NULL DEFAULT NULL,
                `ok` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_email` (`email`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table station_login_attempts';
        }
        if (!mg_table_exists('fingerprint_audit')) {
            db()->exec("CREATE TABLE `fingerprint_audit` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `staff_id` INT UNSIGNED NOT NULL,
                `registration_id` INT UNSIGNED NULL DEFAULT NULL,
                `finger` VARCHAR(30) NULL DEFAULT NULL,
                `removed` INT UNSIGNED NOT NULL DEFAULT 0,
                `scope` VARCHAR(20) NOT NULL DEFAULT 'learner',
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`), KEY `idx_reg` (`registration_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $log[] = 'Created table fingerprint_audit';
        }

        /* ---------- Starter modules, lessons, labs and assessments for the tech-skill courses (schema 7) ---------- */
        [$filled, $mods] = seed_all_starter_content();
        if ($mods) $log[] = "Added starter content: $mods modules in $filled course(s)";

        /* ---------- Company name: 360 Tech Hub becomes 360 GLOBAL NETWORK LIMITED (schema 9) ---------- */
        $newName = '360 GLOBAL NETWORK LIMITED';
        q("UPDATE settings SET v = REPLACE(v, '360 Tech Hub (a sub-division of 360 Global Network Limited)', ?) WHERE v LIKE '%360 Tech Hub (a sub-division%'", [$newName]);
        q("UPDATE settings SET v = REPLACE(v, '360 Tech Hub', ?) WHERE k <> 'schema_version' AND v LIKE '%360 Tech Hub%'", [$newName]);
        q("UPDATE pages SET body = REPLACE(body, '<strong>360 Tech Hub</strong> is the training and technology services arm of <strong>360 Global Network Limited</strong>, a CAC-registered company.', '<strong>360 GLOBAL NETWORK LIMITED</strong> is a CAC-registered company providing technology training and technology services.') WHERE body LIKE '%360 Tech Hub</strong> is the training%'");
        q("UPDATE pages SET body = REPLACE(body, '360 Tech Hub', ?) WHERE body LIKE '%360 Tech Hub%'", [$newName]);
        q("UPDATE pages SET title = REPLACE(title, '360 Tech Hub', ?) WHERE title LIKE '%360 Tech Hub%'", [$newName]);
        q("UPDATE testimonials SET message = REPLACE(message, '360 Tech Hub', ?) WHERE message LIKE '%360 Tech Hub%'", [$newName]);
        $log[] = 'Company name updated to ' . $newName;

        q("INSERT INTO settings (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)", [(string)SCHEMA_VERSION]);
    } finally {
        if ($locked) q("SELECT RELEASE_LOCK('techhub_migrate')");
    }
    return $log;
}
