<?php

declare(strict_types=1);

namespace Aprog\Prg;

use RuntimeException;

/** @internal */
final class Prg2Writer
{
    private array $shapes = [];

    public function write(string|array|ObjectValue $value): string
    {
        $body = $this->render($value);
        $definitions = '';
        foreach ($this->shapes as $shape => $id) {
            $definitions .= "$id=$shape\n";
        }
        $tables = $this->assemble($body, $definitions);
        $plain = $this->assemble(JsonText::write($value));

        return strlen($tables) < strlen($plain) ? $tables : $plain;
    }

    private function render(string|array|ObjectValue $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if ($value instanceof ObjectValue) {
            $fields = [];
            foreach ($value->fields as $key => $item) {
                $fields[] = $key . ':' . $this->render($item);
            }

            return '{' . implode(',', $fields) . '}';
        }

        $keys = $this->uniformKeys($value);

        return $keys === []
            ? '[' . implode(',', array_map($this->render(...), $value)) . ']'
            : $this->renderUniformArray($value, $keys);
    }

    private function uniformKeys(array $items): array
    {
        if (count($items) < 2 || !($items[0] instanceof ObjectValue)) {
            return [];
        }
        $keys = array_keys($items[0]->fields);
        foreach ($items as $item) {
            if (!($item instanceof ObjectValue) || array_keys($item->fields) !== $keys) {
                return [];
            }
        }

        return $keys;
    }

    private function renderUniformArray(array $items, array $keys): string
    {
        $rows = [];
        $columns = array_fill_keys($keys, []);
        foreach ($items as $item) {
            $fields = [];
            foreach ($item->fields as $key => $value) {
                $encoded = $this->render($value);
                $fields[] = "$key:$encoded";
                $columns[$key][] = $encoded;
            }
            $rows[] = '{' . implode(',', $fields) . '}';
        }
        $regular = '[' . implode(',', $rows) . ']';
        $shape = '[' . implode(',', $keys) . ']';
        $id = $this->shapes[$shape] ?? '#' . (count($this->shapes) + 1);
        $definitionSize = isset($this->shapes[$shape]) ? 0 : strlen("$id=$shape\n");
        $table = $id . '{' . implode(',', array_map(
            static fn (array $column): string => '[' . implode(',', $column) . ']',
            $columns,
        )) . '}';
        if (strlen($table) + $definitionSize >= strlen($regular)) {
            return $regular;
        }

        $this->shapes[$shape] = $id;

        return $table;
    }

    private function assemble(string $body, string $definitions = ''): string
    {
        $pattern = '~' . JsonText::QUOTED . '~';
        if (preg_match_all($pattern, $body, $matches) === false) {
            throw new RuntimeException('Не вдалося обробити рядки PRG2');
        }

        $counts = array_count_values($matches[0]);
        $gains = [];
        foreach ($counts as $token => $uses) {
            $gains[$token] = self::savings($token, $uses, 1);
        }
        arsort($gains, SORT_NUMERIC);
        $aliases = [];
        foreach ($gains as $token => $gain) {
            if ($gain <= 0) {
                break;
            }
            $digits = (string) (count($aliases) + 1);
            if (self::savings($token, $counts[$token], strlen($digits)) > 0) {
                $id = '@' . $digits;
                $aliases[$token] = $id;
                $definitions .= "$id=$token\n";
            }
        }
        if ($aliases !== []) {
            $body = preg_replace_callback(
                $pattern,
                static fn (array $match): string => $aliases[$match[0]] ?? $match[0],
                $body,
            ) ?? throw new RuntimeException('Не вдалося підставити коди рядків PRG2');
        }

        return "PRG2\n$definitions\n$body";
    }

    private static function savings(string $token, int $uses, int $digits): int
    {
        $bytes = strlen($token);

        return $uses * ($bytes - $digits - 1) - ($bytes + $digits + 3);
    }
}
