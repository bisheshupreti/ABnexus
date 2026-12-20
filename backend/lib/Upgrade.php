<?php
/**
 * Small, automatic, idempotent upgrades applied the first time the app talks to the database.
 * Safe to run any number of times; each step is recorded in schema_migrations.
 *
 * 1.2-stdin-template  adds code_problems.stdin_template (the order of values sent to a student's program).
 * 1.2-heun-custom-input  adds one ready-made Modified Euler problem that reads "x0 y0 h x".
 */
final class Upgrade {
    private static bool $done = false;

    public static function run(): void {
        if (self::$done) {
            return;
        }
        self::$done = true; // set first: the queries below call db() again
        try {
            if (!self::tableExists('code_problems')) {
                return; // fresh database; tools/setup.php creates everything including the column
            }
            db()->query(
                'CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(80) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB',
            );
            if (!one('SELECT version FROM schema_migrations WHERE version=?', ['1.2-stdin-template'])) {
                $has = one(
                    'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?',
                    [config('db_name'), 'code_problems', 'stdin_template'],
                );
                if (!$has) {
                    db()->query('ALTER TABLE code_problems ADD COLUMN stdin_template VARCHAR(255) NULL DEFAULT NULL AFTER language');
                }
                write_sql('INSERT IGNORE INTO schema_migrations (version) VALUES (?)', ['1.2-stdin-template']);
            }
            if (!one('SELECT version FROM schema_migrations WHERE version=?', ['1.2-heun-custom-input'])) {
                // Only marked as done once the Heun method exists, so a fresh install gets it on a later request.
                if (self::seedModifiedEuler()) {
                    write_sql('INSERT IGNORE INTO schema_migrations (version) VALUES (?)', ['1.2-heun-custom-input']);
                }
            }
        } catch (Throwable $e) {
            error_log('ABnexus upgrade: ' . $e->getMessage());
        }
    }

    private static function tableExists(string $table): bool {
        return (bool) one('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [
            config('db_name'),
            $table,
        ]);
    }

    private static function seedModifiedEuler(): bool {
        $title = 'Modified Euler (read x0 y0 h x)';
        $m = one("SELECT method_id,engine_key FROM methods WHERE engine_key='heun' ORDER BY method_id LIMIT 1");
        if (!$m) {
            return false;
        }
        if (one('SELECT code_problem_id FROM code_problems WHERE method_id=? AND title=?', [$m['method_id'], $title])) {
            return true;
        }
        $inputs = [
            ['f' => 'x^2+y^2', 'x0' => 0, 'y0' => 1, 'xn' => 0.5, 'n' => 5, 'exact' => ''],
            ['f' => 'x^2+y^2', 'x0' => 0, 'y0' => 0.5, 'xn' => 1, 'n' => 10, 'exact' => ''],
        ];
        $cases = [];
        foreach ($inputs as $in) {
            $q = MethodRegistry::normalize(['method' => 'heun'] + $in);
            if (MethodRegistry::solve($q)['status'] !== 'converged') {
                throw new RuntimeException('Modified Euler seed case did not converge.');
            }
            $cases[] = ['input' => $q];
        }
        write_sql(
            'INSERT INTO code_problems (method_id,title,description,input_data,test_cases,grading_abs_tolerance,grading_rel_tolerance,stdin_template) VALUES (?,?,?,?,?,?,?,?)',
            [
                $m['method_id'],
                $title,
                'Solve \\(\\dfrac{dy}{dx}=x^2+y^2\\) with the Modified Euler (Heun) method. Read the initial \\(x\\), the initial \\(y\\), the step size \\(h\\) and the value of \\(x\\) at which \\(y\\) is wanted, in that order. Print \\(y\\) at that \\(x\\); the last number you print is checked (4 decimal places are enough).',
                j($cases[0]['input']),
                j($cases),
                0.0001,
                0.00001,
                '{x0} {y0} {h} {xn}',
            ],
        );
        return true;
    }
}
