<?php

declare(strict_types=1);

namespace Aprog\Prg;

/** @internal */
final class PrgWriter
{
    private array $aliases = [];
    private array $lines = [];

    public function write(string|array|ObjectValue $root): string
    {
        $this->lines = ['PRG1', ...$this->buildDictionary($root), ''];
        if (self::isBlock($root)) {
            $this->writeBlock($root, 0);
        } else {
            $this->lines[] = '=' . $this->inline($root);
        }

        return implode("\n", $this->lines);
    }

    private function buildDictionary(string|array|ObjectValue $root): array
    {
        $histogram = [];
        $this->countChildren($root, $histogram);
        $ranked = [];
        foreach ($histogram as $quoted => [$uses, $bytes]) {
            $literal = PrgString::format($quoted);
            $ranked[] = [$quoted, $literal, $uses, $bytes - strlen($literal) - 2];
        }
        $savings = static fn (array $entry, int $digits): int =>
            $entry[3] - $entry[2] * ($digits + 1) - $digits;
        usort($ranked, static fn (array $left, array $right): int => $savings($right, 1) <=> $savings($left, 1));

        $definitions = [];
        foreach ($ranked as $entry) {
            $id = (string) (count($definitions) + 1);
            if ($savings($entry, strlen($id)) <= 0) {
                continue;
            }
            [$quoted, $literal] = $entry;
            $this->aliases[$quoted] = '@' . $id;
            $definitions[] = "$id=$literal";
        }

        return $definitions;
    }

    private function countChildren(string|array|ObjectValue $value, array &$histogram): void
    {
        if ($value instanceof ObjectValue) {
            foreach ($value->fields as $key => $item) {
                $this->countToken($key, true, $histogram);
                $this->countValue($item, $histogram);
            }
        } elseif (is_array($value)) {
            foreach ($value as $item) {
                $this->countValue($item, $histogram);
            }
        }
    }

    private function countValue(string|array|ObjectValue $value, array &$histogram): void
    {
        if (is_string($value) && $value[0] === '"') {
            $this->countToken($value, false, $histogram);
        } else {
            $this->countChildren($value, $histogram);
        }
    }

    private function countToken(string $quoted, bool $key, array &$histogram): void
    {
        [$uses, $bytes] = $histogram[$quoted] ?? [0, 0];
        $histogram[$quoted] = [$uses + 1, $bytes + strlen(PrgString::format($quoted, $key))];
    }

    private static function isBlock(string|array|ObjectValue $value): bool
    {
        return $value instanceof ObjectValue ? $value->fields !== [] : is_array($value) && $value !== [];
    }

    private function writeBlock(array|ObjectValue $block, int $depth): void
    {
        $indent = str_repeat("\t", $depth);
        $entries = $block instanceof ObjectValue ? $block->fields : $block;
        foreach ($entries as $key => $value) {
            $label = is_string($key) ? $this->stringToken($key, true) : '-';
            $prefix = $indent . $label . ':';
            if (self::isBlock($value)) {
                $this->lines[] = $prefix;
                $this->writeBlock($value, $depth + 1);
            } else {
                $this->lines[] = $prefix . $this->inline($value);
            }
        }
    }

    private function stringToken(string $quoted, bool $key = false): string
    {
        return $this->aliases[$quoted] ?? PrgString::format($quoted, $key);
    }

    private function inline(string|array|ObjectValue $value): string
    {
        if (is_string($value) && $value[0] === '"') {
            return $this->stringToken($value);
        }

        return JsonText::write($value);
    }
}
