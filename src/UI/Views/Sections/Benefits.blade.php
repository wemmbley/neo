<style>
    .benefits-menu {
        margin-top: 20px;
        a {
            cursor: pointer;
            display: flex;
            align-items: center;
            height: 40px;
            padding-left: 10px;
            border-left: 8px solid var(--accent-muted);
            transition: 0.2s ease;
            &.active, &:hover {
                border-left: 8px solid var(--accent);
                color: var(--accent);
                transition: 0.2s ease;
            }
            &:not(.active) {
                color: var(--text-muted-2);
                font-weight: bold;
                &:hover {
                    border-left: 8px solid var(--accent);
                    color: var(--accent);
                    transition: 0.2s ease;
                }
            }
        }
    }
    .panel {
        display: none;
    }
    .code {
        background-color: var(--text-half);
        padding: 0 4px;
        border-radius: 5px;
        margin: 0 3px;
    }
    .glow {
        border-radius: 8px;
        border: solid 2px var(--accent-muted);
    }
</style>

<template id="benefits">
    <div class="container mt-10">
        <h1>
            Возможности.
        </h1>
        <div class="half-container">
            <p class="mt-5 pr-10">
                Neo рассчитан на приложения <span class="underline">любой сложности</span>:
                от <span class="underline">UDP-сервера</span> до микросервисного
                <span class="underline">SaaS</span>.
            </p>
        </div>
        <div class="flex mt-5">
            <div class="half-container mt-5" style="max-width: 220px">
                <nav class="benefits-menu flex flex-col font-bold max-w[120px]">
                    <a class="active" data-to="routing">Маршрутизация</a>
                    <a data-to="controllers">Контроллеры</a>
                    <a data-to="view">Шаблонизация</a>
                    <a data-to="models">База данных</a>
                    <a data-to="container">Контейнер</a>
{{--                    <a data-to="transfer">Транспортировка</a>--}}
                    <a data-to="profiling">Профилирование</a>
                    <a data-to="protection">Протекция</a>
                    <a data-to="api">API</a>
                </nav>
            </div>
            <div class="half-container">
                <div class="mt-10">
                    <div class="panel" id="api">
                        <p class="mb-4 mt-2">
                            API.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Бывает так, что мы не хотим использовать
                            приложение как web-интерфейс, и нам всего-лишь
                            нужен API. Для этого у нас есть автогенератор
                            и API, и документации к нему в браузере!
                        </p>
                        <pre w-code="{ lang: 'php', code: api }"></pre>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Такая запись автоматически создаёт RESTful
                            ендпоинт и генерирует документацию для него
                            по роуту <span class="code">/docs</span>!
                        </p>
                        <p class="mb-4 mt-2">
                            Демонстрация.
                        </p>
                        <w-image
                                url="{{ resource('Images/API.webp') }}"
                                class="w-150 h-80 rounded glow"
                                :alt="api image">
                        </w-image>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Для более тонкой настройки, скажем, для
                            добавления <span class="code">DELETE</span> операции и других,
                            необходимо явно разрешить их в классе
                            ресурса!
                        </p>
                        <p class="mb-4 mt-2">
                            Использование на клиенте.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Мы подготовили специальный синтаксис
                            прямо для вашего клиента на JS!
                        </p>
                        <pre w-code="{ lang: 'php', code: jsModel }"></pre>
                    </div>
                    <div class="panel" id="container">
                        <p class="mb-4 mt-2">
                            Контейнер.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Очень сложно управлять зависимостями
                            приложения, если оно не следует паттерну <span class="underline">IoC</span>.
                            Мы же реализовали его на полную катушку!
                        </p>
                        <pre w-code="{ lang: 'php', code: container }"></pre>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Теперь мы можем элементарно вызывать готовый,
                            заранее созданный класс в любом месте приложения!
                        </p>
                        <pre w-code="{ lang: 'php', code: containerUse }"></pre>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Либо даже использовать его внутри контроллеров
                            и других сервисов, загружаемых внутри контейнера!
                        </p>
                        <pre w-code="{ lang: 'php', code: containerUse2 }"></pre>
                        <p class="mb-4 mt-2">
                            Фасады.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Фасад - это синтаксический сахар, если мы хотим
                            получить доступ к объекту из контейнера через
                            статический прокси. Вместо new <span class="code">X()->method()</span>;
                            станет <span class="code">X::method()</span>!
                        </p>
                        <pre w-code="{ lang: 'php', code: facade }"></pre>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Теперь мы получаем статический доступ к объекту!
                        </p>
                        <pre w-code="{ lang: 'php', code: facadeUse }"></pre>
                    </div>
                    <div class="panel" id="controllers">
                        <p class="mb-4 mt-2">
                            Контроллеры.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Контроллер - входная точка в маршрут!
                            И в нашем случае - он способен на многое!
                        </p>
                        <pre w-code="{ lang: 'php', code: controller }"></pre>
                        <p class="mb-4 mt-2">
                            Валидация.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Валидацию можно вынести в отдельный класс!
                        </p>
                        <pre w-code="{ lang: 'php', code: controllerRequest }"></pre>
                        <p class="mb-4 mt-2">
                            Использование.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            А затем использовать!
                        </p>
                        <pre w-code="{ lang: 'php', code: controllerRequestUse }"></pre>
                    </div>
                    <div class="panel" id="protection">
                        <p class="mb-4 mt-2">
                            Протекция.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Очень частая история, когда только выкатили
                            приложение в прод, как вдруг его начинают
                            спамить и флудить бесконечными HTTP-запросами!
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Для этого в Neo встроен базовый протокол
                            защиты от DDoS на уровне nginx, а затем
                            на уровне самого приложения!
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            За одну секунду мы можем перевести приложение
                            в аварийный режим, где от каждого пользователя
                            затребуется авторская капчка из 4-х букв!
                        </p>
                        <pre w-code="{ lang: 'env', code: ddos }"></pre>
                    </div>
                    <div class="panel" id="routing">
                        <p class="mb-4 mt-2">
                            Маршрутизация.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Neo позволяет гибко настраивать маршрутизацию
                            Вашего приложения: каждый маршрут под контролем!
                        </p>
                        <pre w-code="{ lang: 'php', code: router }"></pre>
                        <p class="mb-4 mt-2">
                            Файрвол.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Для фильтрации нежелательного трафика мы с
                            легкостью можем настроить свой собственный
                            файрвол!
                        </p>
                        <pre w-code="{ lang: 'php', code: firewall }"></pre>
                    </div>
                    <div class="panel" id="view">
                        <p class="mb-4 mt-2">
                            Шаблонизация.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Гибкий шаблонизатор, позволяющий легко добавлять
                            собственные директивы, если это нужно!
                        </p>
                        <pre w-code="{ lang: 'blade', code: blade }"></pre>
                        <p class="mb-4 mt-2">
                            Фреймворки.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Никаких проблем с интеграцией сторонних фронт-енд решений!
                        </p>
                        <pre w-code="{ lang: 'blade', code: wex }"></pre>
                    </div>
                    <div class="panel" id="models">
                        <p class="mb-4 mt-2">
                            Модели.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Разработчики Neo понимают, что главное, что чаще всего
                            использует разработчик - это Модели! Именно поэтому мы
                            подготовили для Вас элегантнейший синтаксис!
                        </p>
                        <pre w-code="{ lang: 'php', code: model }"></pre>
                        <p class="mb-4 mt-2">
                            Фабрики.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Для удобства интеграции тестовых данных были
                            сделаны удобные фабрики Вашу модель!
                        </p>
                        <pre w-code="{ lang: 'php', code: factory }"></pre>
                        <p class="mb-4 mt-2">
                            Миграции.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Декларативные миграции позволяют Вам обьявить,
                            изменить и забыть! Не нужно теперь следить
                            за всеми обьявлениями! Структура полностью
                            декларативная!
                        </p>
                        <pre w-code="{ lang: 'php', code: migration }"></pre>
                        <p class="mb-4 mt-2">
                            Откаты.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Бывает так, что Вам необходимо откатить последние
                            изменения! В Neo предусмотрен точечный откат
                            ровно последней миграции!
                        </p>
                        <pre w-code="{ lang: 'php', code: rollback }"></pre>
                        <p class="mb-4 mt-2">
                            Накаты.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Если вдруг Вам потребовалось обновить состояние
                            базы данных, наш декларативный мигратор сделает
                            всё за Вас: удалит ненужное, накатит нужное!
                        </p>
                        <pre w-code="{ lang: 'php', code: rollfront }"></pre>
                    </div>
                    <div class="panel" id="profiling">
                        <p class="mb-4 mt-2">
                            Профилирование.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Neo позволяет делать тонкую отладку Вашего приложения.
                            Благодаря встроенным инструментам профилировщика, Вы
                            сразу найдёте узкие места Вашего приложения.
                        </p>
                        <p class="mb-4 mt-2">
                            Базовый инструментарий разработчика.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <pre w-code="{ lang: 'php', code: dumper }"></pre>
                        <p class="mb-4 mt-2">
                            Отдельный сервис мониторинга.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Запускается через
                            <span class="code">php cli serve:monitor</span> и отображается
                            в админке по URL'у <span class="code">/admin</span>, если у Вас установлен
                            модуль <span class="code">Admin</span>.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <w-image
                            url="{{ resource('Images/Performance.webp') }}"
                            class="w-150 h-80 rounded glow"
                            :alt="performance image">
                        </w-image>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Позволяет отслеживать <span class="underline">
                            отдельные процессы</span> системы и их
                            <span class="underline">нагруженность</span>
                            в рамках Neo. Мониторинг
                            <span class="underline">всех SQL-запросов</span>,
                            чтобы наблюдать за <span class="underline">узким горлышком</span>.
                            Список <span class="underline">самых медленных маршрутов</span> сервера.
                        </p>
                        <p class="mb-4 mt-2">
                            Тонкий профилировщик контейнера.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Если у Вас установлено расширение
                            <span class="underline">XHProf</span>, то Вы получаете
                            не только <span class="underline">список всех зависимостей
                            </span> контейнера Neo и <span class="underline">скорость их загрузки</span>, но и полный цикл вызова с потреблением
                            ОЗУ и ЦП!
                        </p>
                        <w-image
                                url="{{ resource('Images/Exception.webp') }}"
                                class="w-150 h-80 rounded glow"
                                :alt="performance image">
                        </w-image>
                        <p class="mb-4 mt-2">
                            Отладочная панель.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Добавляет вниз сайта удобную панель отладки для web-режима.
                        </p>
                        <w-image
                                url="{{ resource('Images/Debugbar.webp') }}"
                                class="w-150 h-80 rounded glow"
                                :alt="performance image">
                        </w-image>
                    </div>
                    <div class="panel" id="transfer">
                        <p class="mb-4 mt-2">
                            Транспортировка.
                        </p>

                        <p class="mb-4 mt-2">
                            Проблема.
                        </p>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Представим, что нам приходит такой массив.
                            Как нам его отвалидировать, а в идеале
                            ещё и объектом его сделать!?
                        </p>
                        <pre w-code="{ lang: 'php', code: transferUse }"></pre>

                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p class="mb-4 mt-2">
                            Решение.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Приложениям всегда сложно гарантированность и сохранность
                            входящих и исходящих данных. Neo берёт эту опцию на себя,
                            реализуя свой собственный паттерн проектирования <span class="code">Transfer</span>
                        </p>
                        <pre w-code="{ lang: 'php', code: transfer }"></pre>
                        <hr style="border-color: var(--text-half); margin-bottom: 12px">
                        <p class="mb-4 mt-2">
                            Использование.
                        </p>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            Теперь мы можем обращаться к массиву как к объекту!
                        </p>
                        <pre w-code="{ lang: 'php', code: transferUse2 }"></pre>
                        <p style="font-size: 16px" class="mb-4 mt-2">
                            И он там гарантированно будет! За раз мы избавились
                            от необходимости вложенных <span class="code">isset()</span>, от <span class="code">DataMapper</span> и
                            от <span class="code">DTO</span>!
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    WexCode.install(Wex);

    const ddos = String.raw`
DDOS_EMERGENCY=critical # Или warning, а так же none чтобы отключить.
    `;

    const jsModel = String.raw`
$model.get('users').filter('email').sort('user.post:asc');
    `;

    const facade = String.raw`
#[FacadeOf(LogManager::class)]
class Log extends Facade {}
    `;

    const facadeUse = String.raw`
Log::error('myMessage');
    `;

    const api = String.raw`
// Обьявляем маршрут
Route::resource(UserResourceAPI::class);

// Обьявляем пустой класс
class UserResourceAPI extends ResourceAPI
{

}
    `;

    const container = String.raw`
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->singleton(AbstractContract::class, function {
            $concrete = new MyConcreteClass(...$params);

            return $concrete;
        });
    }
}
    `;

    const containerUse = String.raw`
app()->make(AbstractContract::class);
    `;

    const containerUse2 = String.raw`
function index(AbstractContract $concrete)
{
    $concrete->testMethod();
}
    `;

    const controller = String.raw`
class HomeController
{
    public function render()
    {
        request()->validate([
            'name' => 'string|max:64',
            'email' => 'email|unique:users.email',
        ]);

        return view('Home');
    }
}
    `;

    const controllerRequest = String.raw`
class HomeRequest extends Transfer implements Request
{
    #[Rule('string|max:64')]
    public string $name;

    #[Rule('email|unique:users.email')]
    public string $email;
}
    `;

    const controllerRequestUse = String.raw`
class HomeController
{
    public function render(HomeRequest $request)
    {
        return view('Home');
    }
}
    `;

    const transfer = String.raw`
class CacheTransfer extends Transfer
{
    public bool $enabled = false;
    public bool $validate = true;
    public string $strategy = 'directive';
    public string $path = '';
    public int $lifetime = 0;

    public function validateStrategy(Rule $rule): Rule
    {
        return $rule->string()->custom(function (string $attribute, string $value, Closure $fail): void {
            if (!in_array($value, ['full', 'directive'], true)) {
                $fail(":attribute: допустимо только full или directive, получено «{$value}»");
            }
        });
    }

    public function validatePath(Rule $rule): Rule
    {
        $rule = $rule->string();

        return $this->enabled
            ? $rule->notEmpty()->writable()
            : $rule;
    }

    public function validateLifetime(Rule $rule): Rule
    {
        return $rule->custom(function (string $attribute, int $value, Closure $fail): void {
            if ($value < 0) {
                $fail(':attribute: не может быть отрицательным');
            }
        });
    }
}
`;

    const transferUse = String.raw`
$cacheTransfer = new CacheTransfer([
    'default' => 'file',
    'prefix'  => 'neo',
    'stores'  => [
        'array' => ['driver' => 'array'],
        'file'  => ['driver' => 'file', 'disk' => 'local', 'directory' => 'cache'],
    ],
]
    `;

    const transferUse2 = String.raw`
echo $cacheTransfer->stores->array;
    `;

    const router = String.raw`
Route::prefix('/api', function() {
    Route::prefix('/v1', function() {
        Route::get('/users', [UserAPIController::class, 'index']);
    });
})->firewall(['api']);
`;
    const firewall = String.raw`
#[FirewallName('api')]
class AuthFirewall
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return response('Unauthorized', 401);
        }

        return $next($request);
    }
}
`;

    const factory = String.raw`
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'email' => Fake::unique()->safeEmail(),
            'email_verified_at' => Chronos::now(),
            'password' => Fake::hashedPassword(),
            'remember_token' => Fake::rememberToken(),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
`;
    const migration = String.raw`
return new class extends Migration
{
    public function table(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('remember_token', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
};
`;

    const rollback = String.raw`
www\neo> php cli migrate:rollback
module::Cms12Translations  [откат батча 10]
    УДАЛИТЬ таблицу cms_translations
Откат возвращает только структуру: данные удалённых колонок и таблиц
не восстанавливаются.

 ВНИМАНИЕ: операции ниже необратимо затрагивают данные или структуру
   УДАЛИТЬ таблицу cms_translations
Продолжить? [y/N]
`;

    const rollfront = String.raw`
www\neo> php cli migrate
module::Cms01Permalinks  [орфан]
    УДАЛИТЬ таблицу permalinks

 В плане есть операции, которые удаляют или переименовывают
данные и структуру:
   УДАЛИТЬ таблицу permalinks

  [y] применить всё, включая удаления (данные удалённых колонок
и таблиц будут потеряны)
  [s] безопасно: применить остальное, без удалений и переименований
(они останутся в БД и будут предложены снова)
  [N] отмена
Выбор [y/s/N]:
`;

    const model = String.raw`
#[HasMany(Post::class)]
#[UseFactory(UserFactory::class)]
#[SoftDeletes]
class User extends Model
{
    #[PrimaryKey]
    public int $id;

    public string $email;

    public string $firstName;

    public string $lastName;

    #[Hidden]
    public string $password;
}
`;

    @verbatim
    const blade = String.raw`
@if(auth()->check())
    <p>Добро пожаловать, {{ auth()->user()->name }}!</p>
@else
    <p>Вы не авторизованы!</p>
@endif
`;
    @endverbatim

    @verbatim
    const wex = String.raw`
<div w-if="tab === 'main'"
    Основной таб. Ваше содержимое: @{{ var }}
</div>
<div w-if="tab === 'secondary'"
    Второстепенный таб.
</div>
    `;
    @endverbatim

    const dumper = String.raw`
dump($yourVariable); // Распечать значение переменной на экран.
dd($yourVariable); // Тоже самое, но остановить приложение.
profiler(); // Распечатать замер зависимостей контейнера.
profiler()->deep(); // Тоже самое, но даст XHProf вывод.
// При APP_DEBUGBAR=true вывод пойдёт в дебагбар.
`;

    $('#benefits')
        .state({
            activeTab: 'routing',
            dumper, router, blade, wex, model,
            factory, migration, rollback, rollfront,
            firewall, transfer, transferUse, transferUse2,
            ddos, controller, container, containerUse,
            containerUse2, controllerRequest, controllerRequestUse,
            api, facade, facadeUse, jsModel,
        })
        .on('$change', function(state) {
            $('.panel').each((i, el) => {
                el.style.display = 'none';
            });
            $('.panel').each((i, el) => {
                if(state.activeTab === el.id) {
                    el.style.display = 'block';
                }
            });
            $('.benefits-menu>a').each((i, el) => {
                el.classList.remove('active');

                if(state.activeTab === el.dataset.to) {
                    el.classList.add('active');
                }
            });
        })
        .on('$mount', function(state) {
            $('.panel').each((i, el) => {
                if(state.activeTab === el.id) {
                    el.style.display = 'block';
                }
            });
        })
        .on('click', 'nav>a', (state) => function(e) {
            state.activeTab = e.target.dataset.to;
        })
        .mount();
</script>