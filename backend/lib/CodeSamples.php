<?php
final class CodeSamples {
    public static function expression(array $a, string $lang): string {
        if ($a[0] === 'n') {
            $v = sprintf('%.17g', $a[1]);
            return $lang === 'C' && !str_contains($v, '.') && !str_contains(strtolower($v), 'e') ? $v . '.0' : $v;
        }
        if ($a[0] === 'x') {
            return 'x';
        }
        if ($a[0] === 'neg') {
            return '(-' . self::expression($a[1], $lang) . ')';
        }
        if ($a[0] === 'fn') {
            $f = $a[1] === 'ln' ? 'log' : $a[1];
            if ($f === 'abs') {
                $f = $lang === 'C' ? 'fabs' : 'fabs';
            }
            return ($lang === 'Python' ? 'math.' : '') . $f . '(' . self::expression($a[2], $lang) . ')';
        }
        $u = self::expression($a[1], $lang);
        $v = self::expression($a[2], $lang);
        if ($a[0] === '^') {
            return ($lang === 'Python' ? 'math.' : '') . 'pow(' . $u . ',' . $v . ')';
        }
        return '(' . $u . $a[0] . $v . ')';
    }
    /** Values a stdin template may use: the numeric fields of the normalized input, plus h = (xn - x0) / n. */
    public static function templateVariables(array $input): array {
        $v = [];
        foreach ($input as $k => $val) {
            if (
                is_string($k) &&
                preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $k) &&
                !is_bool($val) &&
                is_numeric($val) &&
                is_finite((float) $val)
            ) {
                $v[$k] = $val;
            }
        }
        if (!isset($v['h']) && isset($v['x0'], $v['xn'], $v['n']) && (float) $v['n'] > 0) {
            $v['h'] = ((float) $v['xn'] - (float) $v['x0']) / (float) $v['n'];
        }
        return $v;
    }
    /** Checks an admin-written template such as "{x0} {y0} {h} {xn}"; returns it trimmed ('' means none). */
    public static function validateTemplate(string $template, array $input): string {
        $template = trim($template);
        if ($template === '') {
            return '';
        }
        if (strlen($template) > 255) {
            throw new HttpError(422, 'The input order is too long (255 characters at most).');
        }
        $rest = preg_replace('/\{[A-Za-z_][A-Za-z0-9_]*\}/', '', $template, -1, $count);
        if ($count < 1 || trim(str_replace('\\n', '', $rest)) !== '') {
            throw new HttpError(
                422,
                'Write the input order using value names in braces separated by spaces, for example {x0} {y0} {h} {xn}. Use \\n for a new line.',
            );
        }
        $known = self::templateVariables($input);
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $template, $m);
        foreach ($m[1] as $name) {
            if (!array_key_exists($name, $known)) {
                throw new HttpError(
                    422,
                    'Unknown value {' . $name . '}. Available for this method: {' . implode('} {', array_keys($known)) . '}.',
                );
            }
        }
        return $template;
    }
    /** Builds the text sent to the student's program from a template and one normalized test input. */
    public static function fromTemplate(string $template, array $input): string {
        $known = self::templateVariables($input);
        $text = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)\}/',
            static function (array $m) use ($known): string {
                if (!array_key_exists($m[1], $known)) {
                    throw new RuntimeException('Unknown input value {' . $m[1] . '} in this exercise.');
                }
                $v = $known[$m[1]];
                return is_int($v) || (is_string($v) && preg_match('/^-?\d+$/D', $v))
                    ? (string) (int) $v
                    : sprintf('%.15g', (float) $v);
            },
            $template,
        );
        return str_replace('\\n', "\n", $text) . "\n";
    }
    public static function stdin(array $q): string {
        $custom = MethodRegistry::stdin($q);
        if ($custom !== null) {
            return $custom;
        }
        return $q['method'] === 'newton'
            ? implode(' ', [$q['x0'], $q['tolerance'], $q['max_iterations']]) . "\n"
            : implode(' ', [$q['a'], $q['b'], $q['tolerance'], $q['max_iterations']]) . "\n";
    }
    public static function generate(array $raw, string $lang): string {
        $custom = MethodRegistry::code($raw, $lang);
        if ($custom !== null) {
            return $custom;
        }
        $q = Numerics::normalize($raw);
        $fx = self::expression((new Expression($q['equation']))->ast(), $lang);
        $df =
            isset($q['derivative']) && $q['derivative'] !== ''
                ? self::expression((new Expression($q['derivative']))->ast(), $lang)
                : null;
        if ($lang === 'Python') {
            $s = "import math\nimport sys\n\ndef f(x):\n    return $fx\n\n";
            if ($q['method'] === 'newton') {
                $s .= $df
                    ? "def derivative(x):\n    return $df\n\n"
                    : "def derivative(x):\n    # Central difference; replace with an analytic derivative if available.\n    h = 1e-6 * max(1.0, abs(x))\n    return (f(x+h)-f(x-h))/(2*h)\n\n";
                return $s .
                    "values = sys.stdin.read().split()\nx, tol = map(float, values[:2])\nlimit = int(values[2])\nfor _ in range(limit):\n    fx = f(x)\n    if fx == 0: break\n    d = derivative(x)\n    if d == 0: raise ValueError('Zero derivative')\n    nxt = x - fx/d\n    error = abs(nxt-x)\n    x = nxt\n    if f(x) == 0 or (error <= tol*max(1,abs(x)) and abs(f(x)) <= tol): break\nprint(f'{x:.12g}')\n";
            }
            $step = $q['method'] === 'bisection' ? 'a+(b-a)/2' : 'a-fa/(fb-fa)*(b-a)';
            $err = $q['method'] === 'bisection' ? '(b-a)/2' : '(b-a) if previous is None else abs(x-previous)';
            return $s .
                "values = sys.stdin.read().split()\na, b, tol = map(float, values[:3])\nlimit = int(values[3])\nfa, fb = f(a), f(b)\nif fa*fb > 0: raise ValueError('Root is not bracketed')\nx = a if fa == 0 else b\nprevious = None\nif fa != 0 and fb != 0:\n    for _ in range(limit):\n        x = $step\n        fx = f(x)\n        error = $err\n        if fx == 0 or (error <= tol*max(1,abs(x)) and abs(fx) <= tol): break\n        if (fa > 0) != (fx > 0): b, fb = x, fx\n        else: a, fa = x, fx\n        previous = x\nprint(f'{x:.12g}')\n";
        }
        $s = "#include <stdio.h>\n#include <math.h>\n\ndouble f(double x) { return $fx; }\n";
        if ($q['method'] === 'newton') {
            $s .= $df
                ? "double derivative(double x) { return $df; }\n"
                : "double derivative(double x) {\n    double h=1e-6*fmax(1.0,fabs(x));\n    return (f(x+h)-f(x-h))/(2*h);\n}\n";
            return $s .
                "int main(void) {\n    double x,tol; int limit;\n    if(scanf(\"%lf %lf %d\",&x,&tol,&limit)!=3) return 1;\n    for(int i=0;i<limit;i++) {\n        double fx=f(x); if(fx==0) break;\n        double d=derivative(x); if(d==0) return 2;\n        double next=x-fx/d, error=fabs(next-x);\n        x=next;\n        if(f(x)==0 || (error<=tol*fmax(1,fabs(x)) && fabs(f(x))<=tol)) break;\n    }\n    printf(\"%.12g\\n\",x); return 0;\n}\n";
        }
        $step = $q['method'] === 'bisection' ? 'a+(b-a)/2' : 'a-fa/(fb-fa)*(b-a)';
        $err = $q['method'] === 'bisection' ? '(b-a)/2' : 'i==0 ? b-a : fabs(x-previous)';
        return $s .
            "int main(void) {\n    double a,b,tol; int limit;\n    if(scanf(\"%lf %lf %lf %d\",&a,&b,&tol,&limit)!=4) return 1;\n    double fa=f(a),fb=f(b);\n    if(fa*fb>0) return 2;\n    double x=fa==0?a:b,previous=0;\n    if(fa!=0 && fb!=0) for(int i=0;i<limit;i++) {\n        x=$step;\n        double fx=f(x),error=$err;\n        if(fx==0 || (error<=tol*fmax(1,fabs(x)) && fabs(fx)<=tol)) break;\n        if((fa>0)!=(fx>0)) { b=x;fb=fx; } else { a=x;fa=fx; }\n        previous=x;\n    }\n    printf(\"%.12g\\n\",x); return 0;\n}\n";
    }
}
