<?php

declare(strict_types=1);

use Modules\Admin\Plugins\Plugin;
use Modules\Admin\Plugins\Workspace\LayoutManager;
use Modules\Admin\Plugins\Workspace\Workspace;

function fake_plugin(): Plugin
{
    return new class extends Plugin
    {
        public function id(): string { return 'fake'; }
        public function label(): string { return 'Fake'; }
        public function icon(): string { return 'fa-solid fa-bug'; }
        public function routes(): void {}
        public function workspace(): Workspace
        {
            return Workspace::make()
                ->tab('a', 'A', 'i', [['id' => 'w1', 'title' => 'W1'], ['id' => 'w2', 'title' => 'W2']])
                ->tab('b', 'B', 'i', [['id' => 'w3', 'title' => 'W3']]);
        }
    };
}

it('drops unknown tabs and widgets and appends missing ones', function () {
    $layout = LayoutManager::sanitize(fake_plugin(), ['t' => ['b', 'ghost'], 'h' => ['ghost'], 'w' => ['a' => ['o' => ['w2', 'nope'], 'h' => ['nope']]]]);

    expect($layout['t'])->toBe(['b', 'a']);
    expect($layout['h'])->toBe([]);
    expect($layout['w']['a']['o'])->toBe(['w2', 'w1']);
    expect($layout['w']['a']['h'])->toBe([]);
});

it('never hides every tab', function () {
    $layout = LayoutManager::sanitize(fake_plugin(), ['t' => ['a', 'b'], 'h' => ['a', 'b']]);

    expect($layout['h'])->toBe([]);
});

it('rejects ids that are not plain identifiers', function () {
    $layout = LayoutManager::sanitize(fake_plugin(), ['t' => ['a"><script>', 'b'], 'h' => [['x']]]);

    expect($layout['t'])->toBe(['b', 'a']);
});
