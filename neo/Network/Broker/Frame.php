<?php

declare(strict_types=1);

namespace Neo\Network\Broker;

/**
 * Кадр протокола брокера: один JSON-объект в одной строке, конец кадра "\n".
 *
 * json_encode экранирует переводы строк внутри строк, поэтому "\n" в потоке всегда граница кадра.
 * Протокол намеренно текстовый: его можно проверить руками через `nc 127.0.0.1 9601`.
 *
 *   → {"id":1,"cmd":"push","queue":"default","payload":"...","delay":0}
 *   ← {"id":1,"ok":true,"result":{"id":"6f1c..."}}
 *   ← {"id":1,"ok":false,"error":"..."}
 *   → {"id":2,"cmd":"ack","message":"6f1c..."}   (поле id всегда номер запроса; id сообщения передаётся в message)
 *   ← {"event":"message","topic":"news","payload":"..."}     (подписчикам, без id)
 */
final class Frame
{
    /** @param array<string, mixed> $data */
    public static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /** @return array<string, mixed>|null null, если строка не JSON-объект */
    public static function decode(string $line): ?array
    {
        $data = json_decode($line, true);

        return is_array($data) ? $data : null;
    }
}
