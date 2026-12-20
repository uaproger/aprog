<?php

declare(strict_types=1);

namespace Aprog\Prg;

use InvalidArgumentException;

/** @internal */
final class JsonText
{
    public const MAX_DEPTH = 256;
    public const NUMBER = '-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?';
    public const QUOTED = <<<'REGEX'
"(?:[^"\\\x00-\x1f]++|\\(?:["\\/bfnrt]|u[0-9a-fA-F]{4}))*+"
REGEX;

    private const ENCODE_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR;

    private int $offset = 0;
    private string $tokenPattern;

    public function __construct(
        private string $text,
        private ?array $shapes = null,
        private array $strings = [],
    ) {
        $references = $shapes === null ? '' : '|[@#][1-9][0-9]*';
        $this->tokenPattern = '~\G(?:' . self::QUOTED . '|' . self::NUMBER
            . '|true|false|null|[{}\[\]:,]' . $references . ')~';
    }

    public static function checkEncoding(string $text, string $format): void
    {
        if (preg_match('//u', $text) !== 1) {
            throw new InvalidArgumentException("$format — очікувалося кодування UTF-8");
        }
    }

    public static function quote(string $text): string
    {
        return json_encode($text, self::ENCODE_FLAGS);
    }

    public static function isNumber(string $token): bool
    {
        return preg_match('~\A' . self::NUMBER . '\z~', $token) === 1;
    }

    public static function isQuoted(string $token): bool
    {
        return preg_match('~\A' . self::QUOTED . '\z~', $token) === 1;
    }

    public static function normalizeString(string $token): string
    {
        $decoded = json_decode($token);
        if (is_string($decoded)) {
            return self::quote($decoded);
        }

        // PHP відхиляє непарні UTF-16 сурогати. Зберігаємо їх як JSON-escape.
        $escapes = <<<'REGEX'
~\\(?:u[dD][89a-bA-B][0-9a-fA-F]{2}\\u[dD][c-fC-F][0-9a-fA-F]{2}|u[0-9a-fA-F]{4}|["\\/bfnrt])~
REGEX;

        return preg_replace_callback($escapes, static function (array $match): string {
            $decoded = json_decode('"' . $match[0] . '"');

            return is_string($decoded) ? substr(self::quote($decoded), 1, -1) : strtolower($match[0]);
        }, $token);
    }

    // Скаляри зберігаються як JSON-токени, щоб не округляти числа під час конвертації.
    public function read(): string|array|ObjectValue
    {
        $value = $this->readValue($this->next(), 0);
        $this->skipWhitespace();
        if ($this->offset !== strlen($this->text)) {
            $this->fail('зайві дані після кореня');
        }

        return $value;
    }

    public static function write(string|array|ObjectValue $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_array($value)) {
            return '[' . implode(',', array_map(self::write(...), $value)) . ']';
        }

        $fields = [];
        foreach ($value->fields as $key => $item) {
            $fields[] = $key . ':' . self::write($item);
        }

        return '{' . implode(',', $fields) . '}';
    }

    private function skipWhitespace(): void
    {
        $this->offset += strspn($this->text, " \t\r\n", $this->offset);
    }

    private function next(): string
    {
        $this->skipWhitespace();
        if (preg_match($this->tokenPattern, $this->text, $match, 0, $this->offset) !== 1) {
            $this->fail('очікувався токен');
        }
        $this->offset += strlen($match[0]);

        return $match[0];
    }

    private function readValue(string $token, int $depth): string|array|ObjectValue
    {
        if ($depth > self::MAX_DEPTH) {
            $this->fail('перевищено ліміт вкладеності ' . self::MAX_DEPTH);
        }

        return match ($token) {
            '{' => $this->readObject($depth),
            '[' => $this->readArray($depth),
            'true', 'false', 'null' => $token,
            default => $token[0] === '#' ? $this->readTable($token, $depth) : $this->readScalar($token),
        };
    }

    private function readScalar(string $token): string
    {
        if ($token[0] === '"' || $token[0] === '@') {
            return $this->readString($token);
        }
        if (self::isNumber($token)) {
            return $token;
        }
        $this->fail('очікувалося значення');
    }

    private function readString(string $token): string
    {
        return match ($token[0]) {
            '"' => self::normalizeString($token),
            '@' => $this->strings[$token] ?? $this->fail("невідомий код $token"),
            default => $this->fail('очікувався рядок'),
        };
    }

    private function readObject(int $depth): ObjectValue
    {
        $fields = [];
        $key = $this->next();
        if ($key === '}') {
            return new ObjectValue();
        }

        while (true) {
            $key = $this->readString($key);
            if (isset($fields[$key])) {
                $this->fail("повторний ключ $key");
            }
            if ($this->next() !== ':') {
                $this->fail('очікувалася двокрапка');
            }
            $fields[$key] = $this->readValue($this->next(), $depth + 1);
            $separator = $this->next();
            if ($separator === '}') {
                return new ObjectValue($fields);
            }
            if ($separator !== ',') {
                $this->fail('очікувалася кома або }');
            }
            $key = $this->next();
        }
    }

    private function readArray(int $depth): array
    {
        $items = [];
        $token = $this->next();
        if ($token === ']') {
            return $items;
        }

        while (true) {
            $items[] = $this->readValue($token, $depth + 1);
            $separator = $this->next();
            if ($separator === ']') {
                return $items;
            }
            if ($separator !== ',') {
                $this->fail('очікувалася кома або ]');
            }
            $token = $this->next();
        }
    }

    private function readTable(string $token, int $depth): array
    {
        $shape = $this->shapes[$token] ?? $this->fail("невідома форма $token");
        if ($this->next() !== '{') {
            $this->fail('очікувалася фігурна дужка після коду форми');
        }

        $rows = [];
        foreach ($shape as $index => $key) {
            if ($index > 0 && $this->next() !== ',') {
                $this->fail('очікувалася кома між стовпцями');
            }
            if ($this->next() !== '[') {
                $this->fail('очікувався масив стовпця');
            }
            // Значення вкладене в логічні масив записів та об’єкт запису.
            $column = $this->readArray($depth + 1);
            if ($index === 0) {
                if ($column === []) {
                    $this->fail('таблиця має містити хоча б один запис');
                }
                foreach ($column as $value) {
                    $rows[] = new ObjectValue([$key => $value]);
                }
            } else {
                if (count($column) !== count($rows)) {
                    $this->fail('довжини стовпців не збігаються');
                }
                foreach ($column as $row => $value) {
                    $rows[$row]->fields[$key] = $value;
                }
            }
        }
        if ($this->next() !== '}') {
            $this->fail('кількість стовпців не відповідає формі');
        }

        return $rows;
    }

    private function fail(string $message): never
    {
        $lines = preg_split('/\r\n|\r|\n/', substr($this->text, 0, $this->offset));
        $line = count($lines);

        $format = $this->shapes === null ? 'JSON' : 'PRG2, дані';

        throw new InvalidArgumentException("$format, рядок $line — $message");
    }
}
