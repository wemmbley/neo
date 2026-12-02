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

    # Хеши
    public const int HSET = 0x40;
    public const int HSETNX = 0x41;
    public const int HGET = 0x42;
    public const int HMGET = 0x43;
    public const int HDEL = 0x44;
    public const int HGETALL = 0x45;
    public const int HLEN = 0x46;
    public const int HINCRBY = 0x47;

    # Множества
    public const int SADD = 0x50;
    public const int SREM = 0x51;
    public const int SMEMBERS = 0x52;
    public const int SISMEMBER = 0x53;
    public const int SCARD = 0x54;
    public const int SPOP = 0x55;
    public const int SRANDMEMBER = 0x56;
    public const int SETOP = 0x57;

    # Упорядоченные множества
    public const int ZADD = 0x60;
    public const int ZREM = 0x61;
    public const int ZSCORE = 0x62;
    public const int ZINCRBY = 0x63;
    public const int ZCARD = 0x64;
    public const int ZRANK = 0x65;
    public const int ZRANGE = 0x66;
    public const int ZRANGEBYSCORE = 0x67;
    public const int ZCOUNT = 0x68;
    public const int ZREMRANGEBYSCORE = 0x69;
    public const int ZREMRANGEBYRANK = 0x6A;
    public const int ZPOP = 0x6B;
    public const int ZSTORE = 0x6C;

    # Подсчёты и тип
    public const int AGG = 0x70;
    public const int TYPE = 0x71;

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
        self::HSET, self::HGET, self::HMGET, self::HDEL, self::HGETALL, self::HLEN,
        self::SADD, self::SREM, self::SMEMBERS, self::SISMEMBER, self::SCARD, self::SRANDMEMBER, self::SETOP,
        self::ZADD, self::ZREM, self::ZSCORE, self::ZCARD, self::ZRANK, self::ZRANGE, self::ZRANGEBYSCORE,
        self::ZCOUNT, self::ZREMRANGEBYSCORE, self::ZREMRANGEBYRANK, self::ZSTORE, self::AGG, self::TYPE,
    ];
}
