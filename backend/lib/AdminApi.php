<?php
require_once __DIR__ . '/CodeSamples.php';
final class AdminApi {
    public static function handle(string $action, string $verb, array $d): array {
        if ($verb === 'GET') {
            if ($action === 'catalogue') {
                return [
                    'methods' => rows(
                        'SELECT m.*, (SELECT COUNT(*) FROM practice_questions q WHERE q.method_id=m.method_id AND q.is_active=1) questions FROM methods m ORDER BY m.sort_order,m.method_id',
                    ),
                    'categories' => [
                        'Root Finding',
                        'Linear Equations',
                        'Interpolation',
                        'Numerical Integration',
                        'Regression',
                        'Numerical Differentiation',
                        'Ordinary Differential Equations',
                        'Partial Differential Equations',
                    ],
                    'engines' => array_map(fn($d) => $d['name'], MethodRegistry::definitions()),
                    'engine_definitions' => MethodRegistry::definitions(),
                ];
            }
            if ($action === 'content') {
                $id = ident($_GET['method_id'] ?? 0);
                $m = self::method($id);
                foreach (['algorithm', 'applications', 'lesson_input'] as $k) {
                    $m[$k] = json_decode($m[$k] ?? '', true);
                }
                return [
                    'method' => $m,
                    'questions' => rows(
                        'SELECT * FROM practice_questions WHERE method_id=? ORDER BY is_active DESC,question_id',
                        [$id],
                    ),
                    'examples' => rows('SELECT * FROM solved_examples WHERE method_id=? ORDER BY example_id', [$id]),
                    'samples' => rows('SELECT * FROM code_samples WHERE method_id=? ORDER BY sample_id', [$id]),
                    'iteration' => rows(
                        "SELECT * FROM iteration_problems WHERE method_id=? AND problem_type='PREBUILT' ORDER BY is_active DESC,problem_id",
                        [$id],
                    ),
                    'code' => rows(
                        'SELECT * FROM code_problems WHERE method_id=? ORDER BY is_active DESC,code_problem_id',
                        [$id],
                    ),
                ];
            }
            throw new HttpError(404, 'Unknown admin action.');
        }
        if ($verb !== 'POST') {
            throw new HttpError(405, 'Method not allowed.');
        }
        db()->begin_transaction();
        try {
            switch ($action) {
                case 'method_save':
                    $out = self::saveMethod($d);
                    break;
                case 'method_archive':
                    $id = ident($d['method_id'] ?? 0);
                    self::method($id);
                    write_sql("UPDATE methods SET status='ARCHIVED' WHERE method_id=?", [$id]);
                    $out = ['message' => 'Method removed from the student catalogue. All history is preserved.'];
                    break;
                case 'method_delete':
                    $out = self::deleteMethod($d);
                    break;
                case 'question_save':
                    $out = self::saveQuestion($d);
                    break;
                case 'example_save':
                    $out = self::saveExample($d);
                    break;
                case 'sample_save':
                    $out = self::saveSample($d);
                    break;
                case 'problem_save':
                    $out = self::saveProblem($d);
                    break;
                case 'content_archive':
                    $out = self::archive($d);
                    break;
                default:
                    throw new HttpError(404, 'Unknown admin action.');
            }
            db()->commit();
            return $out;
        } catch (Throwable $e) {
            db()->rollback();
            throw $e;
        }
    }
    private static function text(array $d, string $key, int $limit, bool $required = true): string {
        $v = $d[$key] ?? '';
        if (!is_string($v) || mb_strlen($v) > $limit) {
            throw new HttpError(422, 'Invalid ' . $key . ' (maximum ' . $limit . ' characters).');
        }
        $v = trim($v);
        if ($required && $v === '') {
            throw new HttpError(422, 'Please complete ' . $key . '.');
        }
        return $v;
    }
    private static function method(int $id): array {
        $m = one('SELECT * FROM methods WHERE method_id=? FOR UPDATE', [$id]);
        if (!$m) {
            throw new HttpError(404, 'Method not found.');
        }
        return $m;
    }
    private static function owned(string $table, string $pk, int $id, int $mid): array {
        $r = one("SELECT * FROM $table WHERE $pk=? AND method_id=?", [$id, $mid]);
        if (!$r) {
            throw new HttpError(404, 'Content not found in this method.');
        }
        return $r;
    }
    private static function saveMethod(array $d): array {
        $id = empty($d['method_id']) ? null : ident($d['method_id']);
        $old = $id ? self::method($id) : null;
        $name = self::text($d, 'name', 150);
        $cat = self::text($d, 'category', 100);
        $status = $d['status'] ?? 'DRAFT';
        if (!in_array($status, ['DRAFT', 'PUBLISHED', 'ARCHIVED'], true)) {
            throw new HttpError(422, 'Invalid publication status.');
        }
        $engine = $d['engine_key'] ?? null;
        if ($engine === '') {
            $engine = null;
        }
        if ($engine !== null && (!is_string($engine) || !MethodRegistry::has($engine))) {
            throw new HttpError(422, 'Select an installed engine or learning content only.');
        }
        if ($old && $old['engine_key'] !== null && $old['engine_key'] !== $engine) {
            $count = one(
                'SELECT (SELECT COUNT(*) FROM solved_problems WHERE method_id=?)+(SELECT COUNT(*) FROM iteration_problems WHERE method_id=?)+(SELECT COUNT(*) FROM code_problems WHERE method_id=?)+(SELECT COUNT(*) FROM solved_examples WHERE method_id=?)+(SELECT COUNT(*) FROM code_samples WHERE method_id=?) n',
                [$id, $id, $id, $id, $id],
            );
            if ($count['n'] > 0) {
                throw new HttpError(
                    409,
                    'This method already has calculations or linked examples/problems. Create a separate method to use a different engine.',
                );
            }
        }
        $alg = $d['algorithm'] ?? [];
        if (!is_array($alg) || count($alg) > 20) {
            throw new HttpError(422, 'Use at most 20 algorithm steps.');
        }
        $steps = [];
        foreach ($alg as $step) {
            if (!is_array($step)) {
                throw new HttpError(422, 'Invalid algorithm step.');
            }
            $steps[] = [
                'title' => self::text($step, 'title', 140),
                'explanation' => self::text($step, 'explanation', 2000),
                'math' => self::text($step, 'math', 1000, false),
            ];
        }
        $theory = self::text($d, 'theory', 30000, $status === 'PUBLISHED');
        if ($status === 'PUBLISHED' && !$steps) {
            throw new HttpError(422, 'Add at least one clear algorithm step before publishing.');
        }
        $applications = $d['applications'] ?? [];
        if (!is_array($applications) || count($applications) > 15) {
            throw new HttpError(422, 'Use at most 15 applications.');
        }
        foreach ($applications as $a) {
            if (!is_string($a) || mb_strlen($a) > 1000) {
                throw new HttpError(422, 'Invalid application text.');
            }
        }
        $sort = $d['sort_order'] ?? 0;
        if (!is_int($sort) || $sort < 0 || $sort > 10000) {
            throw new HttpError(422, 'Display order must be 0–10000.');
        }
        $q = null;
        if ($engine) {
            $q = $d['lesson_input'] ?? null;
            if (!is_array($q)) {
                throw new HttpError(422, 'Provide the lesson calculation inputs.');
            }
            $q['method'] = $engine;
            $q = MethodRegistry::normalize($q);
            $r = MethodRegistry::solve($q);
            if ($r['status'] !== 'converged') {
                throw new HttpError(422, 'Choose lesson inputs that produce a successful result: ' . $r['message']);
            }
        }
        $values = [
            $name,
            $cat,
            $theory,
            j($steps),
            j($applications),
            self::text($d, 'stepwise_explanation', 12000, false),
            self::text($d, 'formula_tex', 2000, false),
            self::text($d, 'convergence', 5000, false),
            $engine,
            $status,
            $sort,
            (int) (($d['is_featured'] ?? false) === true),
            $q ? j($q) : null,
        ];
        try {
            if ($id) {
                write_sql(
                    'UPDATE methods SET name=?,category=?,theory=?,algorithm=?,applications=?,stepwise_explanation=?,formula_tex=?,convergence=?,engine_key=?,status=?,sort_order=?,is_featured=?,lesson_input=? WHERE method_id=?',
                    [...$values, $id],
                );
            } else {
                $id = write_sql(
                    'INSERT INTO methods (name,category,theory,algorithm,applications,stepwise_explanation,formula_tex,convergence,engine_key,status,sort_order,is_featured,lesson_input) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                    $values,
                );
            }
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                throw new HttpError(409, 'A method with this name already exists.');
            }
            throw $e;
        }
        if ($old && $old['engine_key'] === null && MethodRegistry::supports($engine, 'iteration')) {
            write_sql('UPDATE user_method_progress SET practice_completed=0 WHERE method_id=?', [$id]);
        }
        return ['method_id' => $id, 'message' => 'Method and lesson saved.'];
    }
    private static function deleteMethod(array $d): array {
        $id = ident($d['method_id'] ?? 0);
        $m = self::method($id);
        if ($m['status'] !== 'ARCHIVED') {
            throw new HttpError(409, 'Archive the method before permanently deleting it.');
        }
        $used = one(
            'SELECT (SELECT COUNT(*) FROM solved_problems WHERE method_id=?)+(SELECT COUNT(*) FROM code_submissions WHERE method_id=?)+(SELECT COUNT(*) FROM practice_attempts a JOIN practice_questions q ON q.question_id=a.question_id WHERE q.method_id=?)+(SELECT COUNT(*) FROM iteration_attempts a JOIN iteration_problems p ON p.problem_id=a.problem_id WHERE p.method_id=?)+(SELECT COUNT(*) FROM user_method_progress WHERE method_id=?) n',
            [$id, $id, $id, $id, $id],
        );
        if ((int) $used['n'] > 0) {
            throw new HttpError(
                409,
                'This method has learner history or progress. Keep it archived to preserve those records.',
            );
        }
        write_sql('DELETE FROM methods WHERE method_id=?', [$id]);
        return ['message' => 'Unused method and its learning content permanently deleted.'];
    }
    private static function saveQuestion(array $d): array {
        $mid = ident($d['method_id'] ?? 0);
        self::method($mid);
        $answer = $d['correct_answer'] ?? '';
        if (!in_array($answer, ['A', 'B', 'C', 'D'], true)) {
            throw new HttpError(422, 'Select the correct answer.');
        }
        $vals = [$mid, self::text($d, 'question', 5000)];
        foreach (['a', 'b', 'c', 'd'] as $k) {
            $vals[] = self::text($d, 'option_' . $k, 1500);
        }
        $vals[] = $answer;
        $vals[] = self::text($d, 'explanation', 5000);
        // Always create a new question revision; existing attempts still refer to their original text/key.
        if (!empty($d['question_id'])) {
            $old = self::owned('practice_questions', 'question_id', ident($d['question_id']), $mid);
            write_sql('UPDATE practice_questions SET is_active=0 WHERE question_id=?', [$old['question_id']]);
        }
        $id = write_sql(
            'INSERT INTO practice_questions (method_id,question,option_a,option_b,option_c,option_d,correct_answer,explanation) VALUES (?,?,?,?,?,?,?,?)',
            $vals,
        );
        return ['id' => $id, 'message' => 'Question saved. Earlier attempts keep their original question and answer.'];
    }
    private static function taskInput(array $d, array $m, int $max = 200): array {
        if (!$m['engine_key']) {
            throw new HttpError(422, 'Install a calculation engine before adding numerical exercises.');
        }
        $q = $d['input'] ?? null;
        if (!is_array($q)) {
            throw new HttpError(422, 'Enter valid numerical inputs.');
        }
        $q['method'] = $m['engine_key'];
        $q = MethodRegistry::normalize($q);
        if (isset($q['max_iterations']) && $q['max_iterations'] > $max) {
            throw new HttpError(422, 'Use at most ' . $max . ' iterations for this exercise.');
        }
        return $q;
    }
    private static function saveExample(array $d): array {
        $mid = ident($d['method_id'] ?? 0);
        $m = self::method($mid);
        $id = empty($d['example_id']) ? null : ident($d['example_id']);
        if ($id) {
            self::owned('solved_examples', 'example_id', $id, $mid);
        }
        $title = self::text($d, 'title', 200);
        $description = self::text($d, 'description', 15000);
        $r = null;
        $eq = self::text($d, 'equation', 240, false);
        if ($m['engine_key']) {
            $q = self::taskInput($d, $m);
            $r = MethodRegistry::solve($q);
            if ($r['status'] !== 'converged') {
                throw new HttpError(422, 'Example did not converge: ' . $r['message']);
            }
            $eq = MethodRegistry::describe($q);
        }
        $vals = [$mid, $title, $eq, $description, $r ? j($r) : null];
        if ($id) {
            write_sql(
                'UPDATE solved_examples SET method_id=?,title=?,equation=?,description=?,iteration_table=? WHERE example_id=?',
                [...$vals, $id],
            );
        } else {
            $id = write_sql(
                'INSERT INTO solved_examples (method_id,title,equation,description,iteration_table) VALUES (?,?,?,?,?)',
                $vals,
            );
        }
        return ['id' => $id, 'message' => 'Worked example saved.'];
    }
    private static function saveSample(array $d): array {
        $mid = ident($d['method_id'] ?? 0);
        self::method($mid);
        $id = empty($d['sample_id']) ? null : ident($d['sample_id']);
        if ($id) {
            self::owned('code_samples', 'sample_id', $id, $mid);
        }
        $lang = $d['language'] ?? '';
        if (!in_array($lang, ['Python', 'C'], true)) {
            throw new HttpError(422, 'Choose Python or C.');
        }
        $vals = [
            $mid,
            $lang,
            self::text($d, 'title', 200),
            self::text($d, 'code', 32000),
            self::text($d, 'description', 3000, false),
        ];
        if ($id) {
            write_sql('UPDATE code_samples SET method_id=?,language=?,title=?,code=?,description=? WHERE sample_id=?', [
                ...$vals,
                $id,
            ]);
        } else {
            $id = write_sql(
                'INSERT INTO code_samples (method_id,language,title,code,description) VALUES (?,?,?,?,?)',
                $vals,
            );
        }
        return ['id' => $id, 'message' => 'Code sample saved.'];
    }
    private static function saveProblem(array $d): array {
        $mid = ident($d['method_id'] ?? 0);
        $m = self::method($mid);
        $kind = $d['kind'] ?? '';
        if (!in_array($kind, ['iteration', 'code'], true)) {
            throw new HttpError(422, 'Choose an exercise type.');
        }
        MethodRegistry::requireCapability($m['engine_key'], $kind);
        $q = self::taskInput($d, $m, $kind === 'iteration' ? 10 : 200);
        $r = MethodRegistry::solve($q);
        if (!$r['rows'] || $r['status'] === 'failed' || ($kind === 'code' && $r['status'] !== 'converged')) {
            throw new HttpError(422, 'Invalid reference calculation: ' . $r['message']);
        }
        $title = self::text($d, 'title', 200);
        $description = self::text($d, 'description', 6000);
        $abs = $d['grading_abs_tolerance'] ?? 0.0001;
        $rel = $d['grading_rel_tolerance'] ?? 0.00001;
        foreach ([$abs, $rel] as $tol) {
            if (!is_numeric($tol) || !is_finite((float) $tol) || (float) $tol < 0 || (float) $tol > 0.1) {
                throw new HttpError(422, 'Grading tolerances must be between 0 and 0.1.');
            }
        }
        $table = $kind === 'iteration' ? 'iteration_problems' : 'code_problems';
        $pk = $kind === 'iteration' ? 'problem_id' : 'code_problem_id';
        if (!empty($d['id'])) {
            $old = self::owned($table, $pk, ident($d['id']), $mid);
            if ($kind === 'iteration' && $old['problem_type'] !== 'PREBUILT') {
                throw new HttpError(403, 'Student custom problems cannot be edited here.');
            }
            write_sql("UPDATE $table SET is_active=0 WHERE $pk=?", [$old[$pk]]);
        }
        if ($kind === 'iteration') {
            $id = write_sql(
                'INSERT INTO iteration_problems (method_id,title,question,input_data,grading_abs_tolerance,grading_rel_tolerance) VALUES (?,?,?,?,?,?)',
                [$mid, $title, $description, j($q), $abs, $rel],
            );
        } else {
            $cases = $d['test_inputs'] ?? [$q];
            if (!is_array($cases) || !$cases || count($cases) > 3) {
                throw new HttpError(422, 'Use one to three test cases.');
            }
            $prepared = [];
            foreach ($cases as $c) {
                if (!is_array($c)) {
                    throw new HttpError(422, 'Invalid test case.');
                }
                $c['method'] = $m['engine_key'];
                if (MethodRegistry::isRoot($c['method'])) {
                    $c['equation'] = $q['equation'];
                    if ($c['method'] === 'newton') {
                        $c['derivative'] = $q['derivative'];
                    }
                } else {
                    $c += $q;
                }
                $case = MethodRegistry::solve($c);
                if ($case['status'] !== 'converged') {
                    throw new HttpError(422, 'Every coding test case must converge.');
                }
                $prepared[] = ['input' => $case['input']];
            }
            // Optional: the order in which values are sent to the student's program.
            $template = CodeSamples::validateTemplate((string) ($d['stdin_template'] ?? ''), $prepared[0]['input']);
            $id = write_sql(
                'INSERT INTO code_problems (method_id,title,description,input_data,test_cases,grading_abs_tolerance,grading_rel_tolerance,stdin_template) VALUES (?,?,?,?,?,?,?,?)',
                [$mid, $title, $description, j($q), j($prepared), $abs, $rel, $template === '' ? null : $template],
            );
        }
        return ['id' => $id, 'message' => 'Exercise saved. Existing submissions keep the previous revision.'];
    }
    private static function archive(array $d): array {
        $map = [
            'question' => ['practice_questions', 'question_id', true],
            'iteration' => ['iteration_problems', 'problem_id', true],
            'code' => ['code_problems', 'code_problem_id', true],
            'example' => ['solved_examples', 'example_id', false],
            'sample' => ['code_samples', 'sample_id', false],
        ];
        $kind = $d['kind'] ?? '';
        if (!is_string($kind) || !isset($map[$kind])) {
            throw new HttpError(422, 'Invalid content type.');
        }
        [$table, $pk, $soft] = $map[$kind];
        $mid = ident($d['method_id'] ?? 0);
        $id = ident($d['id'] ?? 0);
        $r = self::owned($table, $pk, $id, $mid);
        if ($kind === 'iteration' && $r['problem_type'] !== 'PREBUILT') {
            throw new HttpError(403, 'Student custom problems cannot be removed here.');
        }
        if ($soft) {
            $active = ($d['restore'] ?? false) === true ? 1 : 0;
            write_sql("UPDATE $table SET is_active=? WHERE $pk=?", [$active, $id]);
        } else {
            if (($d['restore'] ?? false) === true) {
                throw new HttpError(422, 'This content cannot be restored.');
            }
            write_sql("DELETE FROM $table WHERE $pk=?", [$id]);
        }
        return ['message' => $soft ? 'Exercise visibility updated; history preserved.' : 'Learning content removed.'];
    }
}
