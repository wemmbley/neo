<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use Neo\Information\Binary\BinaryDecoder;
use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Exception\BinaryException;
use Neo\Network\UDP\Address;
use Neo\Network\UDP\Exceptions\UdpException;
use Neo\Network\UDP\Exceptions\UdpProtocolException;
use Neo\Network\UDP\Exceptions\UdpTimeoutException;
use Neo\Network\UDP\Protocol\Packet;
use Neo\Network\UDP\Protocol\Protocol;
use Neo\Network\UDP\Protocol\ProtocolDefinition;

/**
 * UDP-клиент: собирает датаграмму по описанию протокола, отправляет и разбирает ответ.
 * Обе формы вызова (фасад `Udp::request()` и `Protocol::request()`) приходят сюда.
 *
 *   Udp::request('1.2.3.4:7777', 'samp::info');
 *   Udp::request('1.2.3.4:7777', [SampProtocol::class, 'info'], ['header' => [...]], timeout: 3000, retries: 1);
 *
 * Как заполняется заголовок запроса:
 *  1. поля `ip` и `port` берутся из адреса получателя;
 *  2. поле-дискриминатор (`discriminate()`) получает ключ пакета;
 *  3. остальное из `$payload['header']`. Constant-поля пишутся сами.
 * Всё остальное в `$payload` относится к телу запроса.
 *
 * В ответе заголовок разбирается той же схемой, и ключ пакета в нём сверяется с ожидаемым.
 *
 * Клиент не хранит состояния запроса, один экземпляр безопасно используется из разных корутин.
 */
final class UdpClient
{
    public function __construct(
        private readonly UdpTransport $transport,
        private readonly int $timeout = 3000,
        private readonly int $retries = 1,
    ) {}

    /**
     * @param string|array{0: class-string<Protocol>, 1: string} $schema `'samp::info'` или `[SampProtocol::class, 'info']`.
     * @param array<string, mixed> $payload
     * @param int|null $timeout Ожидание ответа на одну попытку, мс.
     * @param int|null $retries Сколько раз повторить после таймаута (всего попыток retries + 1).
     *
     * @return UdpResponse|null null, если у пакета нет ответа и клиент только отправил датаграмму.
     *
     * @throws UdpTimeoutException
     * @throws UdpProtocolException
     * @throws UdpException
     */
    public function request(
        string $address,
        string|array $schema,
        array $payload = [],
        ?int $timeout = null,
        ?int $retries = null,
    ): ?UdpResponse {
        [$protocol, $packet] = $this->resolve($schema);

        $to = Address::parse($address);
        $timeout ??= $this->timeout;
        $retries = max(0, $retries ?? $this->retries);

        $datagram = $this->encode($protocol, $packet, $to, $payload);
        $schemas = $protocol->schemasOf($packet);
        $expectResponse = $schemas['response'] !== null;

        $raw = $this->send($to, $datagram, $timeout, $retries, $expectResponse);

        return $raw === null ? null : $this->decode($protocol, $packet, $schemas['response'], $raw);
    }

    /**
     * @param string|array{0: class-string<Protocol>, 1: string} $schema
     * @return array{0: ProtocolDefinition, 1: Packet}
     */
    private function resolve(string|array $schema): array
    {
        if (is_array($schema)) {
            if (count($schema) !== 2 || !isset($schema[0], $schema[1])) {
                throw new UdpException('Схема-массив должна быть вида [ProtocolClass::class, "packet"].');
            }

            $protocol = Protocol::definitionOf((string) $schema[0]);

            return [$protocol, $protocol->findPacket((string) $schema[1])];
        }

        if (substr_count($schema, '::') !== 1) {
            throw new UdpException("Схема «{$schema}» должна быть вида protocol::packet.");
        }

        [$name, $packet] = explode('::', $schema);
        $protocol = Protocol::resolve($name);

        return [$protocol, $protocol->findPacket($packet)];
    }

    /** @param array<string, mixed> $payload */
    private function encode(ProtocolDefinition $protocol, Packet $packet, Address $to, array $payload): string
    {
        $headerOverride = (array) ($payload['header'] ?? []);
        unset($payload['header']);

        $header = $protocol->headerSchema();

        $values = $this->autoHeader($header, $to);

        if (($field = $protocol->discriminator()) !== null && $packet->keyValue() !== null) {
            $values[$field] = $packet->keyValue();
        }

        $values = array_merge($values, $headerOverride);

        try {
            $bytes = $header->encode($values);

            $body = $protocol->schemasOf($packet)['request'];

            return $body === null ? $bytes : $bytes . $body->encode($payload);
        } catch (BinaryException $e) {
            throw new UdpProtocolException(
                "Запрос {$protocol->name}::{$packet->name} не закодирован: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    /**
     * Поля `ip` и `port` заголовка из адреса получателя (так устроен, например, SA:MP).
     *
     * @return array<string, mixed>
     */
    private function autoHeader(BinarySchema $header, Address $to): array
    {
        $values = [];

        foreach ($header->fields as $field) {
            $name = $field['name'] ?? null;

            if ($name === 'port' && in_array($field['kind'], ['uint', 'int'], true)) {
                $values['port'] = $to->port;
            }

            if ($name === 'ip') {
                $values['ip'] = match ($field['kind']) {
                    'bytes' => $this->packedIpFor($to, (int) $field['length']),
                    'string', 'cstring' => $to->ip(),
                    'uint' => $this->ipv4Int($to),
                    default => null,
                };
            }
        }

        return array_filter($values, static fn (mixed $v): bool => $v !== null);
    }

    private function packedIpFor(Address $to, int $length): string
    {
        $packed = $to->packedIp();

        if (strlen($packed) !== $length) {
            throw new UdpProtocolException(
                "Поле ip заголовка занимает {$length} байт, а адрес {$to->ip()} требует " . strlen($packed) . '.'
            );
        }

        return $packed;
    }

    private function ipv4Int(Address $to): int
    {
        $long = ip2long($to->ip());

        return $long === false ? throw new UdpProtocolException("Адрес {$to->ip()} не IPv4.") : $long;
    }

    private function send(Address $to, string $datagram, int $timeout, int $retries, bool $expectResponse): ?string
    {
        $attempt = 0;

        while (true) {
            try {
                return $this->transport->exchange($to, $datagram, $timeout, $expectResponse);
            } catch (UdpTimeoutException $e) {
                if (++$attempt > $retries) {
                    throw new UdpTimeoutException(
                        "Нет ответа от {$to} (попыток: {$attempt}, по {$timeout} мс).",
                        previous: $e,
                    );
                }
            }
        }
    }

    private function decode(ProtocolDefinition $protocol, Packet $packet, BinarySchema $body, string $raw): UdpResponse
    {
        $decoder = new BinaryDecoder();

        try {
            [$header, $consumed] = $decoder->decodePrefix($protocol->headerSchema(), $raw);

            $field = $protocol->discriminator();
            $expected = $packet->responseKeyValue();

            if ($field !== null && $expected !== null && array_key_exists($field, $header)
                && (string) $header[$field] !== (string) $expected) {
                throw new UdpProtocolException(
                    "Ответ на {$protocol->name}::{$packet->name} с ключом {$header[$field]}, ожидался {$expected}."
                );
            }

            $data = $decoder->decode($body, substr($raw, $consumed));
        } catch (BinaryException $e) {
            throw new UdpProtocolException(
                "Ответ {$protocol->name}::{$packet->name} не разобран: {$e->getMessage()}",
                previous: $e,
            );
        }

        return new UdpResponse($header, $data, $raw, $protocol->name, $packet->name);
    }
}
