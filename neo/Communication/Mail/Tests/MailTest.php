<?php

use Neo\Communication\Mail\Address;
use Neo\Communication\Mail\Message;
use Neo\Communication\Mail\MimeBuilder;

describe('Mail: адреса и MIME', function () {
    it('разбирает получателей', function () {
        $list = Address::list(['a@example.com' => 'Анна', 'b@example.com']);

        expect($list)->toHaveCount(2);
        expect(Address::list('Иван <ivan@example.com>')[0]->email)->toBe('ivan@example.com');
    });

    it('не пропускает инъекцию заголовков', function () {
        expect(fn () => new Address("a@example.com\r\nBcc: x@evil.test"))->toThrow(InvalidArgumentException::class);
    });

    it('собирает multipart-письмо с кириллицей', function () {
        $message = (new Message())
            ->from('from@example.com', 'Отправитель')
            ->to('to@example.com')
            ->subject('Привет, мир')
            ->html('<p>Текст <b>письма</b></p>');

        $mime = MimeBuilder::build($message);

        expect($mime)->toContain('multipart/alternative', 'text/html', 'MIME-Version: 1.0');
        expect($mime)->toContain('=?UTF-8?');
        expect(str_contains($mime, "\r\n\r\n"))->toBeTrue();
    });

    it('делает текстовую версию из html', function () {
        expect(MimeBuilder::htmlToText('<p>Один</p><p>Два <a href="https://x.test">ссылка</a></p>'))->toContain('Один', 'ссылка (https://x.test)');
    });
});
