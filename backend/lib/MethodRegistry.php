<?php
declare(strict_types=1);

require_once __DIR__ . '/Numerics.php';
require_once __DIR__ . '/Engine.php';

/**
 * Knows every installed calculation engine.
 *
 * Bisection, False Position and Newton–Raphson are computed by Numerics and keep their original
 * result format. Every other engine is registered in backend/methods/registry.php.
 */
final class MethodRegistry
{
    /** Definition entries that run on the server only and are never sent to the browser. */
    private const SERVER_ONLY = ['normalize', 'solve', 'describe', 'stdin', 'code'];

    private static function installed(): array
    {
        static $all;
        if ($all !== null)
            return $all;
        $all = [];
        foreach (['bisection' => 'Bisection', 'newton' => 'Newton–Raphson', 'false_position' => 'False Position'] as $key => $name)
            $all[$key] = [
                'name' => $name,
                'family' => 'Root Finding',
                'presentation' => 'root',
                'capabilities' => ['solver' => true, 'iteration' => true, 'code' => true],
                'defaults' => ['equation' => 'x^3-x-2', 'a' => 1, 'b' => 2, 'x0' => 1.5, 'derivative' => '', 'tolerance' => 1e-6, 'max_iterations' => 100],
                'fields' => [],
                'stdin_help' => $key === 'newton' ? 'x0 tolerance max_iterations' : 'a b tolerance max_iterations',
            ];
        foreach (require __DIR__ . '/../methods/registry.php' as $key => $definition) {
            if (!preg_match('/^[a-z][a-z0-9_]{0,49}$/D', $key) || isset($all[$key]))
                throw new LogicException('Invalid or duplicate method engine key.');
            foreach (['normalize', 'solve'] as $fn)
                if (!is_callable($definition[$fn] ?? null))
                    throw new LogicException('Missing engine callback: ' . $fn);
            $all[$key] = $definition;
        }
        return $all;
    }

    public static function definitions(): array
    {
        $result = [];
        foreach (self::installed() as $key => $d)
            $result[$key] = array_diff_key($d, array_flip(self::SERVER_ONLY));
        return $result;
    }

    public static function has(?string $key): bool
    {
        return $key !== null && isset(self::installed()[$key]);
    }

    public static function isRoot(string $key): bool
    {
        return isset(Numerics::COLUMNS[$key]);
    }

    public static function supports(?string $key, string $capability): bool
    {
        return (self::installed()[$key ?? '']['capabilities'][$capability] ?? false) === true;
    }

    public static function requireCapability(?string $key, string $capability): void
    {
        if (!self::supports($key, $capability))
            throw new InvalidArgumentException('This method does not offer ' . $capability . ' activities.');
    }

    public static function normalize(array $raw): array
    {
        $key = $raw['method'] ?? null;
        if (!is_string($key) || !self::has($key))
            throw new InvalidArgumentException('Unknown calculation engine.');
        if (self::isRoot($key))
            return Numerics::normalize($raw);
        $q = (self::installed()[$key]['normalize'])($raw);
        $q['method'] = $key;
        return $q;
    }

    public static function solve(array $raw): array
    {
        $q = self::normalize($raw);
        $key = $q['method'];
        if (self::isRoot($key)) {
            $r = Numerics::solve($q);
            return $r + ['schema_version' => 1, 'presentation' => 'root', 'answer' => $r['root'] === null ? [] : [$r['root']]];
        }
        $r = (self::installed()[$key]['solve'])($q);
        if (!is_array($r) || !in_array($r['status'] ?? '', ['converged', 'max_iterations', 'failed'], true))
            throw new LogicException('Engine returned an invalid status.');
        $r['method'] = $key;
        $r['input'] = $q;
        $r['schema_version'] = 1;
        $r['presentation'] = 'blocks';
        $r += ['message' => 'Calculation completed.', 'root' => null, 'residual' => null, 'iterations' => 0, 'rows' => [], 'columns' => [], 'blocks' => [], 'data' => [], 'answer' => []];
        if (!is_array($r['blocks']) || count($r['blocks']) > 30 || !is_array($r['rows']) || count($r['rows']) > 500)
            throw new LogicException('Engine result exceeds display limits.');
        // JSON encoding rejects NaN/INF before they can enter history or reach a browser.
        if (strlen(json_encode($r, JSON_THROW_ON_ERROR)) > 1000000)
            throw new LogicException('Engine result is too large.');
        return $r;
    }

    /** One line that names a problem, used for titles in practice lists and history. */
    public static function describe(array $q): string
    {
        $key = $q['method'];
        return self::isRoot($key) ? (string) $q['equation'] : (self::installed()[$key]['describe'])($q);
    }

    /** Text sent to a student's program on standard input; null for the original root methods. */
    public static function stdin(array $q): ?string
    {
        $hook = self::installed()[$q['method']]['stdin'] ?? null;
        return $hook ? $hook($q) : null;
    }

    public static function code(array $q, string $language): ?string
    {
        $hook = self::installed()[$q['method']]['code'] ?? null;
        return $hook ? $hook($q, $language) : null;
    }

    public static function milestones(?string $key): array
    {
        $flags = ['learn_completed', 'practice_completed'];
        if (self::supports($key, 'solver'))
            $flags[] = 'solver_used';
        if (self::supports($key, 'code'))
            $flags[] = 'code_submitted';
        return $flags;
    }
}
