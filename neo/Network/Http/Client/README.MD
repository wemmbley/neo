# HttpClient: запросы на сторонние сервисы

HTTP-клиент в стиле Laravel (`Http::`), построенный **только на ext-curl**. Ни Guzzle, ни потоков PHP.

Главное требование: **статус ответа всегда настоящий**. Если сервер сказал 404, клиент не вернёт 200.
Если определить статус однозначно нельзя, клиент бросает исключение, а не угадывает.

## Быстрый старт

```php
use Neo\Network\Http\Client\Facades\Http;

$response = Http::baseUrl('https://api.example.com')
    ->withToken($token)
    ->acceptJson()
    ->timeout(5)
    ->retry(3, 200)
    ->post('/orders', ['sku' => 'A1', 'qty' => 2]);

$response->status();        // 201
$response->successful();    // 2xx
$response->failed();        // 4xx или 5xx
$response->json('id');      // точечная нотация
$response->throw();         // 4xx/5xx → RequestException
```

Провайдер `HttpClientServiceProvider` и алиас `Http` уже добавлены в `app/Config/App.php`.
Настройки по умолчанию: `neo/Network/HttpClient/config.php` (опубликовать: `app/Config/HttpClient.php`).

## Какие ошибки как проявляются

| Ситуация                                        | Что происходит                                             |
|-------------------------------------------------|-------------------------------------------------------------|
| Сервер ответил 4xx/5xx                          | Обычный `Response` (`failed() === true`); с `throw()` это `RequestException` |
| Нет ответа: DNS, отказ, TLS, обрыв              | `ConnectionException` (`$e->curlErrno`)                    |
| Таймаут                                         | `TimeoutException` (наследник `ConnectionException`)       |
| Слишком много редиректов                        | `TooManyRedirectsException`                                |
| Статус неоднозначен, нет статус-строки, мусор   | `InvalidResponseException`                                 |
| Тело больше `maxResponseSize()` / не записалось на диск | `HttpClientException`                              |

Если нужно, чтобы любая 4xx/5xx была исключением везде, поставьте `'throw' => true` в конфиге.
Строгая проверка контракта (ровно 201, а 200 это ошибка): `$response->throwUnlessStatus(201)`.

## Почему статусу можно верить

1. `CURLOPT_FAILONERROR` выключен, и пользовательские `withCurlOptions()` его включить не могут.
   Иначе cURL на 4xx возвращает `false` без тела.
2. Итоговый статус берётся из **последнего** блока заголовков со статусом ≥ 200. В одном обмене бывают
   `100 Continue`, `103 Early Hints`, ответ прокси на `CONNECT` (`200 Connection established`):
   разбор «первой статус-строки» принимает их за ответ.
3. Этот статус сверяется с `CURLINFO_RESPONSE_CODE`, который сообщает сам cURL. Расхождение или
   отсутствие статус-строки это `InvalidResponseException`.
4. Редиректы идут вручную: на каждом шаге новый запрос с правильным методом. Статус принадлежит
   последнему ответу. `Authorization`/`Cookie` не уходят на другой сервер.
5. Любой сбой cURL это исключение. Статуса `0` в ответах не бывает.

## Возможности

```php
Http::asForm()->post($url, $data);                 // application/x-www-form-urlencoded
Http::attachFile('doc', $path)->post($url, $data); // multipart/form-data
Http::withBody($xml, 'application/xml')->post($url);
Http::withQueryParameters(['v' => 2])->get($url, ['q' => 'abc']);
Http::sink($path)->get($url);                      // скачать в файл (только 2xx, атомарно через .part)
Http::withoutRedirecting()->get($url);             // 3xx вернётся как есть
Http::withBasicAuth($u, $p) / withDigestAuth($u, $p) / withCookies([...]);
Http::withProxy('http://proxy:3128') / withoutProxy();
Http::maxResponseSize(1_000_000);                  // потолок тела в памяти

$results = Http::pool([                            // одновременно (в Swoole корутины)
    'a' => fn ($http) => $http->get('https://a.test'),
    'b' => fn ($http) => $http->get('https://b.test'),
]);                                                // сбой одного не отменяет остальные: на его месте исключение
```

**retry(times, sleepMs, when, throw)**: повторяются сбои соединения и 429/5xx/408/425. Неидемпотентные
POST/PATCH повторяются только при 429 и при сбое до соединения, чтобы не создать дубликат. Правило можно
заменить своим `$when`.

## Тесты и fake

```php
Http::fake([
    'api.example.com/users/*' => Http::response(['id' => 1], 201),
    'api.example.com/boom'    => Http::response('', 500),
    '*'                       => Http::sequence()->push('', 503)->push(['ok' => true]),
]);

Http::assertSent(fn ($request, $response) => $request->method === 'POST' && $request->data()['sku'] === 'A1');
Http::preventStrayRequests();
```

Тесты модуля (`php cli test neo/Network/HttpClient`) ходят в настоящую сеть на localhost: `php -S` и
сырой TCP-сервер с заготовленными кривыми ответами (100 Continue перед 404, обрыв тела, CONNECT-туннель).

## Swoole

- `CurlTransport` без состояния: на каждый запрос свой handle, один экземпляр можно использовать из любого числа корутин.
- Чтобы запросы не блокировали воркер, нужен хук cURL. Набор `hook_flags` по умолчанию в `app/Config/Runtime.php` (`null`) его включает (`HOOK_ALL` без файловых).
- `Http::pool()` выполняется через `AsyncIO::all()`: в Swoole параллельно, в обычном PHP по очереди.
- Хук cURL в Swoole должен быть «нативным» (Swoole 5.1+/6, OpenSwoole 22+): в старых сборках эмуляция
  cURL поддерживала не все `CURLOPT_*`. Клиент это переживёт без неверного статуса: если колбэки заголовков не вызовутся,
  будет `InvalidResponseException`, а не «200».
