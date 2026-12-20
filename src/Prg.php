<?php

declare(strict_types=1);

namespace Aprog;

use Aprog\Prg\JsonText;
use Aprog\Prg\PrgReader;
use Aprog\Prg\PrgWriter;

final class Prg
{
    public static function fromJson(string $json): string
    {
        JsonText::checkEncoding($json, 'JSON');

        return (new PrgWriter())->write((new JsonText($json))->read());
    }

    public static function toJson(string $prg): string
    {
        JsonText::checkEncoding($prg, 'PRG');

        return JsonText::write((new PrgReader($prg))->read());
    }
}
