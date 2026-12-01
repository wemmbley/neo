<?php

declare(strict_types=1);

namespace Neo\Information\Media\Contracts;

/**
 * Делает растровую основу для конверсий из файла любого типа.
 *
 * Встроенный генератор понимает только JPEG/PNG/GIF/WEBP. Чтобы получать превью
 * из PDF или видео, напишите свой генератор (Imagick, ffmpeg) и добавьте его
 * в `media.image_generators`.
 */
interface ImageGenerator
{
    public function supports(string $mime): bool;

    /**
     * @param string $binary содержимое исходного файла
     *
     * @return string байты растровой картинки (JPEG, PNG, GIF или WEBP)
     */
    public function generate(string $binary, string $mime): string;
}
