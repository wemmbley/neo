<img src="./docs/Images/Neo.png">

# Neo PHP Framework

Ядро синхронного приложения для PHP с возможностью асинхронности.
Использует PHP 8.5+. Задумка в том, чтобы мочь делать маленькие
приложения без боли, с опцией того, что они могут стать монстрами.
Акцент и упор сделан на быстрый старт и быстрый рост без боли.

<br>
<img style="border-radius: 20px; filter: drop-shadow(0 0 12px rgba(168, 85, 247, 0.8))" src="./docs/Images/Screenshot.png">

# Расширения

## Первый эшелон.

## ⚙️⛓️‍Runtime
- Базовый рантайм синхронного PHP по умолчанию.
- Swoole Runtime: 'php cli serve:swoole'.
- Возможность делать другие async рантаймы.
- Coroutines, Background, Streaming, Threads.
- State Reset, Context, Async IO, DB Pool.

## 🏗️🧱Foundation
- Автозагрузчик классов и файлов.
- Автоматическая проверка версии PHP и пакетов.
- Конфигурации в массиве и хелпер `config()`/`env()`.
- ServiceProvider, ServiceContainer, Facade.
- Observer, EventListener, EventDispatcher.

## 🩺🩸Diagnostic
- Встроенный тестировщик `php cli test`.
- Встроенный дампер `dd()`/`dump()`.
- Профилировщик с замерами `profiler()`.
- Логирование данных фасадом `Log::`
- Универсальный web-Exception Handler.
- Метрики нагрузок: `php cli serve:monitor`

## Второй эшелон.

## 💾📂Information
- Файловое хранилище через фасад `Storage::`.
- Медиабиблиотека: файлы моделей, коллекции.
- Полнотекстовый морфологический поиск через `Search::`.
- Реляционное хранилище, миграции, фабрики, сидеры.
- DTO, DataMapper, Validator в одном лице: `Transfer`.
- Универсальное сессионное хранилище: `Session::`.
- Лёгкий доступ к браузерным кукам: `Cookie::`.
- Специальный фасад для даты и времени `Chronos::`.
- Обёртка над массивами фасадом `Collection::`.
- Универсальный Markdown парсер `Markdown::`.

## 🗺️🌐Network
- Маршрутизатор HTTP-запросов `Route::`.
- Middleware, Request, Response, Controller.
- HTTP-клиент для запросов на сторонние сервисы.
- UDP-клиент: Datagram Request-Response-Header.
- UDP-сервер: можно делать STUN/TURN и другое.
- Автоматическая генерация API: `ResourceAPI`.
- Автоматическая API-документация: `/docs/api`.
- Сортировка, фильтрация, пагинация `ResourceAPI`.

## 🔒🔑Security
- Идентификация, аутентификация, авторизация.
- Roles, Permissions, Guard, Policy, Gate.
- CSRF-защита пользовательских форм.
- XSS-защита, фасад `Crypt::`, CORS.
- Встроенные валидаторы `Validate::`, `Rule::`.

## Вспомогательный эшелон.

## 🌆🌇Presentation
- Консоль приложения и отдельные команды `php cli`.
- Универсальный шаблонизатор HTML `View::`.
- Файловые языки через функцию `__()`.
- Генерация писем через встроенный шаблонизатор.

## 📬📭Messaging
- Jobs, Queue, Notifications, Publish-Subscriber.
- Отправка писем на почту через фасад `Mail::`
- Репортинг логов в разные каналы: file, Telegram.
- Scheduler, Broadcasting

# Модули

Следующие системы являются не обязательными и включаются отдельно,
чтобы не нагружать основной контейнер зависимостями.

## 🛡️🛠️Administration
- Отдельная роль для администраторов.
- Dashboard, Widget, DataTable.
- Create, Read, Update, Delete, List.

## 💰💸Payment
- Возможность проводить оплаты. 
- Тестовый фейк-сервер для оффлайн-оплат.
- Базовые украинские драйвера оплат.

## 📢📝CMS (в будущем)
- Требует модуль Administration.
- Pages, Taxonomies, Tags, Categories.
- Menu, Comments, Posts, Templates.
- Система полнотекстового поиска.
- Аналитика пользователей и ссылок.
- SEO, meta-поля, URL-Permalinks.

## 🛒🏷️eCommerce (в будущем)
- Требует модули Administration, CMS.
- Products, Orders, Checkout, Stock.
- Variants, Payments, Shipping, Cart.
- Promotions, Coupons, Banners.
