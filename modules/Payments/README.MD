# Payments

Универсальный контракт приёма платежей для модулей Neo. Модуль не знает, за что именно платит пользователь: магазин, подписка, membership, цифровой продукт или произвольная бизнес-операция передают ему платёжный запрос и получают нормализованный результат.

## Архитектура

`PaymentManager` выбирает драйвер по `PAYMENT_DRIVER` либо по явному имени. Все драйверы реализуют `PaymentDriverContract::pay(PaymentRequest): PaymentResult`.

- `PaymentRequest` — универсальное описание платёжной операции: сумма, валюта, описание, URL возврата и webhook, внешний reference и metadata. Это не заказ и не сущность магазина; вызывающий модуль сам связывает результат со своей бизнес-сущностью.
- `PaymentResult` — нормализованный результат создания платежа: драйвер, статус, идентификатор, URL оплаты и исходный ответ провайдера.
- `PaymentManager` — фабрика/реестр драйверов и точка выбора реализации.
- `PaymentsServiceProvider` — регистрирует конфигурацию, менеджер и CLI-команду.
- `PaymentSandboxServer` — отдельный локальный HTTP-сервер сценариев. Он не использует боевые драйверы и не имеет доступа к их HTTP-клиентам или токенам.

Модуль подключается через `Modules\Payments\PaymentsServiceProvider` в `app/Config/App.php`.

## Драйверы

| Ключ | Реализация | Состояние |
|---|---|---|
| `sandbox` | Локальный сервер сценариев | Реализован |
| `mono` | Monobank acquiring API | Реализован: создание инвойса |
| `nova` | NovaPay | Заглушка |
| `w4p` | WayForPay | Заглушка |
| `fondy` | Fondy | Заглушка |

По умолчанию используется `sandbox`.

## Конфигурация

Добавить в `.env`:

```dotenv
PAYMENT_DRIVER=sandbox
PAYMENT_CURRENCY=UAH
PAYMENT_REDIRECT_URL=http://localhost/payment/complete
PAYMENT_WEBHOOK_URL=http://localhost/payment/webhook

# Локальная песочница
PAYMENT_FAKE_SERVER_HOST=127.0.0.1
PAYMENT_FAKE_SERVER_PORT=9953
PAYMENT_SANDBOX_URL=http://127.0.0.1:9953

# Боевой MonoPay
PAYMENT_URL=https://api.monobank.ua
PAYMENT_TOKEN=
PAYMENT_TIMEOUT=15
```

`PAYMENT_URL` и `PAYMENT_TOKEN` используются только соответствующим боевым драйвером. Sandbox использует отдельный `PAYMENT_SANDBOX_URL`. Не задавайте `PAYMENT_URL` как адрес локальной песочницы.

## Подключение модуля

В `app/Config/App.php` добавить провайдер:

```php
\Modules\Payments\PaymentsServiceProvider::class,
```

## Создание платежа

Сумма задаётся целым числом в минимальных единицах валюты: для UAH это копейки. `Payment::make()` берёт валюту, redirect URL и webhook URL из конфигурации; значения можно переопределить в массиве параметров (`currency`, `redirect_url`, `webhook_url`, `description`, `reference`, `metadata`). Конвертация из денежных значений — ответственность вызывающего бизнес-модуля или отдельного денежного объекта.

```php
use Modules\Payments\Facades\Payment;

$request = Payment::make(90000, [
    'description' => 'Доступ к membership',
    'reference' => 'membership-42',
]);

$result = Payment::pay($request);
// $result->paymentUrl — куда перенаправить пользователя
// $result->paymentId  — идентификатор операции у провайдера
// $result->status     — нормализованный статус
```

Явный выбор драйвера:

```php
$result = Payment::pay($request, 'mono');
// или
$result = Payment::driver('mono')->pay($request);
```

Для сценария, определённого приложением, можно использовать `PaymentManager` напрямую:

```php
$result = kernel(\Modules\Payments\PaymentManager::class)
    ->pay($request, 'sandbox');
```

## Локальная песочница

Запуск отдельного HTTP-сервера:

```bash
php cli serve:payment-sandbox
php cli serve:payment-sandbox --host=127.0.0.1 --port=9953
```

Проверка доступности: `GET http://127.0.0.1:9953/health`.

Клиент Sandbox отправляет `POST /api/payments` с объектом `payment`. Сервер возвращает успешный сценарий по умолчанию. Для воспроизведения произвольного ответа передайте в `PaymentRequest::metadata` ключ `sandbox`:

```php
$request = Payment::make(12500, [
    'metadata' => [
        'sandbox' => [
            'http_status' => 200,
            'response' => [
                'status' => 'declined',
                'payment_id' => 'test-001',
                'reason' => 'insufficient_funds',
                'provider_code' => 42,
            ],
        ],
    ],
]);

$result = Payment::pay($request, 'sandbox');
```

Если `response` не задан, сервер сформирует стандартный объект. Поле `status` позволяет быстро задать статус (`succeeded`, `pending`, `declined` и т. п.), `payment_id` и `payment_url` — свои идентификаторы и ссылки. `http_status` задаёт HTTP-статус ответа.

Сервер возвращает пользовательский JSON-объект как есть. Для получения нормализованного `PaymentResult` SandboxDriver читает из ответа поля `status`, `payment_id`, `payment_url`; полный ответ остаётся в `raw`.

### Граница безопасности Sandbox / Live

Сценарий `metadata.sandbox` сериализуется только `SandboxDriver`. `MonoDriver` собирает тело запроса заново из разрешённого списка полей API (`amount`, `ccy`, redirect/webhook URL и merchant reference) и никогда не сериализует `metadata`, `scenario`, произвольный ответ или подставленные HTTP-коды. Sandbox-сервер — отдельный процесс и не маршрутизирует запросы к банкам.

Таким образом, модификация тестового ответа не может превратиться в модифицированный запрос к боевому API при выборе `mono`.

## Вебхуки и события

Бизнес-модуль принимает вебхук по собственному маршруту и проверяет подпись/подлинность согласно выбранному провайдеру. После проверки он может публиковать события через Event Dispatcher Neo:

- `payment.webhook` — входящее уведомление провайдера;
- `payment.created` — автоматически отправляется после успешного создания платёжной сессии; слушатель получает `PaymentRequest` и `PaymentResult`;
- `payment.finished` — событие для подтверждённого вебхука; автоматическая проверка вебхуков пока не входит в текущую реализацию.

Сам факт возврата пользователя на `redirectUrl` не означает успешную оплату. Источник подтверждения — проверенный webhook или серверная проверка статуса у провайдера. Контракт `PaymentDriverContract` на текущем этапе описывает создание платежа; проверка статуса, возвраты, отмены и подписи вебхуков могут добавляться отдельными контрактами без привязки к Shop/CMS.

## Текущие ограничения

- MonoPay реализует только создание платёжного инвойса; проверка статуса и подписи вебхука ещё не реализованы.
- NovaPay, WayForPay и Fondy пока представлены явными заглушками.
- Sandbox предназначена для локальной разработки и не должна публиковаться в интернет или использоваться для реальных платежей.
- Суммы передаются в минимальных единицах валюты; округление и форматирование не входят в платёжный контракт.
