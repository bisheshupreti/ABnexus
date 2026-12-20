<?php
require_once __DIR__ . '/CodeSamples.php';
final class Api {
    public static function handle(string $a, string $verb, int $uid, array $u, array $d): array {
        $get = ['bootstrap', 'history', 'detail', 'leaderboard'];
        $post = [
            'learn',
            'preview',
            'solve',
            'quiz',
            'iteration_start',
            'iteration_submit',
            'code_sample',
            'code_run',
            'profile',
            'preferences',
            'hide_problem',
        ];
        if (!in_array($a, $verb === 'GET' ? $get : $post, true)) {
            throw new HttpError(405, 'Unknown action or wrong request method.');
        }
        switch ($a) {
            case 'bootstrap':
                return self::bootstrap($uid, $u);
            case 'leaderboard':
                return [
                    'entries' => rows(
                        "SELECT u.user_id,u.name,COALESCE(SUM(s.points),0) total,COALESCE(SUM(CASE WHEN s.event_type='SOLVER_RUN' THEN s.points ELSE 0 END),0) solver,COALESCE(SUM(CASE WHEN s.event_type='PRACTICE_ATTEMPT' THEN s.points ELSE 0 END),0) mcq,COALESCE(SUM(CASE WHEN s.event_type='ITERATION_ATTEMPT' THEN s.points ELSE 0 END),0) iteration,COALESCE(SUM(CASE WHEN s.event_type='CODE_SUBMISSION' THEN s.points ELSE 0 END),0) code FROM users u LEFT JOIN score_events s ON s.user_id=u.user_id WHERE u.role='STUDENT' GROUP BY u.user_id,u.name ORDER BY total DESC,u.user_id ASC LIMIT 100",
                    ),
                    'you' => score_summary($uid),
                ];
            case 'history':
                return self::history($uid);
            case 'detail':
                return self::detail($uid);
            case 'learn':
                $m = method_record($d['method_id'] ?? 0, false);
                progress($uid, (int) $m['method_id'], 'learn_completed');
                return ['message' => 'Lesson marked complete.'];
            case 'preview':
                [$m, $q] = method_input($d);
                return ['result' => MethodRegistry::solve($q)];
            case 'solve':
                [$m, $q] = method_input($d);
                $r = MethodRegistry::solve($q);
                $mid = (int) $m['method_id'];
                return user_tx($uid, function () use ($uid, $mid, $q, $r) {
                    $ok = $r['status'] === 'converged';
                    $id = write_sql(
                        'INSERT INTO solved_problems (user_id,method_id,input_data,result_data,iterations,status,error_message) VALUES (?,?,?,?,?,?,?)',
                        [
                            $uid,
                            $mid,
                            j($q),
                            j($r),
                            count($r['rows']),
                            $ok ? 'SUCCESS' : 'FAILED',
                            $ok ? null : $r['message'],
                        ],
                    );
                    $points = 0;
                    if ($ok) {
                        progress($uid, $mid, 'solver_used');
                        $points = award($uid, 'SOLVER_RUN', $id, 'solver:' . $mid, 2);
                    }
                    return ['id' => $id, 'result' => $r, 'points' => $points];
                });
            case 'quiz':
                $q = one(
                    'SELECT q.* FROM practice_questions q JOIN methods m ON m.method_id=q.method_id WHERE q.question_id=? AND q.is_active=1 AND m.status=\'PUBLISHED\'',
                    [ident($d['question_id'] ?? 0)],
                );
                if (!$q) {
                    throw new HttpError(404, 'Question not found.');
                }
                $answer = $d['answer'] ?? '';
                if (!is_string($answer) || !in_array($answer, ['A', 'B', 'C', 'D'], true)) {
                    throw new HttpError(422, 'Select an answer.');
                }
                return user_tx($uid, function () use ($uid, $q, $answer) {
                    $correct = $answer === $q['correct_answer'];
                    $id = write_sql(
                        'INSERT INTO practice_attempts (user_id,question_id,selected_answer,is_correct) VALUES (?,?,?,?)',
                        [$uid, $q['question_id'], $answer, (int) $correct],
                    );
                    $points = $correct ? award($uid, 'PRACTICE_ATTEMPT', $id, 'quiz:' . $q['question_id'], 5) : 0;
                    write_sql('UPDATE practice_attempts SET points_awarded=? WHERE attempt_id=?', [$points, $id]);
                    practice_progress($uid, (int) $q['method_id']);
                    return [
                        'correct' => $correct,
                        'answer' => $q['correct_answer'],
                        'explanation' => $q['explanation'],
                        'points' => $points,
                    ];
                });
            case 'iteration_start':
                return self::iterationStart($uid, $d);
            case 'iteration_submit':
                return self::iterationSubmit($uid, $d);
            case 'code_sample':
                [$m, $q] = method_input($d);
                MethodRegistry::requireCapability($m['key'], 'code');
                $lang = $d['language'] ?? 'Python';
                if (!in_array($lang, ['Python', 'C'], true)) {
                    throw new HttpError(422, 'Choose Python or C.');
                }
                return ['code' => CodeSamples::generate($q, $lang), 'stdin' => CodeSamples::stdin($q)];
            case 'code_run':
                return self::codeRun($uid, $d);
            case 'preferences':
                $n = $d['decimal_places'] ?? null;
                if (!is_int($n) || $n < 0 || $n > 12) {
                    throw new HttpError(422, 'Choose 0–12 decimal places.');
                }
                write_sql('UPDATE users SET decimal_places=? WHERE user_id=?', [$n, $uid]);
                return ['decimal_places' => $n];
            case 'profile':
                $name = $d['name'] ?? '';
                if (!is_string($name) || trim($name) === '' || mb_strlen($name, 'UTF-8') > 100) {
                    throw new HttpError(422, 'Use a name of 1–100 characters.');
                }
                write_sql('UPDATE users SET name=? WHERE user_id=?', [trim($name), $uid]);
                return ['message' => 'Profile updated.'];
            case 'hide_problem':
                $id = ident($d['problem_id'] ?? 0);
                $p = one(
                    "SELECT problem_id FROM iteration_problems WHERE problem_id=? AND created_by=? AND problem_type='CUSTOM'",
                    [$id, $uid],
                );
                if (!$p) {
                    throw new HttpError(404, 'Own problem not found.');
                }
                write_sql('UPDATE iteration_problems SET is_active=0 WHERE problem_id=?', [$id]);
                return ['message' => 'Problem removed from your practice list. Its attempts remain in history.'];
        }
        throw new HttpError(404, 'Unknown action.');
    }
    private static function bootstrap(int $uid, array $u): array {
        $methods = rows("SELECT * FROM methods WHERE status='PUBLISHED' ORDER BY sort_order,method_id");
        foreach ($methods as &$m) {
            $m['key'] = $m['engine_key'];
            $m['engine'] = MethodRegistry::definitions()[$m['key'] ?? ''] ?? null;
            $m['algorithm'] = json_decode($m['algorithm'] ?? '', true) ?? [$m['algorithm']];
            $m['applications'] = json_decode($m['applications'] ?? '', true) ?? [$m['applications']];
            $m['lesson_input'] = json_decode($m['lesson_input'] ?? '', true);
            $m['examples'] = rows(
                'SELECT example_id,title,equation,description,iteration_table FROM solved_examples WHERE method_id=?',
                [$m['method_id']],
            );
            foreach ($m['examples'] as &$ex) {
                $ex['iteration_table'] = json_decode($ex['iteration_table'] ?? '', true);
            }
            unset($ex);
            $m['samples'] = rows('SELECT language,title,code,description FROM code_samples WHERE method_id=?', [
                $m['method_id'],
            ]);
        }
        unset($m);
        $iter = rows(
            "SELECT p.problem_id,p.method_id,p.title,p.question,p.input_data,p.problem_type,p.created_by FROM iteration_problems p JOIN methods m ON m.method_id=p.method_id WHERE p.is_active=1 AND m.status='PUBLISHED' AND (p.created_by IS NULL OR p.created_by=?) ORDER BY p.problem_id",
            [$uid],
        );
        foreach ($iter as &$p) {
            $p['input_data'] = json_decode($p['input_data'], true);
        }
        unset($p);
        $code = rows(
            "SELECT p.code_problem_id,p.method_id,p.title,p.description,p.input_data,p.language,p.stdin_template FROM code_problems p JOIN methods m ON m.method_id=p.method_id WHERE p.is_active=1 AND m.status='PUBLISHED' ORDER BY p.code_problem_id",
        );
        foreach ($code as &$p) {
            $p['input_data'] = json_decode($p['input_data'], true);
        }
        unset($p);
        $progress = rows(
            'SELECT p.*,m.engine_key FROM user_method_progress p JOIN methods m ON m.method_id=p.method_id WHERE p.user_id=?',
            [$uid],
        );
        foreach ($progress as &$p) {
            $flags = MethodRegistry::milestones($p['engine_key']);
            $p['completion_percentage'] = round(
                (100 * array_sum(array_map(fn($f) => (int) $p[$f], $flags))) / count($flags),
            );
        }
        unset($p);
        return [
            'user' => $u,
            'methods' => $methods,
            'progress' => $progress,
            'stats' => score_summary($uid),
            'questions' => rows(
                "SELECT q.question_id,q.method_id,q.question,q.option_a,q.option_b,q.option_c,q.option_d FROM practice_questions q JOIN methods m ON m.method_id=q.method_id WHERE q.is_active=1 AND m.status='PUBLISHED'",
            ),
            'iteration_problems' => $iter,
            'code_problems' => $code,
        ];
    }
    private static function iterationStart(int $uid, array $d): array {
        return user_tx($uid, function () use ($uid, $d) {
            if (!empty($d['problem_id'])) {
                $p = one(
                    'SELECT p.* FROM iteration_problems p JOIN methods m ON m.method_id=p.method_id WHERE p.problem_id=? AND p.is_active=1 AND (p.created_by IS NULL OR p.created_by=?) AND m.status=\'PUBLISHED\'',
                    [ident($d['problem_id']), $uid],
                );
                if (!$p) {
                    throw new HttpError(404, 'Practice problem not found.');
                }
                $q = json_decode($p['input_data'], true);
            } else {
                [$m, $q] = method_input($d);
                MethodRegistry::requireCapability($m['key'], 'iteration');
                if (isset($q['max_iterations'])) {
                    $q['max_iterations'] = min(10, $q['max_iterations']);
                }
                $raw = j($q);
                $p = one(
                    "SELECT * FROM iteration_problems WHERE created_by=? AND method_id=? AND input_data=? AND problem_type='CUSTOM' AND is_active=1 LIMIT 1",
                    [$uid, $m['method_id'], $raw],
                );
                if (!$p) {
                    $id = write_sql(
                        "INSERT INTO iteration_problems (method_id,created_by,title,question,input_data,problem_type) VALUES (?,?,?,?,?,'CUSTOM')",
                        [
                            $m['method_id'],
                            $uid,
                            'My problem: ' . mb_substr(MethodRegistry::describe($q), 0, 120),
                            'Fill each numerical cell. Up to ten iterations are shown.',
                            $raw,
                        ],
                    );
                    $p = one('SELECT * FROM iteration_problems WHERE problem_id=?', [$id]);
                }
            }
            MethodRegistry::requireCapability($q['method'], 'iteration');
            $r = MethodRegistry::solve($q);
            if (!$r['rows'] || $r['status'] === 'failed') {
                throw new HttpError(422, $r['message']);
            }
            $mask = [];
            foreach ($r['rows'] as $row) {
                foreach ($r['columns'] as $col) {
                    if (is_numeric($row[$col]) && is_finite((float) $row[$col])) {
                        $mask[] = $row['n'] . ':' . $col;
                        write_sql(
                            'INSERT IGNORE INTO iteration_answers (problem_id,iteration_no,column_name,correct_value) VALUES (?,?,?,?)',
                            [$p['problem_id'], $row['n'], $col, $row[$col]],
                        );
                    }
                };
            }
            $id = write_sql('INSERT INTO iteration_attempts (user_id,problem_id) VALUES (?,?)', [
                $uid,
                $p['problem_id'],
            ]);
            return [
                'attempt_id' => $id,
                'problem_id' => (int) $p['problem_id'],
                'input' => $q,
                'columns' => $r['columns'],
                'row_count' => count($r['rows']),
                'cells' => $mask,
                'labels' => $r['column_labels'] ?? null,
                'abs_tolerance' => (float) $p['grading_abs_tolerance'],
                'rel_tolerance' => $p['grading_rel_tolerance'] === null ? 0 : (float) $p['grading_rel_tolerance'],
            ];
        });
    }
    private static function iterationSubmit(int $uid, array $d): array {
        $id = ident($d['attempt_id'] ?? 0);
        $cells = $d['cells'] ?? [];
        if (!is_array($cells) || count($cells) > 1500) {
            throw new HttpError(422, 'Invalid cell values.');
        }
        return user_tx($uid, function () use ($uid, $id, $cells) {
            $a = one(
                'SELECT a.*,p.method_id,p.problem_type,p.grading_abs_tolerance,p.grading_rel_tolerance FROM iteration_attempts a JOIN iteration_problems p ON p.problem_id=a.problem_id WHERE a.attempt_id=? AND a.user_id=? FOR UPDATE',
                [$id, $uid],
            );
            if (!$a) {
                throw new HttpError(404, 'Attempt not found.');
            }
            if ($a['status'] !== 'IN_PROGRESS') {
                throw new HttpError(409, 'This attempt was already graded. Start a new attempt to practise again.');
            }
            $keys = rows(
                'SELECT iteration_no,column_name,correct_value FROM iteration_answers WHERE problem_id=? ORDER BY iteration_no,answer_id',
                [$a['problem_id']],
            );
            $feedback = [];
            $correct = 0;
            foreach ($keys as $key) {
                $k = $key['iteration_no'] . ':' . $key['column_name'];
                $v = $cells[$k] ?? null;
                if ($v !== null && !is_scalar($v)) {
                    throw new HttpError(422, 'Each cell must contain a number.');
                }
                $v = !is_bool($v) && is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
                $expected = (float) $key['correct_value'];
                $tol = max(
                    (float) $a['grading_abs_tolerance'],
                    (float) ($a['grading_rel_tolerance'] ?? 0) * abs($expected),
                );
                $ok = $v !== null && abs($v - $expected) <= $tol;
                $correct += (int) $ok;
                $feedback[$k] = ['correct' => $ok, 'expected' => $expected, 'entered' => $v];
                write_sql(
                    'INSERT INTO iteration_attempt_cells (attempt_id,problem_id,iteration_no,column_name,student_value,is_correct) VALUES (?,?,?,?,?,?)',
                    [$id, $a['problem_id'], $key['iteration_no'], $key['column_name'], $v, (int) $ok],
                );
            }
            $score = count($keys) ? round((100 * $correct) / count($keys), 2) : 0;
            if ($a['problem_type'] === 'CUSTOM') {
                $old = one(
                    "SELECT COALESCE(MAX(a.score),0) best FROM iteration_attempts a JOIN iteration_problems p ON p.problem_id=a.problem_id WHERE a.user_id=? AND p.method_id=? AND p.problem_type='CUSTOM' AND a.status='EVALUATED'",
                    [$uid, $a['method_id']],
                );
            } else {
                $old = one(
                    "SELECT COALESCE(MAX(score),0) best FROM iteration_attempts WHERE user_id=? AND problem_id=? AND status='EVALUATED'",
                    [$uid, $a['problem_id']],
                );
            }
            write_sql(
                "UPDATE iteration_attempts SET status='EVALUATED',score=?,submitted_at=CURRENT_TIMESTAMP WHERE attempt_id=?",
                [$score, $id],
            );
            $points = award(
                $uid,
                'ITERATION_ATTEMPT',
                $id,
                'iteration:' . $id,
                max(0, round($score * 0.2, 2) - round((float) $old['best'] * 0.2, 2)),
            );
            practice_progress($uid, (int) $a['method_id']);
            return [
                'score' => $score,
                'correct' => $correct,
                'total' => count($keys),
                'feedback' => $feedback,
                'points' => $points,
            ];
        });
    }
    private static function codeRun(int $uid, array $d): array {
        rate_limit('code:' . $uid, 20, 60);
        $lang = $d['language'] ?? '';
        $code = $d['code'] ?? '';
        if (
            !in_array($lang, ['Python', 'C'], true) ||
            !is_string($code) ||
            trim($code) === '' ||
            strlen($code) > 32000
        ) {
            throw new HttpError(422, 'Choose Python or C and enter up to 32 KB of code.');
        }
        $pid = null;
        $cases = [];
        $template = '';
        if (!empty($d['code_problem_id'])) {
            $p = one(
                'SELECT p.* FROM code_problems p JOIN methods m ON m.method_id=p.method_id WHERE p.code_problem_id=? AND p.is_active=1 AND m.status=\'PUBLISHED\'',
                [ident($d['code_problem_id'])],
            );
            if (!$p) {
                throw new HttpError(404, 'Code problem not found.');
            }
            if ($p['language'] !== 'Both' && $p['language'] !== $lang) {
                throw new HttpError(422, 'Language not allowed for this problem.');
            }
            $m = method_record($p['method_id']);
            $q = json_decode($p['input_data'], true);
            $cases = json_decode($p['test_cases'], true);
            $pid = (int) $p['code_problem_id'];
            $template = trim((string) ($p['stdin_template'] ?? ''));
            $abs = (float) ($p['grading_abs_tolerance'] ?? 0);
            $rel = (float) ($p['grading_rel_tolerance'] ?? 0);
        } else {
            [$m, $q] = method_input($d);
            $cases = [['input' => $q]];
            $abs = 1e-6;
            $rel = 1e-6;
        }
        MethodRegistry::requireCapability($m['key'], 'code');
        if (!is_array($cases) || !$cases || count($cases) > 3) {
            throw new HttpError(422, 'Invalid test configuration.');
        }
        $references = [];
        foreach ($cases as $case) {
            $q2 = $case['input'];
            $q2['method'] = $m['key'];
            $r = MethodRegistry::solve($q2);
            if ($r['status'] !== 'converged') {
                throw new HttpError(422, 'Reference calculation did not converge: ' . $r['message']);
            }
            $references[] = [
                'input' => $r['input'],
                'answer' => $r['answer'],
                // A problem may define its own input order; otherwise the method's standard order is used.
                'stdin' => $template !== ''
                    ? CodeSamples::fromTemplate($template, $r['input'])
                    : CodeSamples::stdin($r['input']),
            ];
        }
        $id = write_sql(
            "INSERT INTO code_submissions (user_id,method_id,code_problem_id,language,code,input_data,expected_output,grading_abs_tolerance,grading_rel_tolerance,execution_status) VALUES (?,?,?,?,?,?,?,?,?,'RUNNING')",
            [$uid, $m['method_id'], $pid, $lang, $code, j($q), j(array_column($references, 'answer')), $abs, $rel],
        );
        $outputs = [];
        $all = true;
        $status = 'COMPLETED';
        $elapsed = 0;
        $error = null;
        set_time_limit(90);
        foreach ($references as $ref) {
            try {
                $out = self::runner($lang, $code, $ref['stdin']);
            } catch (Throwable $ex) {
                $out = [
                    'status' => 'REJECTED',
                    'stdout' => '',
                    'stderr' => 'Code execution is temporarily unavailable. Your submission has been saved.',
                    'time_ms' => 0,
                ];
                error_log('ABnexus runner: ' . $ex->getMessage());
            }
            $elapsed += (int) ($out['time_ms'] ?? 0);
            $lines = preg_split('/\r?\n/', trim($out['stdout'] ?? ''));
            $numbers = self::lastLineNumbers($lines, count($ref['answer']));
            $ok = $out['status'] === 'COMPLETED' && self::matches($numbers, $ref['answer'], $abs, $rel);
            $all = $all && $ok;
            $outputs[] = $out + [
                'correct' => $ok,
                'expected' => $ref['answer'],
                'stdin' => $ref['stdin'],
            ];
            if ($out['status'] !== 'COMPLETED') {
                $status = $out['status'];
                $error = $out['stderr'] ?? 'Execution failed.';
                break;
            }
        }
        $points = user_tx($uid, function () use ($uid, $m, $pid, $id, $outputs, $status, $all, $elapsed, $error) {
            write_sql(
                'UPDATE code_submissions SET output_data=?,is_correct=?,execution_status=?,error_message=?,execution_time_ms=? WHERE submission_id=?',
                [j($outputs), $status === 'COMPLETED' ? (int) $all : null, $status, $error, $elapsed, $id],
            );
            if ($all && $status === 'COMPLETED') {
                progress($uid, (int) $m['method_id'], 'code_submitted');
                return award(
                    $uid,
                    'CODE_SUBMISSION',
                    $id,
                    $pid ? 'code:bank:' . $pid : 'code:custom:' . $m['method_id'],
                    10,
                );
            }
            return 0;
        });
        return [
            'submission_id' => $id,
            'status' => $status,
            'correct' => $all && $status === 'COMPLETED',
            'cases' => $outputs,
            'points' => $points,
            'time_ms' => $elapsed,
        ];
    }
    /**
     * The answer printed on the last non-empty output line.
     * A line of plain numbers is used as is. Otherwise labels are tolerated ("y(0.5000) = 1.2345",
     * "Root = 1.52"): the last $want numbers on that line are used.
     */
    private static function lastLineNumbers(array $lines, int $want = 1): ?array {
        $lines = array_values(array_filter(array_map('trim', $lines), fn($l) => $l !== ''));
        $last = $lines ? end($lines) : '';
        $tokens = preg_split('/\s+/', $last, -1, PREG_SPLIT_NO_EMPTY);
        $numbers = [];
        $plain = true;
        foreach ($tokens as $t) {
            if (!preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/D', $t)) {
                $plain = false;
                break;
            }
            $numbers[] = (float) $t;
        }
        if ($plain && $numbers) {
            return $numbers;
        }
        preg_match_all('/(?<![\w.])[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?(?![\w])/', $last, $m);
        $found = array_map('floatval', $m[0]);
        return count($found) >= max(1, $want) ? array_slice($found, -max(1, $want)) : null;
    }
    private static function matches(?array $got, array $expected, float $abs, float $rel): bool {
        if ($got === null || count($got) !== count($expected)) {
            return false;
        }
        foreach ($expected as $i => $want) {
            if (!is_finite($got[$i]) || abs($got[$i] - $want) > max($abs, $rel * abs($want))) {
                return false;
            }
        }
        return true;
    }
    private static function runner(string $lang, string $code, string $stdin): array {
        if (!config('runner_token')) {
            throw new RuntimeException('Run tools/setup.php to create the runner key.');
        }
        $c = curl_init(rtrim(config('runner_url'), '/') . '/run');
        curl_setopt_array($c, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => j(['language' => $lang, 'code' => $code, 'stdin' => $stdin]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . config('runner_token')],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => (int) config('code_timeout'),
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ]);
        $raw = curl_exec($c);
        $status = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        $err = curl_error($c);
        curl_close($c);
        if ($raw === false || $status !== 200) {
            throw new RuntimeException($err ?: 'Runner returned HTTP ' . $status);
        }
        $out = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (
            !is_array($out) ||
            !in_array(
                $out['status'] ?? '',
                ['COMPLETED', 'COMPILE_ERROR', 'RUNTIME_ERROR', 'TIMEOUT', 'REJECTED'],
                true,
            )
        ) {
            throw new RuntimeException('Invalid runner response.');
        }
        return $out;
    }
    private static function history(int $uid): array {
        $kind = $_GET['kind'] ?? 'solver';
        $page = $_GET['page'] ?? '1';
        if (!is_string($page) || !preg_match('/^[0-9]{1,5}$/D', $page)) {
            throw new HttpError(422, 'Invalid page.');
        }
        $page = max(1, (int) $page);
        $offset = ($page - 1) * 20;
        $map = [
            'solver' => [
                'solved_problems s JOIN methods m ON m.method_id=s.method_id',
                's.solved_problem_id id,m.name method,s.status,s.solved_at date,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.input_data,\'$.equation\')),m.name) title',
                'solved_problems',
                's.solved_at',
            ],
            'mcq' => [
                'practice_attempts s JOIN practice_questions q ON q.question_id=s.question_id JOIN methods m ON m.method_id=q.method_id',
                's.attempt_id id,m.name method,IF(s.is_correct,\'Correct\',\'Incorrect\') status,s.attempted_at date,q.question title',
                'practice_attempts',
                's.attempted_at',
            ],
            'iteration' => [
                'iteration_attempts s JOIN iteration_problems p ON p.problem_id=s.problem_id JOIN methods m ON m.method_id=p.method_id',
                's.attempt_id id,m.name method,s.status,s.started_at date,p.title,s.score',
                'iteration_attempts',
                's.started_at',
            ],
            'code' => [
                'code_submissions s JOIN methods m ON m.method_id=s.method_id',
                's.submission_id id,m.name method,s.execution_status status,s.submitted_at date,CONCAT(s.language,\' · \',COALESCE(JSON_UNQUOTE(JSON_EXTRACT(s.input_data,\'$.equation\')),JSON_UNQUOTE(JSON_EXTRACT(s.input_data,\'$.g\')),m.name)) title,s.is_correct',
                'code_submissions',
                's.submitted_at',
            ],
        ];
        if (!is_string($kind) || !isset($map[$kind])) {
            throw new HttpError(422, 'Invalid history category.');
        }
        [$from, $select, $table, $date] = $map[$kind];
        $count = one("SELECT COUNT(*) n FROM $table WHERE user_id=?", [$uid]);
        return [
            'items' => rows(
                "SELECT $select FROM $from WHERE s.user_id=? ORDER BY $date DESC,id DESC LIMIT 20 OFFSET $offset",
                [$uid],
            ),
            'page' => $page,
            'pages' => max(1, (int) ceil($count['n'] / 20)),
        ];
    }
    private static function detail(int $uid): array {
        $id = ident($_GET['id'] ?? 0);
        $kind = $_GET['kind'] ?? '';
        if ($kind === 'solver') {
            $r = one('SELECT * FROM solved_problems WHERE solved_problem_id=? AND user_id=?', [$id, $uid]);
            if ($r) {
                $r['input_data'] = json_decode($r['input_data'], true);
                $r['result_data'] = json_decode($r['result_data'], true);
            }
        } elseif ($kind === 'mcq') {
            $r = one(
                'SELECT a.*,q.question,q.option_a,q.option_b,q.option_c,q.option_d,q.correct_answer,q.explanation FROM practice_attempts a JOIN practice_questions q ON q.question_id=a.question_id WHERE a.attempt_id=? AND a.user_id=?',
                [$id, $uid],
            );
        } elseif ($kind === 'iteration') {
            $r = one(
                'SELECT a.*,p.title,p.input_data FROM iteration_attempts a JOIN iteration_problems p ON p.problem_id=a.problem_id WHERE a.attempt_id=? AND a.user_id=?',
                [$id, $uid],
            );
            if ($r) {
                $r['input_data'] = json_decode($r['input_data'], true);
                $r['cells'] = rows(
                    'SELECT c.iteration_no,c.column_name,c.student_value,c.is_correct,k.correct_value FROM iteration_attempt_cells c JOIN iteration_answers k ON k.problem_id=c.problem_id AND k.iteration_no=c.iteration_no AND k.column_name=c.column_name WHERE c.attempt_id=? ORDER BY c.iteration_no,c.cell_id',
                    [$id],
                );
            }
        } elseif ($kind === 'code') {
            $r = one('SELECT * FROM code_submissions WHERE submission_id=? AND user_id=?', [$id, $uid]);
            if ($r) {
                foreach (['input_data', 'output_data', 'expected_output'] as $k) {
                    $r[$k] = $r[$k] === null ? null : json_decode($r[$k], true);
                };
            }
        } else {
            throw new HttpError(422, 'Invalid category.');
        }
        if (!$r) {
            throw new HttpError(404, 'History entry not found.');
        }
        return ['entry' => $r];
    }
}
