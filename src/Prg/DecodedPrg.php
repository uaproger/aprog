<?php

declare(strict_types=1);

namespace Aprog\Prg;

use Stringable;
use UnexpectedValueException;

final class DecodedPrg implements Stringable
{
    public function __construct(private readonly string $json)
    {
    }

    public function __toString(): string
    {
        return $this->json;
    }

    public function toArray(): array
    {
        $value = json_decode($this->json, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!is_array($value)) {
            throw new UnexpectedValueException('Для toArray() коренем JSON має бути об’єкт або масив');
        }

        return $value;
    }
}
