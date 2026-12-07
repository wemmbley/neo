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
        }
    }
    .panel {
        display: none;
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
                    <a data-to="view">Шаблонизация</a>
                    <a data-to="models">База данных</a>
                    <a data-to="validation">Валидация</a>
                    <a data-to="profiling">Профилирование</a>
                </nav>
            </div>
            <div class="half-container">
                <div class="mt-10">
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
                        <pre w-code="{ lang: 'php', code: dumper }"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    WexCode.install(Wex);

    const router = String.raw`
Route::prefix('/api', function() {
    Route::prefix('/v1', function() {
        Route::get('/users', [UserAPIController::class, 'index']);
    });
})->firewalls(['api']);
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
            firewall,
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