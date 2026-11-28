<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Tests\Support;

/** Байты SA:MP-пакетов для тестов. */
final class SampServer
{
    public static function header(string $ip, int $port, int $opcode): string
    {
        return 'SAMP' . inet_pton($ip) . pack('v', $port) . chr($opcode);
    }

    public static function infoResponse(string $ip, int $port, string $hostname = 'Neo RP', int $opcode = 0x69): string
    {
        return self::header($ip, $port, $opcode)
            . chr(1) . pack('v', 12) . pack('v', 100)
            . pack('V', strlen($hostname)) . $hostname
            . pack('V', 4) . 'Neo!'
            . pack('V', 2) . 'ru';
    }
}
