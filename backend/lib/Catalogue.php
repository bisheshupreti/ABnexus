<?php
declare(strict_types=1);

require_once __DIR__ . '/CodeSamples.php';

/**
 * Adds the lessons shipped in database/content/*.json to the catalogue.
 *
 * Each method is added once, the first time setup sees it. After that the administrator owns the
 * content: edits, archived items and deletions are never overwritten or restored by a later run.
 */
final class Catalogue
{
    private const DATA_TYPES = ['number' => 'NUMBER', 'text' => 'TEXT', 'textarea' => 'MATRIX', 'select' => 'TEXT'];

    /** @return string[] names of the methods added by this run */
    public static function seed(): array
    {
        $added = [];
        $files = glob(APP_ROOT . '/database/content/*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            $content = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            foreach ($content['methods'] as $m) {
                $flag = '1.3-seed-' . $m['key'];
                if (one('SELECT version FROM schema_migrations WHERE version=?', [$flag]))
                    continue;
                db()->begin_transaction();
                try {
                    self::addMethod($m);
                    write_sql('INSERT IGNORE INTO schema_migrations (version) VALUES (?)', [$flag]);
                    db()->commit();
                } catch (Throwable $e) {
                    db()->rollback();
                    throw new RuntimeException($m['name'] . ': ' . $e->getMessage(), 0, $e);
                }
                $added[] = $m['name'];
            }
        }
        return $added;
    }

    private static function addMethod(array $m): void
    {
        $key = $m['key'];
        if (!MethodRegistry::has($key) || MethodRegistry::isRoot($key))
            throw new RuntimeException('Engine is not installed.');
        $engine = MethodRegistry::definitions()[$key];
        $lesson = MethodRegistry::normalize(['method' => $key] + $m['lesson_input']);
        $existing = one('SELECT method_id FROM methods WHERE seed_key=? OR (seed_key IS NULL AND name=?) ORDER BY method_id LIMIT 1', [$key, $m['name']]);
        $mid = $existing ? (int) $existing['method_id'] : write_sql(
            'INSERT INTO methods (name,category,theory,algorithm,applications,stepwise_explanation,formula,convergence,engine_key,seed_key,status,is_featured,formula_tex,lesson_input,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$m['name'], $m['category'], $m['theory'], j($m['algorithm']), j($m['applications']), $m['stepwise_explanation'], $m['formula'], $m['convergence'], $key, $key, 'PUBLISHED', 1, $m['formula_tex'], j($lesson), $m['sort_order']]
        );
        foreach ($m['questions'] as $q)
            if (!one('SELECT question_id FROM practice_questions WHERE method_id=? AND question=?', [$mid, $q['question']]))
                write_sql('INSERT INTO practice_questions (method_id,question,option_a,option_b,option_c,option_d,correct_answer,explanation) VALUES (?,?,?,?,?,?,?,?)', [$mid, $q['question'], ...$q['options'], $q['answer'], $q['explanation']]);
        foreach ($m['examples'] as $i => $example) {
            $q = MethodRegistry::normalize(['method' => $key] + $example['input']);
            $r = MethodRegistry::solve($q);
            if ($r['status'] !== 'converged')
                throw new RuntimeException('Example did not complete: ' . $example['title'] . ' (' . $r['message'] . ')');
            if (!one('SELECT example_id FROM solved_examples WHERE method_id=? AND title=?', [$mid, $example['title']]))
                write_sql('INSERT INTO solved_examples (method_id,title,equation,description,iteration_table,graph_data) VALUES (?,?,?,?,?,?)', [$mid, $example['title'], MethodRegistry::describe($q), $example['description'], j($r), j(['answer' => $r['answer']])]);
            if ($i === 0)
                foreach (['Python', 'C'] as $lang)
                    if (!one('SELECT sample_id FROM code_samples WHERE method_id=? AND language=? AND title=?', [$mid, $lang, $example['title']]))
                        write_sql('INSERT INTO code_samples (method_id,language,title,code,description) VALUES (?,?,?,?,?)', [$mid, $lang, $example['title'], CodeSamples::generate($q, $lang), 'Reads its input from standard input: ' . $engine['stdin_help'] . '.']);
        }
        foreach ($m['exercises'] as $exercise) {
            $q = MethodRegistry::normalize(['method' => $key] + $exercise['input']);
            if (isset($q['max_iterations']))
                $q['max_iterations'] = min(5, $q['max_iterations']);
            if (!one("SELECT problem_id FROM iteration_problems WHERE method_id=? AND title=? AND problem_type='PREBUILT'", [$mid, $exercise['title']]))
                write_sql('INSERT INTO iteration_problems (method_id,title,question,input_data,grading_abs_tolerance,grading_rel_tolerance) VALUES (?,?,?,?,?,?)', [$mid, $exercise['title'], $exercise['question'], j($q), 0.0001, 0.00001]);
        }
        foreach ($m['code_problems'] as $problem) {
            $q = MethodRegistry::normalize(['method' => $key] + $problem['input']);
            $cases = array_map(static fn($c) => ['input' => MethodRegistry::normalize(['method' => $key] + $c)], $problem['tests'] ?? [$problem['input']]);
            foreach ($cases as $case)
                if (MethodRegistry::solve($case['input'])['status'] !== 'converged')
                    throw new RuntimeException('Code problem does not converge: ' . $problem['title']);
            if (!one('SELECT code_problem_id FROM code_problems WHERE method_id=? AND title=?', [$mid, $problem['title']]))
                write_sql('INSERT INTO code_problems (method_id,title,description,input_data,test_cases,grading_abs_tolerance,grading_rel_tolerance,stdin_template) VALUES (?,?,?,?,?,?,?,?)', [$mid, $problem['title'], $problem['description'], j($q), j($cases), 0.00001, 0.00001, $problem['stdin_template'] ?? null]);
        }
        $order = 0;
        foreach ($engine['fields'] as $f)
            write_sql('INSERT IGNORE INTO method_inputs (method_id,input_key,label,data_type,is_required,default_value,display_order) VALUES (?,?,?,?,?,?,?)', [$mid, $f['key'], $f['label'], $f['data_type'] ?? ($f['type'] === 'number' && ($f['integer'] ?? false) ? 'INTEGER' : self::DATA_TYPES[$f['type']]), (int) ($f['required'] ?? true), j($engine['defaults'][$f['key']] ?? null), ++$order]);
    }
}
