# Admin

Админ-панель Neo на Wex + Quas. Спецификация: docs/Specifications/Admin Specification.md.

* Провайдер: `Neo\Presentation\Admin\AdminServiceProvider` (в `app.providers`), конфиг `app/Config/Admin.php`.
* Ресурсы: `app/Admin/*Resource.php` (наследники `Resource`), дашборд `app/Admin/Dashboard.php`.
* Адрес `/admin`, группа middleware `admin` (сессия, CSRF, лимитер `admin`, `http.admin_rate_limit`).
* Вход: `/admin/login`; доступ у роли `auth.authorization.admin_role`; права записей через Policy модели
  (`viewAny, view, create, update, delete`; `restore`/`forceDelete` проверяются как `delete`).
* Мягкое удаление: `#[SoftDeletes]` на модели + колонка `deleted_at`. Корзина: вкладка «Удалённые»;
  автоочистка через `admin.trash_days` дней (вероятностно при открытии корзины) и `php cli admin:flush [--force] [--expired]`.
* Колонка из связи «к одному»: `Text::make('Статус', 'order.status')`. Связь должна быть объявлена в модели,
  иначе `LogicException` при первом открытии любой страницы админки.
* Фильтры, сортировка и поиск списка: ядро ResourceAPI в процессе (`Query\DataTableQuery`), без HTTP к API.
* Клиент: `public/Resources/JS/admin.js` + плагины Wex рядом (`wex-*.min.js`).
