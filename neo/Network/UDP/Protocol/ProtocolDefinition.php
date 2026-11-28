<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Protocol;

use Neo\Information\Binary\BinarySchema;
use Neo\Information\Binary\Datagram;
use Neo\Network\UDP\Exceptions\UdpException;

/**
 * Описание протокола: транспорт, порядок байт, заголовок, поле-дискриминатор и пакеты.
 * Заголовок обязателен, как и сам протокол; запрос и ответ пакета нет.
 *
 *   Protocol::define('samp')->transport('udp')->endian('little')
 *       ->header(SampHeader::class)->discriminate('opcode')
 *       ->packet('info', 0x69, fn (Packet $p) => $p->response(ServerInfoResponse::class));
 */
final class ProtocolDefinition
{
    /** Для `$this->protocol->packet->define(...)`. */
    public readonly PacketDefiner $packet;

    private string $transport = 'udp';

    private string $endian = 'little';

    private ?BinarySchema $header = null;

    private ?string $discriminator = null;

    /** @var array<string, Packet> */
    private array $packets = [];

    /** @var array<string, array{request: ?BinarySchema, response: ?BinarySchema}> */
    private array $compiled = [];

    private ?BinarySchema $compiledHeader = null;

    public function __construct(public readonly string $name)
    {
        $this->packet = new PacketDefiner($this);
    }

    /** То же, что transport(): так записано в классовом варианте спецификации. */
    public function define(string $transport): self
    {
        return $this->transport($transport);
    }

    public function transport(string $transport): self
    {
        if ($transport !== 'udp') {
            throw new UdpException("Транспорт «{$transport}» не поддерживается: пока только udp.");
        }

        $this->transport = $transport;

        return $this;
    }

    public function endian(string $endian): self
    {
        if (!in_array($endian, ['little', 'big'], true)) {
            throw new UdpException("Неизвестный порядок байт «{$endian}»: little или big.");
        }

        $this->endian = $endian;
        $this->invalidate();

        return $this;
    }

    /** @param BinarySchema|Datagram|class-string<BinarySchema>|string $header */
    public function header(BinarySchema|Datagram|string $header): self
    {
        $this->header = Packet::schema($header);
        $this->invalidate();

        return $this;
    }

    /** Имя поля заголовка, в котором передаётся ключ пакета (например `opcode`). */
    public function discriminate(string $field): self
    {
        $this->discriminator = $field;

        return $this;
    }

    /**
     * Добавляет пакет готовым объектом или по имени:
     * `->packet(Packet::define('info')->key(0x69))`, `->packet('info', 0x69, fn ($p) => ...)`.
     *
     * @param (callable(Packet):mixed)|null $configure
     */
    public function packet(Packet|string $packet, int|string|null $key = null, ?callable $configure = null): self
    {
        if (is_string($packet)) {
            $packet = Packet::define($packet)->key($key);

            if ($configure !== null) {
                $configure($packet);
            }
        }

        $this->packets[$packet->name] = $packet;
        $this->invalidate();

        return $this;
    }

    public function transportName(): string
    {
        return $this->transport;
    }

    public function endianName(): string
    {
        return $this->endian;
    }

    public function discriminator(): ?string
    {
        return $this->discriminator;
    }

    /** @return array<string, Packet> */
    public function packets(): array
    {
        return $this->packets;
    }

    public function findPacket(string $name): Packet
    {
        return $this->packets[$name]
            ?? throw new UdpException("В протоколе «{$this->name}» нет пакета «{$name}».");
    }

    /** Заголовок с порядком байт протокола. */
    public function headerSchema(): BinarySchema
    {
        if ($this->header === null) {
            throw new UdpException("У протокола «{$this->name}» не задан заголовок: header() обязателен.");
        }

        if ($this->discriminator !== null && !$this->headerHas($this->discriminator)) {
            throw new UdpException(
                "Поле-дискриминатор «{$this->discriminator}» не найдено в заголовке протокола «{$this->name}»."
            );
        }

        return $this->compiledHeader ??= $this->header->withEndian($this->endian);
    }

    /** @return array{request: ?BinarySchema, response: ?BinarySchema} Схемы пакета с порядком байт протокола. */
    public function schemasOf(Packet $packet): array
    {
        return $this->compiled[$packet->name] ??= [
            'request' => $packet->requestSchema()?->withEndian($this->endian),
            'response' => $packet->responseSchema()?->withEndian($this->endian),
        ];
    }

    private function headerHas(string $field): bool
    {
        foreach ($this->header?->fields ?? [] as $candidate) {
            if (($candidate['name'] ?? null) === $field) {
                return true;
            }
        }

        return false;
    }

    private function invalidate(): void
    {
        $this->compiled = [];
        $this->compiledHeader = null;
    }
}
