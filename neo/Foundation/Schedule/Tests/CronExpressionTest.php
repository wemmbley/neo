<?php

use Neo\Foundation\Schedule\CronExpression;

describe('Scheduler: cron-выражения', function () {
    it('каждую минуту и по шагу', function () {
        $t = new DateTimeImmutable('2026-12-02 10:15:00');

        expect(CronExpression::isDue('* * * * *', $t))->toBeTrue();
        expect(CronExpression::isDue('*/5 * * * *', $t))->toBeTrue();
        expect(CronExpression::isDue('*/7 * * * *', $t))->toBeFalse();
    });

    it('daily, будни и воскресенье как 0 и 7', function () {
        $wednesday = new DateTimeImmutable('2026-12-02 00:00:00'); // среда
        $sunday = new DateTimeImmutable('2026-12-06 00:00:00');

        expect(CronExpression::isDue('0 0 * * *', $wednesday))->toBeTrue();
        expect(CronExpression::isDue('0 0 * * 1-5', $wednesday))->toBeTrue();
        expect(CronExpression::isDue('0 0 * * 1-5', $sunday))->toBeFalse();
        expect(CronExpression::isDue('0 0 * * 0', $sunday))->toBeTrue();
        expect(CronExpression::isDue('0 0 * * 7', $sunday))->toBeTrue();
    });

    it('считает следующий запуск', function () {
        $from = new DateTimeImmutable('2026-12-02 10:15:30');

        expect(CronExpression::nextRun('30 12 * * *', $from)->format('Y-m-d H:i'))->toBe('2026-12-02 12:30');
        expect(CronExpression::nextRun('0 0 1 * *', $from)->format('Y-m-d H:i'))->toBe('2027-01-01 00:00');
    });

    it('отвергает мусор', function () {
        expect(CronExpression::isValid('* * * *'))->toBeFalse();
        expect(CronExpression::isValid('61 * * * *'))->toBeFalse();
        expect(CronExpression::isValid('*/0 * * * *'))->toBeFalse();
        expect(CronExpression::isValid('0 9 * * mon-fri'))->toBeTrue();
    });
});
