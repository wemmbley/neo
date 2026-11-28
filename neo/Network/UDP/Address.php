<?php

declare(strict_types=1);

namespace Neo\Network\UDP;

use Neo\Network\UDP\Exceptions\UdpException;

/** Адрес получателя: `host:port`, `1.2.3.4:7777`, `[::1]:3478`. */
final class Address
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
    ) {
        if ($host === '') {
            throw new UdpException('Пустой хост UDP-адреса.');
        }

        if ($port < 1 || $port > 65535) {
            throw new UdpException("Порт UDP-адреса вне диапазона 1..65535: {$port}.");
        }
    }

    public static function parse(string $address): self
    {
        $address = trim($address);

        if (preg_match('/^\[([^\]]+)\]:(\d+)$/', $address, $m) === 1
            || preg_match('/^([^:\[\]]+):(\d+)$/', $address, $m) === 1) {
            return new self($m[1], (int) $m[2]);
        }

        throw new UdpException("Адрес «{$address}» должен быть вида host:port или [ipv6]:port.");
    }

    public function isIpv6(): bool
    {
        return str_contains($this->host, ':');
    }

    /**
     * IP-адрес получателя в текстовом виде. Имя хоста разрешается блокирующим DNS-запросом,
     * поэтому для IP-адресов вызов ничего не стоит.
     */
    public function ip(): string
    {
        if (filter_var($this->host, FILTER_VALIDATE_IP) !== false) {
            return $this->host;
        }

        $ip = gethostbyname($this->host);

        if ($ip === $this->host) {
            throw new UdpException("Не удалось определить IP-адрес хоста «{$this->host}».");
        }

        return $ip;
    }

    /** IP в сыром виде: 4 байта для IPv4, 16 для IPv6. */
    public function packedIp(): string
    {
        $packed = inet_pton($this->ip());

        return $packed === false
            ? throw new UdpException("Некорректный IP-адрес «{$this->host}».")
            : $packed;
    }

    public function __toString(): string
    {
        return $this->isIpv6() ? "[{$this->host}]:{$this->port}" : "{$this->host}:{$this->port}";
    }
}
