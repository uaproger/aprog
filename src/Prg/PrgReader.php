<?php

declare(strict_types=1);

namespace Aprog\Prg;

use InvalidArgumentException;

/** @internal */
final class PrgReader
{
    private array $lines;
    private array $dictionary = [];
    private int $index = 0;

    public function __construct(string $text)
    {
        $this->lines = preg_split('/\r?\n/', $text);
        if (end($this->lines) === '') {
            array_pop($this->lines);
        }
    }

    public function read(): string|array|ObjectValue
    {
        foreach ($this->lines as $line => $content) {
            if (str_contains($content, "\r")) {
                $this->fail('очікувався перенос LF або CRLF', $line);
            }
        }
        if (($this->lines[0] ?? null) !== 'PRG1') {
            $this->fail('очікувався заголовок PRG1');
        }
        $this->index++;

        while (isset($this->lines[$this->index]) && $this->lines[$this->index] !== '') {
            if (!preg_match('~\A([1-9][0-9]*) *= ?(.*)\z~s', $this->lines[$this->index], $definition)) {
                $this->fail('очікувався запис словника або порожній рядок');
            }
            [, $id, $token] = $definition;
            if (isset($this->dictionary[$id])) {
                $this->fail("повторний код $id");
            }
            $this->dictionary[$id] = $this->readString($token, $this->index);
            $this->index++;
        }
        if (($this->lines[$this->index] ?? null) !== '') {
            $this->fail('відсутній порожній рядок після словника');
        }
        $this->index++;

        $rootLine = $this->lines[$this->index] ?? null;
        if ($rootLine === null) {
            $this->fail('відсутнє кореневе значення');
        }
        if ($this->indent() !== 0) {
            $this->fail('корінь має бути без відступу');
        }

        if (str_starts_with($rootLine, '=')) {
            $root = $this->readInline(substr($rootLine, 1), $this->index);
            $this->index++;
        } else {
            $root = $this->readBlock(0);
        }
        if ($this->index !== count($this->lines)) {
            $this->fail('зайві дані після кореня');
        }

        return $root;
    }

    private function readBlock(int $depth): array|ObjectValue
    {
        $items = [];
        $array = null;
        while ($this->indent() === $depth) {
            $line = $this->index++;
            [$key, $token] = $this->entryParts(substr($this->lines[$line], $depth), $line);
            $array ??= $key === '-';
            if ($array !== ($key === '-')) {
                $this->fail('змішані поля об’єкта й елементи масиву', $line);
            }
            if ($depth >= JsonText::MAX_DEPTH) {
                $this->fail('перевищено ліміт вкладеності ' . JsonText::MAX_DEPTH, $line);
            }

            $value = $token === '' ? $this->readNested($depth, $line) : $this->readInline($token, $line);
            if ($array) {
                $items[] = $value;
            } else {
                $key = $this->readAlias($key, $line) ?? $this->readString($key, $line, true);
                if (isset($items[$key])) {
                    $this->fail("повторний ключ $key", $line);
                }
                $items[$key] = $value;
            }

            if ($this->indent() > $depth) {
                $this->fail('неочікуваний відступ');
            }
        }

        return $array ? $items : new ObjectValue($items);
    }

    private function readNested(int $depth, int $line): array|ObjectValue
    {
        if ($this->indent() !== $depth + 1) {
            $this->fail('очікувався вкладений блок', $line);
        }

        return $this->readBlock($depth + 1);
    }

    private function entryParts(string $content, int $line): array
    {
        if (preg_match('~\A(' . JsonText::QUOTED . '):~', $content, $quoted)) {
            $key = $quoted[1];
            $separator = strlen($key);
        } else {
            $separator = strpos($content, ':');
            if ($separator === false) {
                $this->fail('очікувалася двокрапка після ключа або -', $line);
            }
            $key = substr($content, 0, $separator);
        }

        $token = substr($content, $separator + 1);
        if (str_starts_with($token, ' ')) {
            $token = substr($token, 1);
        }

        return [$key, $token];
    }

    private function readInline(string $token, int $line): string|array|ObjectValue
    {
        return match ($token) {
            '{}' => new ObjectValue(),
            '[]' => [],
            default => $this->readAlias($token, $line)
                ?? (PrgString::isTyped($token) ? $token : $this->readString($token, $line)),
        };
    }

    private function readAlias(string $token, int $line): ?string
    {
        if (!preg_match('~\A@([1-9][0-9]*)\z~', $token, $alias)) {
            return null;
        }

        return $this->dictionary[$alias[1]] ?? $this->fail("невідомий код $token", $line);
    }

    private function readString(string $token, int $line, bool $key = false): string
    {
        if (JsonText::isQuoted($token)) {
            return JsonText::normalizeString($token);
        }
        if (PrgString::canBeBare($token, $key)) {
            return JsonText::quote($token);
        }
        $this->fail('очікувався рядок', $line);
    }

    private function indent(): int
    {
        return isset($this->lines[$this->index]) ? strspn($this->lines[$this->index], "\t") : -1;
    }

    private function fail(string $message, ?int $line = null): never
    {
        $number = ($line ?? $this->index) + 1;

        throw new InvalidArgumentException("PRG, рядок $number — $message");
    }
}
