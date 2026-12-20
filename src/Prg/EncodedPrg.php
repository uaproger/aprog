<?php

declare(strict_types=1);

namespace Aprog\Prg;

use RuntimeException;
use Stringable;

final class EncodedPrg implements Stringable
{
    public function __construct(private readonly string $text)
    {
    }

    public function __toString(): string
    {
        return $this->text;
    }

    public function file(string $path): string
    {
        $directory = realpath(dirname($path));
        if ($path === '' || $directory === false || !is_dir($directory)) {
            throw new RuntimeException("Не вдалося відкрити каталог для файла PRG: $path");
        }

        $temporary = @tempnam($directory, '.prg-');
        if ($temporary === false) {
            throw new RuntimeException("Не вдалося створити тимчасовий файл PRG: $path");
        }

        try {
            if (realpath(dirname($temporary)) !== $directory
                || @file_put_contents($temporary, $this->text) !== strlen($this->text)
                || !@rename($temporary, $path)
            ) {
                throw new RuntimeException("Не вдалося записати файл PRG: $path");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return $this->text;
    }
}
