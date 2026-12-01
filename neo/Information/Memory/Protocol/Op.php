<?php

declare(strict_types=1);

namespace Neo\Information\Memory\Protocol;

/**
 * Коды операций протокола.
 */
final class Op
{
    public const int PING = 0x01;
    public const int AUTH = 0x02;

    public const int GET = 0x10;
    public const int SET = 0x11;
    public const int ADD = 0x12;
    public const int DEL = 0x13;
    public const int HAS = 0x14;
    public const int MGET = 0x15;
    public const int MSET = 0x16;
    public const int INCR = 0x17;
    public const int EXPIRE = 0x18;
    public const int TTL = 0x19;

    public const int FLUSH = 0x20;
    public const int DELPFX = 0x21;
    public const int KEYS = 0x22;

    public const int PRUNE = 0x30;
    public const int SAVE = 0x31;
    public const int STATS = 0x32;
    public const int CLEANUP = 0x33;

    /**
     * Операции, которые можно безопасно повторить после обрыва соединения.
     */
    public const array IDEMPOTENT = [
        self::PING, self::GET, self::SET, self::DEL, self::HAS, self::MGET, self::MSET,
        self::EXPIRE, self::TTL, self::FLUSH, self::DELPFX, self::KEYS, self::PRUNE,
        self::SAVE, self::STATS, self::CLEANUP,
    ];
}
