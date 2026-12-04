<?php

declare(strict_types=1);

namespace Fomvasss\LaravelStrTokens\Formatters;

class DefaultFormatter
{
    // Порожнє — null, '' чи самі пробіли; рядок "0" — значення, не порожнеча
    public function handle(string|null $str, string $fallback = ''): string
    {
        if ($str === null || trim($str) === '') {
            return $fallback;
        }

        return $str;
    }
}
