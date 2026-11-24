<?php
/**
 * SMCstylus_Dashboard – Masks for the contact data of alerts shown to people who may not see it in full.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Alert;

use SMCstylus\Dashboard\Model\ActiveCarts;

final class Mask
{
    private const DOTS = '•••';

    /**
     * "maria.pop@example.com" → "m•••@e•••.com"; empty stays empty, anything without "@" is "•••".
     */
    public static function email(string $email): string
    {
        $email = trim($email);
        if ($email === '') {
            return '';
        }
        $at = strrpos($email, '@');
        if ($at === false) {
            return self::DOTS;
        }
        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        $dot = strrpos($domain, '.');
        return mb_substr($local, 0, 1) . self::DOTS . '@' . mb_substr($domain, 0, 1) . self::DOTS . ($dot === false ? '' : substr($domain, $dot));
    }

    /**
     * All but the last three digits, as on the active carts.
     */
    public static function phone(string $phone): string
    {
        return ActiveCarts::maskPhone($phone);
    }

    /**
     * "Adela Maria Odorhean" → "Adela M. O.": the first name in full, then initials.
     */
    public static function name(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $out = array_shift($words) ?? '';
        foreach ($words as $word) {
            $out .= ' ' . mb_substr($word, 0, 1) . '.';
        }
        return $out;
    }
}
