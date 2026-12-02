<?php

use Neo\Foundation\Queue\Job;
use Neo\Foundation\Queue\Payload;

final class TestPingJob extends Job
{
    public function __construct(public string $text = 'hi') {}

    public function handle(): void {}
}

describe('Queue: подпись задач', function () {
    it('восстанавливает подписанную задачу', function () {
        $payload = Payload::make(new TestPingJob('привет'), 'secret');
        $job = Payload::instantiate(Payload::decode($payload), 'secret');

        expect($job)->toBeInstanceOf(TestPingJob::class);
        expect($job->text)->toBe('привет');
    });

    it('отвергает подмену и чужой ключ', function () {
        $envelope = Payload::decode(Payload::make(new TestPingJob(), 'secret'));

        expect(fn () => Payload::instantiate($envelope, 'other-key'))->toThrow(Throwable::class);

        $envelope['data'] = base64_encode(serialize(new stdClass()));

        expect(fn () => Payload::instantiate($envelope, 'secret'))->toThrow(Throwable::class);
    });
});
