<?php

declare(strict_types=1);

use Modules\Admin\Plugins\Analytics\EventStore;

function analytics_dir(): string
{
    $dir = sys_get_temp_dir() . '/neo-analytics-' . bin2hex(random_bytes(4));
    mkdir($dir, 0775, true);

    return $dir;
}

function analytics_batch(string $bid, int $ts, string $type = 'pageview'): array
{
    return ['bid' => $bid, 'site' => 's', 'vid' => 'v1', 'sid' => 's1', 'uid' => null, 'env' => ['vw' => 1280], 'ua' => 'UA', 'events' => [['type' => $type, 'ts' => $ts, 'path' => '/']]];
}

it('expands batch events with the envelope', function () {
    $store = new EventStore(analytics_dir());
    $store->append(analytics_batch('b1', 1_700_000_000_000));

    $events = $store->read(0);

    expect($events)->toHaveCount(1);
    expect($events[0]['sid'])->toBe('s1');
    expect($events[0]['env']['vw'])->toBe(1280);
    expect($events[0])->not->toHaveKey('ip');
});

it('drops duplicate batches by bid', function () {
    $store = new EventStore(analytics_dir());
    $store->append(analytics_batch('same', 1_700_000_000_000));
    $store->append(analytics_batch('same', 1_700_000_000_000));
    $store->append(analytics_batch('other', 1_700_000_001_000));

    expect($store->read(0))->toHaveCount(2);
});

it('returns events in time order and respects from', function () {
    $store = new EventStore(analytics_dir());
    $store->append(analytics_batch('b2', 3_000));
    $store->append(analytics_batch('b1', 1_000));

    expect(array_column($store->read(0), 'ts'))->toBe([1_000, 3_000]);
    expect(array_column($store->read(2_000), 'ts'))->toBe([3_000]);
});
