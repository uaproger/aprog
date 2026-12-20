<?php

declare(strict_types=1);

namespace Aprog\Prg;

/** @internal */
final class PrgString
{
    private const WHITESPACE = '[\x{0009}-\x{000D}\x{0020}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';

    public static function canBeBare(string $text, bool $key): bool
    {
        if ($text === '' || $text[0] === '"' || $text[0] === '@') {
            return false;
        }
        if (preg_match('~\p{Cc}|[\x{2028}\x{2029}]|\A' . self::WHITESPACE . '|' . self::WHITESPACE . '\z~u', $text)) {
            return false;
        }

        if ($key) {
            return $text !== '-' && $text[0] !== '=' && !str_contains($text, ':');
        }

        return !self::isTyped($text);
    }

    public static function isTyped(string $text): bool
    {
        return in_array($text, ['true', 'false', 'null', '{}', '[]'], true) || JsonText::isNumber($text);
    }

    public static function format(string $quoted, bool $key = false): string
    {
        $text = json_decode($quoted);

        return is_string($text) && self::canBeBare($text, $key) ? $text : $quoted;
    }
}
