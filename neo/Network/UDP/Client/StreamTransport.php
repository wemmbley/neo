<?php

declare(strict_types=1);

namespace Neo\Network\UDP\Client;

use Neo\Network\UDP\Address;
use Neo\Network\UDP\Exceptions\UdpException;
use Neo\Network\UDP\Exceptions\UdpTimeoutException;

/**
 * Обычный PHP: блокирующий сокет `udp://` на stream_socket_client.
 * Сокет «подключён» к получателю, поэтому ядро отбрасывает датаграммы от чужих адресов.
 */
final class StreamTransport implements UdpTransport
{
    private const int MAX_DATAGRAM = 65535;

    public function exchange(Address $to, string $payload, int $timeoutMs, bool $expectResponse = true): ?string
    {
        $socket = @stream_socket_client(
            "udp://{$to}",
            $errno,
            $errstr,
            max(0.001, $timeoutMs / 1000),
        );

        if ($socket === false) {
            throw new UdpException("UDP-сокет к {$to} не создан: {$errstr} ({$errno}).");
        }

        try {
            if (@fwrite($socket, $payload) !== strlen($payload)) {
                throw new UdpException("Не удалось отправить датаграмму на {$to}.");
            }

            if (!$expectResponse) {
                return null;
            }

            stream_set_timeout($socket, intdiv($timeoutMs, 1000), ($timeoutMs % 1000) * 1000);

            $data = @fread($socket, self::MAX_DATAGRAM);

            if ($data === false || $data === '') {
                if (stream_get_meta_data($socket)['timed_out']) {
                    throw new UdpTimeoutException("Нет ответа от {$to} за {$timeoutMs} мс.");
                }

                throw new UdpException("Ответ от {$to} не получен: порт закрыт или соединение сброшено.");
            }

            return $data;
        } finally {
            fclose($socket);
        }
    }
}
