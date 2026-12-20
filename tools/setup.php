<?php
// Command-line only; the database and configuration are outside the public root.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}
require __DIR__ . '/../backend/bootstrap.php';
require __DIR__ . '/../backend/lib/CodeSamples.php';
require __DIR__ . '/../backend/lib/Migrations.php';
require __DIR__ . '/../backend/lib/Catalogue.php';
try {
    foreach (['mysqli', 'mbstring', 'curl'] as $ext) {
        if (!extension_loaded($ext)) {
            throw new RuntimeException("Enable the $ext extension in php.ini.");
        }
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', config('db_name'))) {
        throw new RuntimeException('Database name must contain letters, numbers or underscores.');
    }
    $c = new mysqli(config('db_host'), config('db_user'), config('db_password'), '', (int) config('db_port'));
    $schema = file_get_contents(APP_ROOT . '/database/abnexus.sql');
    $schema = str_replace(
        ['CREATE DATABASE IF NOT EXISTS abnexus', 'USE abnexus;'],
        ['CREATE DATABASE IF NOT EXISTS `' . config('db_name') . '`', 'USE `' . config('db_name') . '`;'],
        $schema,
    );
    $c->multi_query($schema);
    do {
        if ($res = $c->store_result()) {
            $res->free();
        }
    } while ($c->more_results() && $c->next_result());
    $c->close();
    Migrations::run();
    $seeded = one('SELECT version FROM schema_migrations WHERE version=?', ['1.1-content-seeded']);
    $content = json_decode(file_get_contents(APP_ROOT . '/database/content.json'), true, 512, JSON_THROW_ON_ERROR);
    db()->begin_transaction();
    foreach ($seeded ? [] : $content['methods'] as $m) {
        $existing = one(
            'SELECT method_id FROM methods WHERE seed_key=? OR (seed_key IS NULL AND name=?) ORDER BY method_id LIMIT 1',
            [$m['key'], $m['name']],
        );
        if (!$existing) {
            $mid = write_sql(
                'INSERT INTO methods (name,category,theory,algorithm,applications,stepwise_explanation,formula,convergence,engine_key,seed_key,status,is_featured,formula_tex,lesson_input) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $m['name'],
                    'Root Finding',
                    $m['theory'],
                    j($m['algorithm']),
                    j($m['applications']),
                    $m['stepwise_explanation'],
                    $m['formula'],
                    $m['convergence'],
                    $m['key'],
                    $m['key'],
                    'PUBLISHED',
                    1,
                    $m['formula_tex'],
                    j(
                        Numerics::normalize([
                            'method' => $m['key'],
                            'equation' => 'x^3-x-2',
                            'a' => 1,
                            'b' => 2,
                            'x0' => 1.5,
                            'derivative' => '3*x^2-1',
                        ]),
                    ),
                ],
            );
        } else {
            $mid = (int) $existing['method_id'];
        }
        foreach ($m['questions'] as $q) {
            if (
                !one('SELECT question_id FROM practice_questions WHERE method_id=? AND question=?', [
                    $mid,
                    $q['question'],
                ])
            ) {
                write_sql(
                    'INSERT INTO practice_questions (method_id,question,option_a,option_b,option_c,option_d,correct_answer,explanation) VALUES (?,?,?,?,?,?,?,?)',
                    [$mid, $q['question'], ...$q['options'], $q['answer'], $q['explanation']],
                );
            }
        }
        $examples = [
            ['Cubic balance', 'x^3-x-2', 1, 2, 1.5, '3*x^2-1'],
            ['Square root of two', 'x^2-2', 1, 2, 1.5, '2*x'],
            ['Cosine intersection', 'cos(x)-x', 0, 1, 0.5, '-sin(x)-1'],
        ];
        foreach ($examples as [$title, $eq, $a, $b, $x0, $df]) {
            $q = Numerics::normalize([
                'method' => $m['key'],
                'equation' => $eq,
                'a' => $a,
                'b' => $b,
                'x0' => $x0,
                'derivative' => $df,
                'tolerance' => 1e-6,
                'max_iterations' => 100,
            ]);
            $r = Numerics::solve($q);
            if ($r['status'] !== 'converged') {
                throw new RuntimeException('Example did not converge: ' . $title);
            }
            if (!one('SELECT example_id FROM solved_examples WHERE method_id=? AND title=?', [$mid, $title])) {
                write_sql(
                    'INSERT INTO solved_examples (method_id,title,equation,description,iteration_table,graph_data) VALUES (?,?,?,?,?,?)',
                    [
                        $mid,
                        $title,
                        $eq,
                        'Follow the complete table. Root ≈ ' . sprintf('%.9g', $r['root']) . '.',
                        j($r),
                        j(['root' => $r['root']]),
                    ],
                );
            }
            $pq = $q;
            $pq['max_iterations'] = 5;
            if (
                !one(
                    "SELECT problem_id FROM iteration_problems WHERE method_id=? AND title=? AND problem_type='PREBUILT'",
                    [$mid, $title],
                )
            ) {
                write_sql(
                    'INSERT INTO iteration_problems (method_id,title,question,input_data,grading_abs_tolerance,grading_rel_tolerance) VALUES (?,?,?,?,?,?)',
                    [
                        $mid,
                        $title,
                        'Fill the first five iterations (or fewer if the method converges earlier).',
                        j($pq),
                        0.0001,
                        0.00001,
                    ],
                );
            }
            $q2 = $q;
            $q2['tolerance'] = 1e-8;
            if (!one('SELECT code_problem_id FROM code_problems WHERE method_id=? AND title=?', [$mid, $title])) {
                write_sql(
                    'INSERT INTO code_problems (method_id,title,description,input_data,test_cases,grading_abs_tolerance,grading_rel_tolerance) VALUES (?,?,?,?,?,?,?)',
                    [
                        $mid,
                        $title,
                        'Implement ' .
                        $m['name'] .
                        ' for ' .
                        $eq .
                        '. Read the supplied values from standard input and print the final root on its own last line. Two tolerance cases are checked.',
                        j($q),
                        j([['input' => $q], ['input' => $q2]]),
                        1e-6,
                        1e-6,
                    ],
                );
            }
            if ($title === 'Cubic balance') {
                foreach (['Python', 'C'] as $lang) {
                    if (
                        !one('SELECT sample_id FROM code_samples WHERE method_id=? AND language=? AND title=?', [
                            $mid,
                            $lang,
                            $title,
                        ])
                    ) {
                        write_sql(
                            'INSERT INTO code_samples (method_id,language,title,code,description) VALUES (?,?,?,?,?)',
                            [
                                $mid,
                                $lang,
                                $title,
                                CodeSamples::generate($q, $lang),
                                'Reads initial values, tolerance and iteration limit from standard input.',
                            ],
                        );
                    }
                };
            }
        }
        $fields = [
            'equation' => ['Equation', 'FUNCTION', 'x^3-x-2'],
            'tolerance' => ['Tolerance', 'NUMBER', 1e-6],
            'max_iterations' => ['Iteration limit', 'INTEGER', 100],
        ];
        $fields +=
            $m['key'] === 'newton'
                ? ['x0' => ['Initial guess', 'NUMBER', 1.5], 'derivative' => ['Derivative (optional)', 'FUNCTION', '']]
                : ['a' => ['Lower endpoint', 'NUMBER', 1], 'b' => ['Upper endpoint', 'NUMBER', 2]];
        $i = 0;
        foreach ($fields as $k => [$label, $type, $default]) {
            write_sql(
                'INSERT IGNORE INTO method_inputs (method_id,input_key,label,data_type,is_required,default_value,display_order) VALUES (?,?,?,?,?,?,?)',
                [$mid, $k, $label, $type, (int) ($k !== 'derivative'), j($default), ++$i],
            );
        }
    }
    write_sql('INSERT IGNORE INTO schema_migrations (version) VALUES (?)', ['1.1-content-seeded']);
    db()->commit();
    $added = Catalogue::seed();
    $path = APP_ROOT . '/backend/config/local.php';
    $local = is_file($path) ? require $path : [];
    if (empty($local['secret'])) {
        $local['secret'] = bin2hex(random_bytes(32));
    }
    if (empty($local['runner_token'])) {
        $local['runner_token'] = bin2hex(random_bytes(32));
    }
    if (
        file_put_contents(
            $path,
            "<?php\n// Private installation settings. Never put this file in public/.\nreturn " .
                var_export($local, true) .
                ";\n",
        ) === false
    ) {
        throw new RuntimeException('Cannot write local.php. Check folder permissions.');
    }
    @chmod($path, 0600);
    if (file_put_contents(APP_ROOT . '/runner/.env', 'RUNNER_TOKEN=' . $local['runner_token'] . "\n") === false) {
        throw new RuntimeException('Cannot write runner/.env.');
    }
    @chmod(APP_ROOT . '/runner/.env', 0600);
    echo "ABnexus setup complete. Existing accounts and attempts were preserved.\nLessons are up to date" .
        ($added ? ' (added: ' . implode(', ', $added) . ')' : '') .
        ". Admin edits are preserved.\nNext: create an admin with ADMIN_SETUP.cmd; start the Docker runner (runner/README.md), then open http://localhost/ABnexus/\n";
} catch (Throwable $e) {
    fwrite(
        STDERR,
        'Setup failed: ' .
            $e->getMessage() .
            "\nCheck backend/config/local.php and confirm MySQL is running in XAMPP.\n",
    );
    exit(1);
}
