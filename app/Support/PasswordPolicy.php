<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** One place for the password format used by every user type (citizen, staff, SB member, admin). */
final class PasswordPolicy
{
    /** Shown inside the "new password" fields. */
    public const PLACEHOLDER = '8+ characters: uppercase, lowercase, number and symbol';

    /** Shown as the browser tooltip / validation message. */
    public const TITLE = 'Use at least 8 characters with uppercase and lowercase letters, a number, and a symbol.';

    /** HTML pattern: uppercase, lowercase, number, symbol, and 8+ characters. */
    public const PATTERN = '(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[^A-Za-z0-9]).{8,}';

    public static function rule(): Password
    {
        return Password::min(8)->mixedCase()->numbers()->symbols();
    }
}
