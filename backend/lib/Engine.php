<?php
declare(strict_types=1);

require_once __DIR__ . '/Matrix.php';
require_once __DIR__ . '/Blocks.php';
require_once __DIR__ . '/Expression.php';
require_once __DIR__ . '/Polynomial.php';

/**
 * Base class for every calculation engine that is not one of the three original root-finding methods.
 *
 * An engine declares its form fields once; validation, the registry entry, the code-lab input format
 * and the sample programs all follow from that declaration. Subclasses supply the mathematics.
 *
 * solve() returns: status, message, blocks and data, plus
 *   answer         list of numbers a student's program must print on its last output line
 *   rows/columns   an optional numeric table (each row has an integer n) used by iteration practice
 *   column_labels  optional TeX labels for those columns
 */
abstract class Engine
{
    abstract public function key(): string;
    abstract public function name(): string;
    abstract public function family(): string;
    abstract public function fields(): array;
    abstract public function defaults(): array;
    abstract public function solve(array $q): array;
    abstract public function describe(array $q): string;
    abstract public function stdin(array $q): string;
    abstract protected function python(array $q): string;
    abstract protected function c(array $q): string;

    public function stdinHelp(): string
    {
        return '';
    }

    public function capabilities(): array
    {
        return ['solver' => true, 'iteration' => true, 'code' => true];
    }

    /** Extra validation after each field has passed its own checks. Return the (possibly adjusted) input. */
    protected function check(array $q): array
    {
        return $q;
    }

    public function code(array $q, string $language): string
    {
        return $language === 'C' ? $this->c($q) : $this->python($q);
    }

    public function normalize(array $raw): array
    {
        $q = [];
        foreach ($this->fields() as $f) {
            $v = $raw[$f['key']] ?? $this->defaults()[$f['key']] ?? null;
            $q[$f['key']] = match ($f['type']) {
                'number' => self::number($f, $v),
                'select' => self::choice($f, $v),
                default => self::text($f, $v),
            };
        }
        return $this->check($q);
    }

    /** The registry entry: plain data for the browser plus the callables used on the server. */
    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'family' => $this->family(),
            'presentation' => 'blocks',
            'capabilities' => $this->capabilities(),
            'defaults' => $this->defaults(),
            'fields' => $this->fields(),
            'stdin_help' => $this->stdinHelp(),
            'normalize' => fn(array $raw): array => $this->normalize($raw),
            'solve' => fn(array $q): array => $this->solve($q),
            'describe' => fn(array $q): string => $this->describe($q),
            'stdin' => fn(array $q): string => $this->stdin($q),
            'code' => fn(array $q, string $language): string => $this->code($q, $language),
        ];
    }

    protected function failure(string $message, array $blocks = []): array
    {
        return ['status' => 'failed', 'message' => $message, 'blocks' => $blocks, 'answer' => []];
    }

    protected static function numberField(string $key, string $label, array $extra = []): array
    {
        return $extra + ['key' => $key, 'label' => $label, 'type' => 'number', 'required' => true, 'step' => 'any', 'min' => -1e8, 'max' => 1e8];
    }

    protected static function textField(string $key, string $label, string $help = '', string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'required' => true] + ($help !== '' ? ['help' => $help] : []);
    }

    protected static function toleranceField(): array
    {
        return self::numberField('tolerance', 'Stopping tolerance', ['min' => 1e-12, 'max' => 0.1, 'help' => 'Iteration stops when the change between estimates is below this size.']);
    }

    protected static function limitField(): array
    {
        return self::numberField('max_iterations', 'Iteration limit', ['min' => 1, 'max' => 200, 'step' => 1, 'integer' => true]);
    }

    private static function number(array $f, mixed $v): int|float
    {
        if (is_bool($v) || !is_scalar($v) || !is_numeric($v) || !is_finite((float) $v))
            throw new InvalidArgumentException('Enter a finite number for ' . $f['label'] . '.');
        $n = (float) $v;
        if (($f['integer'] ?? false) && floor($n) != $n)
            throw new InvalidArgumentException($f['label'] . ' must be a whole number.');
        if ($n < $f['min'] || $n > $f['max'])
            throw new InvalidArgumentException($f['label'] . ' must be between ' . $f['min'] . ' and ' . $f['max'] . '.');
        return ($f['integer'] ?? false) ? (int) $n : $n;
    }

    private static function choice(array $f, mixed $v): string
    {
        foreach ($f['options'] as $o)
            if ((string) $o['value'] === (string) $v)
                return (string) $o['value'];
        throw new InvalidArgumentException('Choose one of the listed options for ' . $f['label'] . '.');
    }

    private static function text(array $f, mixed $v): string
    {
        $limit = $f['type'] === 'textarea' ? 2000 : 240;
        if (!is_string($v) || mb_strlen($v, 'UTF-8') > $limit)
            throw new InvalidArgumentException($f['label'] . ' must be text of at most ' . $limit . ' characters.');
        $v = trim($v);
        if ($v === '' && ($f['required'] ?? false))
            throw new InvalidArgumentException('Complete ' . $f['label'] . '.');
        return $v;
    }

    /** 1 → ₁, 12 → ₁₂ for table headings. */
    protected static function sub(int $i): string
    {
        return strtr((string) $i, ['0' => '₀', '1' => '₁', '2' => '₂', '3' => '₃', '4' => '₄', '5' => '₅', '6' => '₆', '7' => '₇', '8' => '₈', '9' => '₉']);
    }

    /** Short decimal text for annotations such as row operations. */
    protected static function fmt(float $v): string
    {
        $s = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    /** Formats a number for stdin and generated code without losing precision. */
    protected static function g(float $v): string
    {
        return sprintf('%.17g', $v);
    }

    /** Space-separated numbers with a trailing newline, the format every sample program reads. */
    protected static function line(array $values): string
    {
        return implode(' ', array_map(static fn($v) => is_float($v) ? self::g($v) : (string) $v, $values)) . "\n";
    }
}
