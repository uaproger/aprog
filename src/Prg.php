<?php

declare(strict_types=1);

namespace Aprog;

use Aprog\Prg\JsonText;
use Aprog\Prg\PrgReader;
use Aprog\Prg\PrgWriter;
use Aprog\Prg\Prg2Reader;
use Aprog\Prg\Prg2Writer;
use InvalidArgumentException;

final class Prg
{
    public static function fromJson(string $json, int $version = 1): string
    {
        JsonText::checkEncoding($json, 'JSON');
        $value = (new JsonText($json))->read();

        return match ($version) {
            1 => (new PrgWriter())->write($value),
            2 => (new Prg2Writer())->write($value),
            default => throw new InvalidArgumentException("Непідтримувана версія PRG: $version"),
        };
    }

    public static function toJson(string $prg): string
    {
        JsonText::checkEncoding($prg, 'PRG');

        $value = str_starts_with($prg, "PRG2\n") || str_starts_with($prg, "PRG2\r\n")
            ? (new Prg2Reader())->read($prg)
            : (new PrgReader($prg))->read();

        return JsonText::write($value);
    }
}
