<div class="container mt-10">
    <h1>Neo - полнофункциональный <span class="accent">гибридный</span>
        фреймворк для разработки <span class="accent">web-приложений!</span>
    </h1>
    <div class="flex">
        <div class="half-container">
            <p class="mt-15">Движок позволяет Вам создавать полноценные приложения,
                от <span class="underline">блога</span> до <span class="underline">интернет-магазина</span>!
                Его преимущество в высокой <span class="underline">SEO-оптимизации</span> и
                <span class="underline">производительности</span>!
            </p>
            <div class="flex w-100 ml-auto">
                <a href="/" class="button-secondary mt-10 mr-5">
                    Документация
                </a>
                <a href="/" class="button mt-10">
                    Ознакомиться
                    <span class="fa fa-arrow-right pl-2"></span>
                </a>
            </div>
        </div>
        <template id="performance">
            <div class="half-container">
                <div class="mt-15 ml-15 performance">
                    <nav class="menu tabs cursor-pointer" id="performance-switcher" style="user-select: none">
                        <a w-on="click:setTab('swoole')">Swoole</a>
                        <a w-on="click:setTab('fpm')">PHP-FPM</a>
                    </nav>
                    <div class="tabs-content">
                        <div w-if="currentTab == 'swoole'">
                            <p style="font-size: 16px" class="mb-4 mt-2">
                                Многопоточный режим через Swoole расширение.
                            </p>
                            <table class="pt-2" style="border-collapse: separate; border-spacing: 6px">
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">Neo</p>
                                    </td>
                                    <td>
                                        <div class="progress progress-accent"></div>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">6.600 RPS</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">
                                            Laravel Rust
                                        </p>
                                    </td>
                                    <td>
                                        <div class="progress progress-muted"
                                             style="width: 130px">
                                        </div>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">
                                            3.300 RPS
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">
                                            Laravel Octane
                                        </p>
                                    </td>
                                    <td>
                                        <div class="progress progress-muted"
                                             style="width: 90px">
                                        </div>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">
                                            2.200 RPS
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                        <div id="performance-fpm" w-if="currentTab == 'fpm'">
                            <p style="font-size: 16px" class="mb-4 mt-2">
                                Однопоточный режим через PHP-FPM.
                            </p>
                            <table class="pt-2" style="border-collapse: separate; border-spacing: 6px">
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">Neo</p>
                                    </td>
                                    <td>
                                        <div class="progress progress-accent"></div>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">900 RPS</p>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">
                                            Laravel
                                        </p>
                                    </td>
                                    <td>
                                        <div class="progress progress-muted"
                                             style="width: 130px">
                                        </div>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">
                                            600 RPS
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <td>
                                        <p style="font-size: 16px">
                                            Laravel Rust
                                        </p>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px; margin-left: 12px">
                                            Не поддерживает.
                                        </p>
                                    </td>
                                    <td>
                                        <p style="font-size: 16px">
                                            0
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</div>

<script>
    $('#performance')
        .state({
            currentTab: 'swoole',
        })
        .method('setTab', (state, id) => {
            state.currentTab = id
        })
        .mount();
</script>