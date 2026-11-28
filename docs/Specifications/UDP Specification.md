# UDP Client Specification

UDP протокол в нашем движке обязан иметь Header и Protocol, а Request и Response
опциональны. Они задают структуру будущего запроса. Далее будет продемонстрирован
полный пример. За основу взята игра SA:MP, здесь мы шлём UDP на сервер запущенный
и получаем инфу.

## Пример запроса без реквеста на SA:MP протокол:
```php 
$header = Datagram::create(function($datagram) {
            $datagram->constant('signature', 'SAMP');
            $datagram->bytes('ip', 4);
            $datagram->uint16('port');
            $datagram->uint8('opcode');
        });
$request = null;
$response = Datagram::create(function($datagram) {
            $datagram->bool('password');
            $datagram->uint16('players');
            $datagram->uint16('max_players');
            $datagram->string('hostname', length: 'uint32');
            $datagram->string('gamemode', length: 'uint32');
            $datagram->string('language', length: 'uint32');
        });  
$packet = Packet::define('info')
            ->key(0x69)
            ->request($request)
            ->response($response);
Protocol::define('samp')
            ->transport('udp')
            ->endian('little')
            ->header($header)
            ->discriminate('opcode')
            ->packet($packet);
$sampServer = Protocol::request(
            address: '185.169.134.239:7777', 
            schema: 'samp::info', 
            payload: [],
            timeout: 3000,
            retries: 1,
          );
echo $sampServer->hostname;

// То же через фасад Udp (Neo\Network\UDP\Facades\Udp):
echo Udp::request('185.169.134.239:7777', 'samp::info')->hostname;
```

## Архитектурный подход

Не всегда удобно строить такую последовательность из переменных, поэтому 
фреймворк поддерживает сегрегацию по классам с удобством использования.

### SampHeader

```php 
class SampHeader extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function($blueprint) {
            $blueprint->constant('signature', 'SAMP');
            $blueprint->bytes('ip', 4);
            $blueprint->uint16('port');
            $blueprint->uint8('opcode');
        });
    }
}
```

#### ServerInfoRequestDatagram

```php 
class ServerInfoRequestDatagram extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function($datagram) {
        });
    }
}
```

#### ServerInfoResponseDatagram

```php 
class ServerInfoResponseDatagram extends BinarySchema
{
    public function define(): Datagram
    {
        return Datagram::create(function($datagram) {
            $datagram->uint8('password');
            $datagram->uint16('players');
            $datagram->uint16('max_players');
            $datagram->string('hostname', length: 'uint32');
            $datagram->string('gamemode', length: 'uint32');
            $datagram->string('language', length: 'uint32');
        });
    }
}
```

#### SampProtocol

```php 
class SampProtocol extends Protocol
{
    public function define(): void
    {
        $this->protocol->define('udp')
            ->endian('little')
            ->header(SampHeader::class)
            ->discriminate('opcode');
    }
    
    public function packets(): void
    {
        $this->protocol->packet->define('info', 0x69, fn ($p) => $p
            ->request(ServerInfoRequestDatagram::class)
            ->response(ServerInfoResponseDatagram::class));
    }
}
```

#### Использование

```php 
echo SampProtocol::request('185.169.134.239:7777', 'info')->hostname;

// или через фасад
echo Udp::request('185.169.134.239:7777', [SampProtocol::class, 'info'])->hostname;
```

## Как это работает

Код лежит в `neo/Network/UDP`: `Protocol/` (описание протоколов, пригодится и будущему серверу),
`Client/` (клиент, транспорты, ответ), `Facades/Udp.php`, `UdpServiceProvider` (ленивый, настройки
в `app/Config/Udp.php`: `timeout` в миллисекундах и `retries`).

### Заголовок запроса

1. Поля `ip` и `port` берутся из адреса получателя (`bytes` и `string` для `ip`, `uint` для `port`).
2. Поле из `discriminate()` получает ключ пакета.
3. Остальные поля заголовка передаются в `payload['header']`; `constant`-поля пишутся сами.
4. Всё остальное в `payload` относится к телу запроса. Пакет без запроса отправляет только заголовок.

### Ответ

- Заголовок разбирается той же схемой; ключ пакета в нём сверяется с ожидаемым
  (`Packet::responseKey()` задаёт другой ключ, если ответ приходит под иным).
- Тело разбирается схемой ответа; лишние или недостающие байты считаются ошибкой.
- Результат: `UdpResponse`. Поля тела читаются как свойства (`$server->hostname`), заголовок лежит
  в `$server->header`, остальное: `get()`, `toArray()`, `['поле']`, `raw`.
- Пакет без ответа только отправляется, `request()` возвращает `null`.

### Таймауты и ошибки

`timeout` задаёт ожидание на одну попытку, `retries` число повторов после таймаута
(всего `retries + 1` попыток). Исключения: `UdpTimeoutException`, `UdpProtocolException`
(запрос не закодирован или ответ не соответствует схеме), `UdpException` (всё остальное).

### Порядок байт

`endian()` протокола применяется к полям, где порядок не задан ни у самого поля, ни у `Datagram::endian()`.
Явный выбор автора схемы сильнее протокола.

### Транспорт

За контрактом `UdpTransport`. Обычный PHP использует `stream_socket_client`, внутри корутины Swoole
корутинный клиент; выбор происходит в момент вызова (`AutoTransport`), код приложения одинаков.

### Классовый и фасадный варианты

`Protocol::define('samp')` обслуживается через `__callStatic`: у наследника `define()` обычный метод
без аргументов, и PHP не позволяет объявить в родителе static `define()` с другой сигнатурой.
`define()` в классах-схемах (`extends BinarySchema`) возвращает `Datagram`.