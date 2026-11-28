<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Protocol;

use BadMethodCallException;
use Neo\Foundation\Kernel\Kernel;
use Neo\Network\UDP\Client\UdpClient;
use Neo\Network\UDP\Client\UdpResponse;
use Neo\Network\UDP\Exceptions\UdpException;
use ReflectionClass;

/**
 * Протокол двумя способами.
 *
 * Фасадный (описание «на лету», реестр по имени):
 *
 *   Protocol::define('samp')->transport('udp')->endian('little')
 *       ->header($header)->discriminate('opcode')->packet($packet);
 *
 *   Protocol::request(address: '1.2.3.4:7777', schema: 'samp::info', payload: [], timeout: 3000, retries: 1);
 *
 * Классовый (наследник описывает себя в define() и packets()):
 *
 *   final class SampProtocol extends Protocol
 *   {
 *       public function define(): void
 *       {
 *           $this->protocol->define('udp')->endian('little')->header(SampHeader::class)->discriminate('opcode');
 *       }
 *
 *       public function packets(): void
 *       {
 *           $this->protocol->packet->define('info', 0x69, fn ($p) => $p->response(ServerInfoResponse::class));
 *       }
 *   }
 *
 *   SampProtocol::request('1.2.3.4:7777', 'info')->hostname;
 *
 * `Protocol::define($name)` специально не объявлен методом: у наследника define() обычный метод
 * без аргументов, и PHP не даёт объявить в родителе static define() с другой сигнатурой.
 * Статический вызов обслуживает __callStatic.
 *
 * @method static ProtocolDefinition define(string $name) Описать протокол и положить в реестр.
 */
abstract class Protocol
{
    /** @var array<string, ProtocolDefinition> */
    private static array $registry = [];

    /** @var array<class-string, ProtocolDefinition> */
    private static array $classes = [];

    protected ProtocolDefinition $protocol;

    final public function __construct()
    {
        $this->protocol = new ProtocolDefinition(static::protocolName());
    }

    /** Пакеты классового протокола. */
    public function packets(): void {}

    /**
     * @param array<int, mixed> $arguments
     */
    final public static function __callStatic(string $method, array $arguments): mixed
    {
        if ($method !== 'define') {
            throw new BadMethodCallException('Метод ' . static::class . "::{$method}() не существует.");
        }

        $name = $arguments[0] ?? throw new UdpException('Protocol::define() требует имя протокола.');

        return self::$registry[(string) $name] = new ProtocolDefinition((string) $name);
    }

    /**
     * Отправляет запрос. В базовом классе схема вида `proto::packet`,
     * в наследнике достаточно имени пакета: `SampProtocol::request($address, 'info')`.
     *
     * @param string|array{0: class-string<Protocol>, 1: string} $schema
     * @param array<string, mixed> $payload
     */
    public static function request(
        string $address,
        string|array $schema,
        array $payload = [],
        ?int $timeout = null,
        ?int $retries = null,
    ): ?UdpResponse {
        if (static::class !== self::class && is_string($schema) && !str_contains($schema, '::')) {
            $schema = [static::class, $schema];
        }

        /** @var UdpClient $client */
        $client = Kernel::getInstance()->make(UdpClient::class);

        return $client->request($address, $schema, $payload, $timeout, $retries);
    }

    /** Протокол из реестра по имени (фасадный вариант). */
    public static function resolve(string $name): ProtocolDefinition
    {
        return self::$registry[$name] ?? throw new UdpException("Протокол «{$name}» не определён.");
    }

    /** Описание классового протокола; собирается один раз на класс. */
    public static function definitionOf(string $class): ProtocolDefinition
    {
        if (isset(self::$classes[$class])) {
            return self::$classes[$class];
        }

        if (!is_subclass_of($class, self::class)) {
            throw new UdpException("{$class} должен наследовать " . self::class . '.');
        }

        $protocol = new $class();

        if (!method_exists($protocol, 'define')) {
            throw new UdpException("{$class} должен объявить метод define().");
        }

        $protocol->define();
        $protocol->packets();

        return self::$classes[$class] = $protocol->protocol;
    }

    /** Забывает протоколы: для тестов и перезагрузки определений. */
    public static function flush(): void
    {
        self::$registry = [];
        self::$classes = [];
    }

    /** `SampProtocol` → `samp`, `GameQueryProtocol` → `game-query`. */
    protected static function protocolName(): string
    {
        $short = (new ReflectionClass(static::class))->getShortName();
        $short = preg_replace('/Protocol$/', '', $short) ?: $short;

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $short) ?? $short);
    }
}
