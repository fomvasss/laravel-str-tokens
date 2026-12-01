<?php

declare(strict_types=1);

namespace Fomvasss\LaravelStrTokens\Tests\Fixtures;

enum OrderPriority: string
{
    case High = 'high';
    case Low = 'low';
}
