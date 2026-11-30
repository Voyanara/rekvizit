<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Console;

/**
 * Text from the directory file or from the FNS service is printed to a terminal. Control characters
 * (C0, DEL, C1 such as the one-byte CSI) and bidirectional overrides are replaced with a space, so a damaged
 * file or a tampered answer cannot inject escape sequences or visually reorder a line.
 *
 * @internal
 */
final class TerminalText
{
    private const string UNSAFE = '/\s*[\p{Cc}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+\s*/u';

    public static function clean(string $text): string
    {
        // Invalid UTF-8 bytes become U+FFFD; without this the pattern below would not run at all.
        $valid = htmlspecialchars_decode(htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_NOQUOTES);

        return trim((string) preg_replace(self::UNSAFE, ' ', $valid));
    }
}
