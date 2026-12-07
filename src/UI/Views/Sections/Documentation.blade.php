<style>
.doc-block {
    width: 33%;
    background-color: var(--contrast-muted);
    padding: 20px;
    margin-top: 10px;
    margin-left: 20px;
    p {
        font-size: 28px;
        /*color: var(--accent);*/
        user-select: none;
    }
    .links {
        display: flex;
        flex-direction: column;
        margin-top: 10px;
        font-weight: bold;
        font-family: var(--font-default);
        a:hover{
            color: var(--accent);
            transition: 0.2s ease;
        }
    }
}
.full {
    cursor: pointer;
    transition: 0.2s ease;
    &:hover{
        color: var(--accent);
        transition: 0.2s ease;
    }
}
</style>

<div class="container mt-10">
    <h1>
        Документация.
    </h1>

    <div class="flex mt-10">
        <div class="doc-block">
            <p>Рантайм</p>
            <div class="links">
                <a href="">PHP-FPM</a>
                <a href="">Swoole</a>
            </div>
        </div>
        <div class="doc-block">
            <p>Контейнер</p>
            <div class="links">
                <a href="">ServiceContainer</a>
                <a href="">ServiceProvider</a>
                <a href="">Facade</a>
            </div>
        </div>
        <div class="doc-block">
            <p>Диагностика</p>
            <div class="links">
                <a href="">Метрики нагрузок</a>
                <a href="">Обработчик ошибок</a>
                <a href="">Функции для дампа</a>
            </div>
        </div>
    </div>

    <div class="flex mt-2">
        <div class="doc-block">
            <p>Данные</p>
            <div class="links">
                <a href="">Collection</a>
                <a href="">Transfer</a>
            </div>
        </div>
        <div class="doc-block">
            <p>HTTP</p>
            <div class="links">
                <a href="">Controller</a>
                <a href="">Request</a>
                <a href="">Firewall</a>
                <a href="">ResourceAPI</a>
            </div>
        </div>
        <div class="doc-block">
            <p>DB</p>
            <div class="links">
                <a href="">Model</a>
                <a href="">Migration</a>
                <a href="">Seeder</a>
                <a href="">Factory</a>
            </div>
        </div>
    </div>

{{--    <div class="flex mt-2">--}}
{{--        <div class="doc-block">--}}
{{--            <p>Защита</p>--}}
{{--            <div class="links">--}}
{{--                <a href="">Guard</a>--}}
{{--                <a href="">Gate</a>--}}
{{--                <a href="">Policy</a>--}}
{{--                <a href="">Role</a>--}}
{{--                <a href="">Permission</a>--}}
{{--                <a href="">CORS</a>--}}
{{--            </div>--}}
{{--        </div>--}}
{{--        <div class="doc-block">--}}
{{--            <p>Отображение</p>--}}
{{--            <div class="links">--}}
{{--                <a href="">Console</a>--}}
{{--                <a href="">View</a>--}}
{{--                <a href="">SSG</a>--}}
{{--                <a href="">Переводы</a>--}}
{{--            </div>--}}
{{--        </div>--}}
{{--        <div class="doc-block">--}}
{{--            <p>Сообщения</p>--}}
{{--            <div class="links">--}}
{{--                <a href="">Queue</a>--}}
{{--                <a href="">Notifications</a>--}}
{{--            </div>--}}
{{--        </div>--}}
{{--    </div>--}}

    <a class="full mt-5" style="font-weight: bolder; font-size: 22px; display: flex; justify-content: center; align-items: center">
        Смотреть все
        <span class="mt-1 ml-2 fa fa-arrow-right"></span>
    </a>
</div>