<?php

declare(strict_types=1);

namespace Voyanara\Rekvizit\Shared\Domain;

/**
 * Why a value is not a valid requisite. The value is a stable key for translations.
 */
enum InvalidReason: string
{
    /** Nothing but whitespace was given. */
    case Empty = 'empty';

    /** The value contains characters that are not allowed. */
    case Characters = 'characters';

    /** The value has the wrong number of characters. */
    case Length = 'length';

    /** The value breaks a structural rule, for example a forbidden first digit. */
    case Format = 'format';

    /** The control digit or key does not match. */
    case Checksum = 'checksum';
}
