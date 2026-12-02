<?php

namespace AgilePixel\AllsWell\Support;

/**
 * Masks administrator logins and IDs before they leave the site, so a
 * report never carries an email address.
 */
final class Mask
{
    const MAX_LENGTH = 191;

    /**
     * "jane@example.com" becomes "j***@example.com"; a login without a name
     * before its "@" is kept as it is. At most 191 characters.
     *
     * @param  string  $login
     * @return string
     */
    public static function login($login)
    {
        if (! self::isEmail($login)) {
            return self::cut($login);
        }

        return self::cut(self::cut($login, 1).'***'.substr($login, strrpos($login, '@')));
    }

    /**
     * An ID that is an email address becomes "sha256:" and the first 40
     * characters of its SHA-256, so All's Well can still tell each
     * administrator apart. Masked like a login, two addresses with the same
     * first letter and domain would become the same ID. Any other ID is kept
     * as it is.
     *
     * @param  string  $id
     * @return string
     */
    public static function id($id)
    {
        if (! self::isEmail($id)) {
            return $id;
        }

        return 'sha256:'.substr(hash('sha256', $id), 0, 40);
    }

    /**
     * The same test for logins and IDs: an "@" with something before it.
     *
     * @param  string  $value
     * @return bool
     */
    private static function isEmail($value)
    {
        $at = strrpos($value, '@');

        return $at !== false && $at !== 0;
    }

    /**
     * @param  string  $value
     * @param  int  $length
     * @return string
     */
    private static function cut($value, $length = self::MAX_LENGTH)
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    }
}
