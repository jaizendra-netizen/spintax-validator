<?php
declare(strict_types=1);
require __DIR__ . '/../src/SpintaxValidator.php';
use OneGTMLab\SpintaxValidator\SpintaxValidator as V;

$fail = 0;
function check(string $name, bool $ok): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n"; if (!$ok) { $fail++; } }
function variants(string $m): int|float|null { return V::validate($m)['variants']; }
function errs(string $m): string { return implode('|', V::validate($m)['errors']); }

// Hand-checked counts.
check('plain text is 1 variant', variants('no spintax here') === 1);
check('{a|b|c} = 3', variants('{a|b|c}') === 3);
check('sequence multiplies: 3 x 2 = 6', variants('{Hi|Hello|Hey} there, {saw|noticed} you') === 6);
check('nested sums inside an option: {x|{y|z}} = 1 + 2 = 3', variants('{x|{y|z}}') === 3);
check('nested then product: (1 + 1 + 2) x 2 = 8', variants('{Quick question|Curious|{Thought|Idea} for you} about {pipeline|lead flow}') === 8);
check('option holding two groups multiplies: {{a|b}{c|d}|e} = 4 + 1 = 5', variants('{{a|b}{c|d}|e}') === 5);
check('depth 3 allowed: {a|{b|{c|d}}} = 1 + 1 + 2 = 4', variants('{a|{b|{c|d}}}') === 4);
check('| outside a group is text', variants('a|b {c|d}') === 2);

// Errors.
check('depth 4 rejected', str_contains(errs('{a|{b|{c|{d|e}}}}'), 'nesting depth 4 exceeds 3'));
check('unclosed names the column', errs('Hi {there|friend') === 'unclosed { at column 4');
check('stray } names the column', errs('Hi there} friend') === 'unexpected } at column 9');
check('empty middle option', errs('{a||b}') === 'empty option in group opened at column 1');
check('empty last option', errs('x {more|} y') === 'empty option in group opened at column 3');
check('empty first option', errs('{|a}') === 'empty option in group opened at column 1');
check('empty group {}', errs('{}') === 'empty option in group opened at column 1');
check('one option', errs('{a}') === 'group with one option at column 1');
check('variants null on error', variants('{a}') === null);
check('overflow is flagged', V::isOverflow(variants(str_repeat('{a|b}', 70))));

// Files: one message per line, blank lines skipped, line numbers kept.
$r = V::validateText("{a|b}\n\n{a|b|c}\n{a}\n");
check('line numbers and variants', [$r[0]['line'], $r[0]['variants'], $r[1]['line'], $r[1]['variants'], $r[2]['line'], $r[2]['ok']] === [1, 2, 3, 3, 4, false]);
check('whole mode: one message across lines', V::validateText("{a|\nb}", true)[0]['variants'] === 2);
check('line mode splits a group across lines', V::hasError(V::validateText("{a|\nb}")));

// The sample file: lines 1,2,3,6 ok with 6, 8, 2, 6 variants; lines 4 and 5 fail.
$s = V::validateText((string) file_get_contents(__DIR__ . '/../sample.txt'));
check('sample: 6 messages', count($s) === 6);
check('sample variants 6, 8, 2, -, -, 6', array_map(fn ($x) => $x['variants'], $s) === [6, 8, 2, null, null, 6]);
check('sample: lines 4 and 5 are the errors', array_column(array_filter($s, fn ($x) => !$x['ok']), 'line') === [4, 5]);

// CLI exit codes.
$bin = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../bin/spintax-validator');
exec($bin . ' ' . escapeshellarg(__DIR__ . '/../sample.txt') . ' 2>&1', $out, $code);
check('CLI exits 1 when the sample has errors', $code === 1);
check('CLI prints one line per message', count($out) === 6 && $out[0] === 'line 1: OK, 6 variants');
$tmp = tempnam(sys_get_temp_dir(), 'spx');
file_put_contents($tmp, "{a|b}\n{c|d|e}\n");
exec($bin . ' ' . escapeshellarg($tmp) . ' 2>&1', $out2, $code2);
check('CLI exits 0 when all messages are valid', $code2 === 0 && $out2 === ['line 1: OK, 2 variants', 'line 2: OK, 3 variants']);
exec($bin . ' ' . escapeshellarg($tmp) . ' --whole 2>&1', $out3, $code3);
check('CLI --whole treats the file as one message: 2 x 3 = 6', $code3 === 0 && $out3 === ['message: OK, 6 variants']);
unlink($tmp);
exec($bin . ' /no/such/file.txt 2>&1', $out4, $code4);
check('CLI reports an unreadable file and exits 2', $code4 === 2 && str_starts_with($out4[0], 'error: cannot read'));
exit($fail ? 1 : 0);
