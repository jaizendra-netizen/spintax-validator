<?php
declare(strict_types=1);

namespace OneGTMLab\SpintaxValidator;

/**
 * Checks spintax such as {Hi|Hello} {there|friend} and counts the variants.
 *
 * Rules: groups open with { and close with }, options are split by |, groups may
 * nest up to MAX_DEPTH levels. A group with an empty option, such as {a||b}, or with a
 * single option, such as {a}, is an error. There is no escape syntax: every { and } is
 * treated as a group delimiter, and a | outside any group is plain text.
 */
final class SpintaxValidator
{
    public const MAX_DEPTH = 3;

    /**
     * @return array{ok:bool,errors:list<string>,variants:int|float|null}
     *   variants is null when there are errors. It is a float when the count
     *   overflows a 64-bit integer (see isOverflow).
     */
    public static function validate(string $message): array
    {
        $errors = [];
        $stack = [];            // open groups, innermost last
        $top = 1;               // product of the top-level sequence
        $deepest = 0;
        $deepestCol = 0;
        $len = strlen($message);

        for ($i = 0; $i < $len; $i++) {
            $ch = $message[$i];
            $col = $i + 1;
            if ($ch === '{') {
                $stack[] = ['col' => $col, 'options' => 0, 'optLen' => 0, 'total' => 0, 'cur' => 1, 'empty' => false];
                if (count($stack) > $deepest) {
                    $deepest = count($stack);
                    $deepestCol = $col;
                }
            } elseif ($ch === '|' && $stack) {
                $g = &$stack[count($stack) - 1];
                self::closeOption($g);
                unset($g);
            } elseif ($ch === '}') {
                if (!$stack) {
                    $errors[] = "unexpected } at column $col";
                    continue;
                }
                $g = array_pop($stack);
                self::closeOption($g);
                if ($g['empty']) {
                    $errors[] = "empty option in group opened at column {$g['col']}";
                } elseif ($g['options'] === 1) {
                    $errors[] = "group with one option at column {$g['col']}";
                }
                if ($stack) {
                    $stack[count($stack) - 1]['cur'] *= $g['total'];
                    $stack[count($stack) - 1]['optLen']++;
                } else {
                    $top *= $g['total'];
                }
            } elseif ($stack) {
                $stack[count($stack) - 1]['optLen']++;
            }
        }
        foreach ($stack as $g) {
            $errors[] = "unclosed { at column {$g['col']}";
        }
        if ($deepest > self::MAX_DEPTH) {
            $errors[] = "nesting depth $deepest exceeds " . self::MAX_DEPTH . " (deepest group opens at column $deepestCol)";
        }
        return ['ok' => !$errors, 'errors' => $errors, 'variants' => $errors ? null : $top];
    }

    /** Finish the option being read inside group $g. */
    private static function closeOption(array &$g): void
    {
        if ($g['optLen'] === 0) {
            $g['empty'] = true;
        }
        $g['total'] += $g['cur'];
        $g['options']++;
        $g['cur'] = 1;
        $g['optLen'] = 0;
    }

    /** True when a variant count passed the 64-bit integer range (PHP switches to float). */
    public static function isOverflow(int|float $variants): bool
    {
        return is_float($variants);
    }

    /**
     * Validate a whole text, one message per line (blank lines skipped), or the
     * whole text as one message when $whole is true.
     *
     * @return list<array{line:int,ok:bool,errors:list<string>,variants:int|float|null}>
     */
    public static function validateText(string $text, bool $whole = false): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        if ($whole) {
            return [['line' => 1] + self::validate(rtrim($text, "\r\n"))];
        }
        $out = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) ?: [] as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $out[] = ['line' => $i + 1] + self::validate($line);
        }
        return $out;
    }

    /** @param list<array{line:int,ok:bool,errors:list<string>,variants:int|float|null}> $results */
    public static function render(array $results, bool $whole = false): string
    {
        $o = '';
        foreach ($results as $r) {
            $label = $whole ? 'message' : 'line ' . $r['line'];
            if ($r['ok']) {
                $v = self::isOverflow($r['variants']) ? 'more than ' . PHP_INT_MAX : (string) $r['variants'];
                $o .= "$label: OK, $v variants\n";
            } else {
                $o .= "$label: ERROR, " . implode('; ', $r['errors']) . "\n";
            }
        }
        return $o;
    }

    /** @param list<array{ok:bool}> $results */
    public static function hasError(array $results): bool
    {
        foreach ($results as $r) {
            if (!$r['ok']) {
                return true;
            }
        }
        return false;
    }
}
