<?php

declare(strict_types=1);

namespace Fomvasss\LaravelStrTokens\Tests\Unit;

use Carbon\Carbon;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Order;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\User;
use Fomvasss\LaravelStrTokens\Tests\TestCase;

class TokenReplaceTest extends TestCase
{
    public function test_setEntity_resolves_plain_field_token(): void
    {
        $order = Order::create(['title' => 'Order #1', 'status' => 'active']);

        $result = $this->tokens()->setText('Title: [order:title]')->setEntity($order)->replace();

        $this->assertSame('Title: Order #1', $result);
    }

    public function test_setEntities_resolves_multiple_entities_by_key(): void
    {
        $user = User::create(['name' => 'John', 'lastname' => 'Doe']);
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->tokens()
            ->setText('[user:name] ordered [order:title]')
            ->setEntities(['user' => $user, 'order' => $order])
            ->replace();

        $this->assertSame('John ordered Order #1', $result);
    }

    public function test_setEntities_clears_a_previously_set_setEntity(): void
    {
        $order = Order::create(['title' => 'Order #1']);
        $user = User::create(['name' => 'John']);

        // Раніше виставлений setEntity($order) не повинен впливати після setEntities([...])
        $result = $this->tokens()
            ->setEntity($order)
            ->setEntities(['user' => $user])
            ->setText('[user:name] / [order:title]')
            ->replace();

        // [order:title] більше не резолвиться — order-entity скинуто
        $this->assertSame('John / ', $result);
    }

    public function test_var_tokens(): void
    {
        $result = $this->tokens()
            ->setVars(['siteName' => 'Acme'])
            ->setVar('year', 2026)
            ->setText('[var:siteName] © [var:year]')
            ->replace();

        $this->assertSame('Acme © 2026', $result);
    }

    public function test_date_tokens(): void
    {
        $result = $this->tokens()
            ->setDate(Carbon::create(2026, 1, 15, 10, 30))
            ->setText('[date:date]')
            ->replace();

        $this->assertSame('2026.01.15', $result);
    }

    // Регресія: генератор — singleton, і now() без setDate() записувався в його стан —
    // queue-воркер показував час першого виклику в усіх наступних
    public function test_date_without_setDate_is_not_frozen_between_calls(): void
    {
        $generator = $this->tokens();

        Carbon::setTestNow(Carbon::create(2026, 1, 15));
        $first = $generator->setText('[date:date]')->replace();

        Carbon::setTestNow(Carbon::create(2026, 2, 20));
        $second = $generator->setText('[date:date]')->replace();

        Carbon::setTestNow();

        $this->assertSame('2026.01.15', $first);
        $this->assertSame('2026.02.20', $second);
    }

    public function test_setDate_still_applies_to_every_call(): void
    {
        $generator = $this->tokens()->setDate(Carbon::create(2026, 1, 15));

        $this->assertSame('2026.01.15', $generator->setText('[date:date]')->replace());
        $this->assertSame('2026', $generator->setText('[date:Y]')->replace());
    }

    public function test_date_custom_format_and_raw(): void
    {
        config(['str-tokens.date.formats.dm' => 'd/m']);

        $date = Carbon::create(2026, 1, 15, 10, 30);

        $this->assertSame('15/01', $this->tokens()->setDate($date)->setText('[date:dm]')->replace());
        $this->assertSame((string) $date, $this->tokens()->setDate($date)->setText('[date:raw]')->replace());
    }

    public function test_config_tokens_respect_disable_configs(): void
    {
        config(['app.name' => 'Acme', 'services.secret' => 'top']);

        $result = $this->tokens()->setText('[config:app.name] [config:services.secret] [config:app]')->replace();

        // services.* заблоковано дефолтним disable_configs, app — масив (non-scalar)
        $this->assertSame('Acme  ', $result);
    }

    public function test_entity_type_is_snake_case_of_class_basename(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->tokens()->setText('[order:title] [user:name]')->setEntity($order)->replace();

        $this->assertSame('Order #1 ', $result);
    }

    public function test_setEntities_with_nested_relation_and_formatter(): void
    {
        $user = User::create(['name' => 'John']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $result = $this->tokens()
            ->setText('[deal:assignedUser:name:uppercase] / [deal:title:lowercase]')
            ->setEntities(['deal' => $order])
            ->replace();

        $this->assertSame('JOHN / order #1', $result);
    }

    public function test_mustache_like_text_is_untouched_by_default(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->tokens()->setText('{{order.title}} [order:title]')->setEntity($order)->replace();

        $this->assertSame('{{order.title}} Order #1', $result);
    }

    // Перевизначення синтаксису через конфіг (приклад закоментований у config/str-tokens.php)
    // — хтось міг його увімкнути, тож поведінка має лишитися
    public function test_custom_pattern_and_split_character_from_config(): void
    {
        config([
            'str-tokens.token_split_character' => '.',
            'str-tokens.token_match_pattern' => '/\\{\\{([^\\s\\{\\}\\.]*)\\.([^\\{\\}]*)\\}\\}/x',
        ]);

        $user = User::create(['name' => 'John']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $result = $this->tokens()
            ->setText('{{order.title}} / {{order.assignedUser.name}} / {{order.total.EUR}} / [order:title]')
            ->setEntity($order)
            ->replace();

        $this->assertSame('Order #1 / John / Order #1 (EUR) / [order:title]', $result);
    }

    public function test_unresolved_token_is_cleared_by_default(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->tokens()->setText('[order:unknownField]')->setEntity($order)->replace();

        // unknownField не колонка й не метод — Eloquent поверне null для неіснуючого атрибута
        $this->assertSame('', $result);
    }

    public function test_doNotClearEmptyTokens_keeps_literal_token_text(): void
    {
        // [var:...]/[date:...]/[config:...] завжди підставляють значення (за потреби — '')
        // самі, незалежно від clearEmptyTokens — прапорець стосується лише токена типу,
        // що не збігається взагалі ні з чим (нема ні такої entity, ні var/date/config)
        $result = $this->tokens()
            ->doNotClearEmptyTokens()
            ->setText('Hello [foo:bar]')
            ->replace();

        $this->assertSame('Hello [foo:bar]', $result);
    }

    public function test_unmatched_token_type_is_cleared_by_default(): void
    {
        $result = $this->tokens()->setText('Hello [foo:bar]')->replace();

        $this->assertSame('Hello ', $result);
    }
}
