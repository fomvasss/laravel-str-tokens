<?php

declare(strict_types=1);

namespace Fomvasss\LaravelStrTokens\Tests\Unit;

use Carbon\Carbon;
use Fomvasss\LaravelStrTokens\Facades\StrToken;
use Fomvasss\LaravelStrTokens\StrTokenGenerator;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Channel;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Comment;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Order;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\User;
use Fomvasss\LaravelStrTokens\Tests\TestCase;
use InvalidArgumentException;

// Один механізм розбору й підстановки на обидва синтаксиси — кожен кейс перевіряється
// парою: [type:field] у brackets і {{type.field}} у mustache дають однаковий результат
class SyntaxTest extends TestCase
{
    private function both(string $brackets, string $mustache, callable $setup, string $expected): void
    {
        $this->assertSame($expected, $setup($this->tokens()->syntax('brackets'))->setText($brackets)->replace(), 'brackets');
        $this->assertSame($expected, $setup($this->tokens()->syntax('mustache'))->setText($mustache)->replace(), 'mustache');
    }

    public function test_plain_fields(): void
    {
        $order = Order::create(['title' => 'Order #1', 'status' => 'active']);

        $this->both(
            'Title: [order:title], id [order:id]',
            'Title: {{order.title}}, id {{order.id}}',
            fn ($g) => $g->setEntity($order),
            "Title: Order #1, id {$order->id}"
        );
    }

    public function test_strToken_methods_with_several_segments(): void
    {
        $order = Order::create(['title' => 'Order #1', 'status' => 'active']);

        $this->both(
            '[deal:cf:company] / [deal:total:EUR] / [deal:status]',
            '{{deal.cf.company}} / {{deal.total.EUR}} / {{deal.status}}',
            fn ($g) => $g->setEntities(['deal' => $order]),
            'cf-company / Order #1 (EUR) / Status: active'
        );
    }

    public function test_nested_relations(): void
    {
        $user = User::create(['name' => 'John', 'lastname' => 'Doe']);
        $channel = Channel::create(['name' => 'Telegram']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id, 'last_channel_id' => $channel->id]);
        Comment::create(['order_id' => $order->id, 'body' => 'First']);

        $this->both(
            '[deal:assignedUser:fullname] / [deal:lastChannel:name] / [deal:comments:body]',
            '{{deal.assignedUser.fullname}} / {{deal.lastChannel.name}} / {{deal.comments.body}}',
            fn ($g) => $g->setEntities(['deal' => $order]),
            'John Doe / Telegram / First'
        );
    }

    public function test_vars_dates_and_config(): void
    {
        config(['app.name' => 'Acme', 'services.secret' => 'top']);

        $this->both(
            '[var:name] [var:missing]| [date:long] | [date:Y] | [config:app.name] | [config:services.secret]',
            '{{var.name}} {{var.missing}}| {{date.long}} | {{date.Y}} | {{config.app.name}} | {{config.services.secret}}',
            fn ($g) => $g->setVars(['name' => 'Ann'])->setDate(Carbon::create(2026, 1, 15, 10, 30)),
            'Ann | Thursday, January 15, 2026 - 10:30 | 2026 | Acme | '
        );
    }

    public function test_formatters(): void
    {
        $user = User::create(['name' => 'john']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $this->both(
            '[deal:title:uppercase] / [deal:assignedUser:name:uppercase] / [deal:id:trim]',
            '{{deal.title | uppercase}} / {{deal.assignedUser.name|uppercase}} / {{ deal.id | trim }}',
            fn ($g) => $g->setEntities(['deal' => $order]),
            "ORDER #1 / JOHN / {$order->id}"
        );
    }

    public function test_empty_tokens_are_cleared(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $this->both('A[order:unknown]B[foo:bar]C', 'A{{order.unknown}}B{{foo.bar}}C', fn ($g) => $g->setEntity($order), 'ABC');
    }

    public function test_doNotClearEmptyTokens_keeps_mustache_literal(): void
    {
        $result = $this->tokens()->syntax('mustache')->doNotClearEmptyTokens()->setText('A{{ foo.bar }}B')->replace();

        $this->assertSame('A{{ foo.bar }}B', $result);
    }

    public function test_whitespace_inside_mustache_braces_is_ignored(): void
    {
        $user = User::create(['name' => 'john']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $result = $this->tokens()->syntax('mustache')
            ->setEntities(['deal' => $order])
            ->setVar('name', 'Ann')
            ->setText('{{deal.title}}|{{ deal.title }}|{{  deal.assignedUser.name  |  uppercase  }}|{{ var.name }}')
            ->replace();

        $this->assertSame('Order #1|Order #1|JOHN|Ann', $result);
    }

    public function test_each_syntax_leaves_the_other_untouched(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $mustache = $this->tokens()->syntax('mustache')->setEntity($order)->setText('{{order.title}} [order:title] [1]')->replace();
        $brackets = $this->tokens()->syntax('brackets')->setEntity($order)->setText('{{order.title}} [order:title]')->replace();

        $this->assertSame('Order #1 [order:title] [1]', $mustache);
        $this->assertSame('{{order.title}} Order #1', $brackets);
    }

    public function test_brackets_overrides_from_config_do_not_affect_mustache(): void
    {
        config(['str-tokens.token_split_character' => '|', 'str-tokens.token_match_pattern' => '/<([a-zA-Z]+)\|([^>]*)>/']);

        $user = User::create(['name' => 'john']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $brackets = $this->tokens()->setEntity($order)->setText('<order|assignedUser|name|uppercase>')->replace();
        $mustache = $this->tokens()->syntax('mustache')->setEntity($order)->setText('{{order.assignedUser.name | uppercase}}')->replace();

        $this->assertSame('JOHN', $brackets);
        $this->assertSame('JOHN', $mustache);
    }

    public function test_default_syntax_is_brackets_and_comes_from_config(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $this->assertSame('Order #1 {{order.title}}', $this->tokens()->setEntity($order)->setText('[order:title] {{order.title}}')->replace());

        config(['str-tokens.syntax' => 'mustache']);

        $this->assertSame('[order:title] Order #1', $this->tokens()->setEntity($order)->setText('[order:title] {{order.title}}')->replace());
    }

    // Генератор — singleton: syntax() повертає новий екземпляр і не змінює його
    public function test_syntax_does_not_mutate_the_singleton(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $mustache = StrToken::syntax('mustache');

        $this->assertNotSame(app(StrTokenGenerator::class), $mustache);
        $this->assertSame('Order #1', StrToken::setEntity($order)->setText('[order:title]')->replace());
    }

    public function test_unknown_syntax_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->tokens()->syntax('twig');
    }

    public function test_convertKey(): void
    {
        $g = $this->tokens();

        $this->assertSame('{{deal.number}}', $g->convertKey('[deal:number]', 'mustache'));
        $this->assertSame('[deal:number]', $g->convertKey('{{deal.number}}', 'brackets'));
        $this->assertSame('{{deal.cf.company}}', $g->convertKey('[deal:cf:company]', 'mustache'));
        $this->assertSame('[deal:responsible:name]', $g->convertKey('{{ deal.responsible.name }}', 'brackets'));

        // Один форматер без аргументів переноситься в обидва боки
        $this->assertSame('{{deal.responsible.name | uppercase}}', $g->convertKey('[deal:responsible:name:uppercase]', 'mustache'));
        $this->assertSame('[deal:responsible:name:uppercase]', $g->convertKey('{{ deal.responsible.name|uppercase }}', 'brackets'));
        $this->assertSame('{{deal.total.EUR}}', $g->convertKey('[deal:total:EUR]', 'mustache'));

        // Не виразити в brackets — без змін
        $this->assertSame('{{deal.title | e | uppercase}}', $g->convertKey('{{deal.title | e | uppercase}}', 'brackets'));
        $this->assertSame('{{deal.title | limit: 10}}', $g->convertKey('{{deal.title | limit: 10}}', 'brackets'));
        $this->assertSame('{{var.name | e}}', $g->convertKey('{{var.name | e}}', 'brackets'));

        // config/var/date — ім'я переноситься цілим, крапка в config-шляху не роздільник
        $this->assertSame('[config:app.name]', $g->convertKey('{{config.app.name}}', 'brackets'));
        $this->assertSame('{{config.app.name}}', $g->convertKey('[config:app.name]', 'mustache'));
        $this->assertSame('{{var.name}}', $g->convertKey('[var:name]', 'mustache'));

        // Уже в цільовому синтаксисі чи не токен — без змін
        $this->assertSame('{{deal.number}}', $g->convertKey('{{deal.number}}', 'mustache'));
        $this->assertSame('Deal number', $g->convertKey('Deal number', 'mustache'));
        $this->assertSame('[deal:number] text', $g->convertKey('[deal:number] text', 'mustache'));
    }

    public function test_converted_key_resolves_to_the_same_value(): void
    {
        $user = User::create(['name' => 'John']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        foreach (['[deal:title]', '[deal:assignedUser:name:uppercase]', '[deal:cf:company]'] as $key) {
            $brackets = $this->tokens()->setEntities(['deal' => $order])->setText($key)->replace();
            $mustache = StrToken::syntax('mustache')->setEntities(['deal' => $order])->setText(StrToken::convertKey($key, 'mustache'))->replace();

            $this->assertSame($brackets, $mustache, $key);
        }
    }

    public function test_convertKeys_converts_tokensList_records(): void
    {
        $records = [
            ['key' => '[deal:number]', 'name' => 'Номер'],
            ['key' => '[deal:amount]', 'name' => 'Сума', 'group' => 'deal'],
            ['name' => 'Без ключа'],
        ];

        $this->assertSame([
            ['key' => '{{deal.number}}', 'name' => 'Номер'],
            ['key' => '{{deal.amount}}', 'name' => 'Сума', 'group' => 'deal'],
            ['name' => 'Без ключа'],
        ], StrToken::convertKeys($records, 'mustache'));

        $this->assertSame($records, StrToken::convertKeys(StrToken::convertKeys($records, 'mustache'), 'brackets'));
    }
}
