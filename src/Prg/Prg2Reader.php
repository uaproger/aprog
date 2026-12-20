<?php

declare(strict_types=1);

namespace Aprog\Prg;

use InvalidArgumentException;

/** @internal */
final class Prg2Reader
{
    public function read(string $text): string|array|ObjectValue
    {
        $offset = str_starts_with($text, "PRG2\r\n") ? 6 : 5;
        $lineNumber = 1;
        $shapes = [];
        $strings = [];

        while (($end = strpos($text, "\n", $offset)) !== false) {
            $lineNumber++;
            $line = substr($text, $offset, $end - $offset);
            $offset = $end + 1;
            if (str_ends_with($line, "\r")) {
                $line = substr($line, 0, -1);
            }
            if ($line === '') {
                return (new JsonText(substr($text, $offset), $shapes, $strings))->read();
            }

            if (str_contains($line, "\r")
                || !preg_match('~\A([#@][1-9][0-9]*)=(.*)\z~s', $line, $definition)
            ) {
                $this->fail($lineNumber, 'некоректне визначення');
            }
            [, $id, $literal] = $definition;
            if (isset($shapes[$id]) || isset($strings[$id])) {
                $this->fail($lineNumber, "повторний код $id");
            }
            if ($id[0] === '@') {
                if (!JsonText::isQuoted($literal)) {
                    $this->fail($lineNumber, 'визначення рядка має містити літерал JSON');
                }
                $strings[$id] = JsonText::normalizeString($literal);
            } else {
                $shapes[$id] = $this->readShape($literal, $lineNumber);
            }
        }

        $this->fail($lineNumber + 1, 'очікувався порожній рядок після визначень');
    }

    private function readShape(string $literal, int $line): array
    {
        $shape = (new JsonText($literal))->read();
        if (!is_array($shape) || $shape === []) {
            $this->fail($line, 'форма має бути непорожнім списком ключів');
        }

        $keys = [];
        foreach ($shape as $key) {
            if (!is_string($key) || !JsonText::isQuoted($key) || isset($keys[$key])) {
                $this->fail($line, 'форма має містити лише унікальні рядкові ключі');
            }
            $keys[$key] = true;
        }

        return $shape;
    }

    private function fail(int $line, string $message): never
    {
        throw new InvalidArgumentException("PRG2, рядок $line — $message");
    }
}
