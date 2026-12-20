<?php

declare(strict_types=1);

namespace Aprog\Prg;

use Aprog\Prg;
use RuntimeException;

final class PrgInput
{
    public function __construct(private readonly string $text)
    {
    }

    public function enc(int $version = 1): EncodedPrg
    {
        return new EncodedPrg(Prg::fromJson($this->text, $version));
    }

    public function dec(): DecodedPrg
    {
        return new DecodedPrg(Prg::toJson($this->text));
    }

    public function file(string $path): self
    {
        $text = is_file($path) ? @file_get_contents($path) : false;
        if ($text === false) {
            throw new RuntimeException("Не вдалося прочитати файл PRG: $path");
        }

        return new self($text);
    }
}
