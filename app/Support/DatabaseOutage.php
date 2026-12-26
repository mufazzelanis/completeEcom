<?php

namespace App\Support;

/**
 * The hosting's database server being away for a moment (restarting, too many connections): not a
 * fault of the page. Visitors get a short "try again" page with status 503, which Google also reads
 * as "come back later" instead of dropping the address the way repeated 500s make it do.
 */
class DatabaseOutage
{
    public static function is(\Throwable $e): bool
    {
        for (; $e; $e = $e->getPrevious()) {
            if ($e instanceof \PDOException && self::says($e->getMessage())) {
                return true;
            }
        }

        return false;
    }

    /** Also used on the lines of the error log. */
    public static function says(string $message): bool
    {
        return preg_match('/SQLSTATE\[(?:HY000|08004|42000|08S01)\] \[(?:2002|2003|2006|2013|1040|1203|1226)\]|server has gone away|Too many connections/i', $message) === 1;
    }
}
