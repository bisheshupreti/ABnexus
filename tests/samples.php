<?php
// Runs every generated Python and C sample program on the lesson inputs and compares its output
// with the server's own answer. Needs python3 (or python) and, for the C samples, gcc.
//   php tests/samples.php
if (PHP_SAPI !== 'cli')
    exit;
require __DIR__ . '/../backend/bootstrap.php';
require __DIR__ . '/../backend/lib/CodeSamples.php';

function which(array $names): ?string
{
    foreach ($names as $n) {
        $out = [];
        exec((PHP_OS_FAMILY === 'Windows' ? 'where ' : 'command -v ') . escapeshellarg($n) . ' 2>&1', $out, $code);
        if ($code === 0)
            return $n;
    }
    return null;
}

function run(string $command, string $stdin, string $cwd): array
{
    $p = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $cwd);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($p);
    return [$out, $err];
}

$python = which(['python3', 'python']);
$gcc = which(['gcc']);
$tmp = sys_get_temp_dir() . '/abnexus-samples-' . getmypid();
mkdir($tmp);

$problems = [];
foreach (['bisection', 'newton', 'false_position'] as $key)
    $problems[] = [$key . ' · cubic', ['method' => $key, 'equation' => 'x^3-x-2', 'a' => 1, 'b' => 2, 'x0' => 1.5, 'derivative' => '3*x^2-1', 'tolerance' => 1e-10, 'max_iterations' => 200]];
foreach (glob(__DIR__ . '/../database/content/*.json') as $file)
    foreach (json_decode(file_get_contents($file), true)['methods'] as $m) {
        foreach ($m['examples'] as $e)
            $problems[] = [$m['key'] . ' · ' . $e['title'], ['method' => $m['key']] + $e['input']];
        foreach ($m['code_problems'] as $c)
            foreach ($c['tests'] ?? [$c['input']] as $i => $input)
                $problems[] = [$m['key'] . ' · ' . $c['title'] . ($i ? ' (test ' . ($i + 1) . ')' : ''), ['method' => $m['key']] + $input];
    }

$failed = 0;
$checked = 0;
foreach ($problems as [$label, $input]) {
    $q = MethodRegistry::normalize($input);
    $reference = MethodRegistry::solve($q);
    if ($reference['status'] !== 'converged') {
        echo "SKIP  $label (reference: {$reference['status']})\n";
        continue;
    }
    $stdin = CodeSamples::stdin($q);
    foreach (['Python', 'C'] as $language) {
        if ($language === 'Python' && !$python || $language === 'C' && !$gcc)
            continue;
        $code = CodeSamples::generate($q, $language);
        if ($language === 'Python') {
            file_put_contents("$tmp/s.py", $code);
            [$out, $err] = run($python . ' ' . escapeshellarg("$tmp/s.py"), $stdin, $tmp);
        } else {
            file_put_contents("$tmp/s.c", $code);
            [, $compile] = run("$gcc -O2 -o " . escapeshellarg("$tmp/s") . ' ' . escapeshellarg("$tmp/s.c") . ' -lm', '', $tmp);
            [$out, $err] = is_file("$tmp/s") ? run(escapeshellarg("$tmp/s"), $stdin, $tmp) : ['', $compile];
            @unlink("$tmp/s");
        }
        $lines = array_values(array_filter(array_map('trim', explode("\n", $out))));
        $got = preg_split('/\s+/', $lines ? end($lines) : '', -1, PREG_SPLIT_NO_EMPTY);
        $ok = count($got) === count($reference['answer']);
        foreach ($reference['answer'] as $i => $want)
            $ok = $ok && is_numeric($got[$i] ?? null) && abs((float) $got[$i] - $want) <= 1e-6 * max(1.0, abs($want));
        $checked++;
        if (!$ok) {
            $failed++;
            echo "FAIL  $language  $label\n      expected " . implode(' ', $reference['answer']) . "\n      got      " . ($out !== '' ? trim($out) : trim($err)) . "\n";
        }
    }
}
array_map('unlink', glob("$tmp/*") ?: []);
rmdir($tmp);
echo ($python ? '' : "python not found; Python samples were not run.\n") . ($gcc ? '' : "gcc not found; C samples were not run.\n");
echo $failed ? "$failed of $checked sample runs failed.\n" : "All $checked sample runs matched the server's answers.\n";
exit($failed ? 1 : 0);
