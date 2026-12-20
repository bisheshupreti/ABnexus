<?php
/** Idempotent MariaDB upgrades; do not remove or renumber applied migrations. */
final class Migrations {
    public static function run(): void {
        db()->query(
            'CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(80) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB',
        );
        if (one('SELECT version FROM schema_migrations WHERE version=?', ['1.1-admin-catalogue'])) {
            return;
        }
        $columns = [
            'users' => [
                'role' => "ENUM('STUDENT','ADMIN') NOT NULL DEFAULT 'STUDENT'",
                'decimal_places' => 'TINYINT UNSIGNED NOT NULL DEFAULT 6',
            ],
            'methods' => [
                'engine_key' => 'VARCHAR(50) NULL',
                'seed_key' => 'VARCHAR(50) NULL',
                'status' => "ENUM('DRAFT','PUBLISHED','ARCHIVED') NOT NULL DEFAULT 'PUBLISHED'",
                'sort_order' => 'INT NOT NULL DEFAULT 0',
                'is_featured' => 'BOOLEAN NOT NULL DEFAULT 0',
                'formula_tex' => 'TEXT NULL',
                'lesson_input' => 'JSON NULL',
            ],
        ];
        foreach ($columns as $table => $cols) {
            foreach ($cols as $col => $type) {
                $exists = one(
                    'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME=?',
                    [config('db_name'), $table, $col],
                );
                if (!$exists) {
                    db()->query("ALTER TABLE `$table` ADD COLUMN `$col` $type");
                }
            };
        }
        $lessons = json_decode(file_get_contents(APP_ROOT . '/database/content.json'), true)['methods'];
        foreach (
            ['Bisection' => 'bisection', 'Newton-Raphson' => 'newton', 'False Position' => 'false_position']
            as $name => $key
        ) {
            $m = one('SELECT method_id,theory,convergence FROM methods WHERE name=?', [$name]);
            if (!$m) {
                continue;
            }
            $tex = [
                'bisection' => 'x_n=\\frac{a_n+b_n}{2}',
                'newton' => "x_{n+1}=x_n-\\frac{f(x_n)}{f'(x_n)}",
                'false_position' => 'x_n=a_n-\\frac{f(a_n)(b_n-a_n)}{f(b_n)-f(a_n)}',
            ][$key];
            $q = Numerics::normalize([
                'method' => $key,
                'equation' => 'x^3-x-2',
                'a' => 1,
                'b' => 2,
                'x0' => 1.5,
                'derivative' => '3*x^2-1',
            ]);
            write_sql(
                'UPDATE methods SET engine_key=?,seed_key=?,is_featured=1,formula_tex=?,lesson_input=? WHERE method_id=?',
                [$key, $key, $tex, j($q), $m['method_id']],
            );
            foreach ($lessons as $lesson) {
                if ($lesson['key'] === $key) {
                    write_sql('UPDATE methods SET algorithm=?,stepwise_explanation=? WHERE method_id=?', [
                        j($lesson['algorithm']),
                        $lesson['stepwise_explanation'],
                        $m['method_id'],
                    ]);
                }
            }
            // Format known original mathematical phrases without replacing edited prose or answer keys.
            write_sql('UPDATE methods SET theory=?,convergence=? WHERE method_id=?', [
                self::textbook($m['theory']),
                self::textbook($m['convergence']),
                $m['method_id'],
            ]);
            foreach (
                rows(
                    'SELECT question_id,option_a,option_b,option_c,option_d,explanation FROM practice_questions WHERE method_id=?',
                    [$m['method_id']],
                )
                as $question
            ) {
                $values = [];
                foreach (['option_a', 'option_b', 'option_c', 'option_d', 'explanation'] as $field) {
                    $values[] = self::textbook($question[$field]);
                }
                $values[] = $question['question_id'];
                write_sql(
                    'UPDATE practice_questions SET option_a=?,option_b=?,option_c=?,option_d=?,explanation=? WHERE question_id=?',
                    $values,
                );
            }
        }
        write_sql('INSERT IGNORE INTO schema_migrations (version) VALUES (?)', ['1.1-admin-catalogue']);
    }
    private static function textbook(?string $text): ?string {
        if ($text === null) {
            return null;
        }
        return strtr($text, [
            '1/x' => '\\(\\frac{1}{x}\\)',
            '(b₀ − a₀)/2ⁿ' => '\\(\\frac{b_0-a_0}{2^n}\\)',
            '2 + (6 − 2)/2 = 4' => '\\(2+\\frac{6-2}{2}=4\\)',
            '1/2⁴ = 1/16' => '\\(\\frac{1}{2^4}=\\frac{1}{16}\\)',
            'L/2ⁿ⁻¹' => '\\(\\frac{L}{2^{n-1}}\\)',
            'L/2ⁿ' => '\\(\\frac{L}{2^n}\\)',
            'L/n' => '\\(\\frac{L}{n}\\)',
            'nL/2' => '\\(\\frac{nL}{2}\\)',
            '1/4' => '\\(\\frac{1}{4}\\)',
            '1/8' => '\\(\\frac{1}{8}\\)',
            '1/16' => '\\(\\frac{1}{16}\\)',
            '1/32' => '\\(\\frac{1}{32}\\)',
            'xₙ₊₁ = xₙ − f(xₙ)/f′(xₙ)' => "\\(x_{n+1}=x_n-\\frac{f(x_n)}{f'(x_n)}\\)",
            'x − f(x)/f′(x)' => "\\(x-\\frac{f(x)}{f'(x)}\\)",
            '(a+b)/2' => '\\(\\frac{a+b}{2}\\)',
            'f(x)/x' => '\\(\\frac{f(x)}{x}\\)',
            'x₁ = 1 − (−1)/2 = 1.5' => '\\(x_1=1-\\frac{-1}{2}=1.5\\)',
        ]);
    }
}
