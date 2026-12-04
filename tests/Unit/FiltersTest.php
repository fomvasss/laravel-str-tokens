<?php

declare(strict_types=1);

namespace Fomvasss\LaravelStrTokens\Tests\Unit;

use Carbon\Carbon;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Comment;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\Order;
use Fomvasss\LaravelStrTokens\Tests\Fixtures\User;
use Fomvasss\LaravelStrTokens\Tests\TestCase;

// Фільтри mustache: {{ path | filter: arg1, arg2 | filter2 }} — реєстр той самий, що й formatters
class FiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'str-tokens.formatters.limit' => fn ($v, $length = '3', $end = '...') => \Illuminate\Support\Str::limit((string) $v, (int) $length, $end),
            'str-tokens.formatters.round' => fn ($v, $precision = '0') => (string) round((float) $v, (int) $precision),
            'str-tokens.formatters.wrap' => fn ($v) => "<{$v}>",
        ]);
    }

    private function mustache()
    {
        return $this->tokens()->syntax('mustache');
    }

    public function test_filter_chain_applies_left_to_right(): void
    {
        $user = User::create(['name' => '  <b>John</b>  ']);

        $result = $this->mustache()->setEntity($user)->setText('{{ user.name | trim | e | uppercase }}')->replace();

        $this->assertSame('&LT;B&GT;JOHN&LT;/B&GT;', $result);
    }

    public function test_filter_arguments_may_contain_dots_commas_and_quotes(): void
    {
        $order = Order::create(['title' => 'Hello world']);

        $result = $this->mustache()
            ->setEntity($order)
            ->setVar('price', '12.3456')
            ->setText('{{ var.price | round: 2 }} | {{ order.title | limit: 5, " (more, see)" }} | {{order.title|limit:5,\'…\'}}')
            ->replace();

        $this->assertSame('12.35 | Hello (more, see) | Hello…', $result);
    }

    // HTML-редактор шаблону кодує лапки й ставить типографські
    public function test_quotes_encoded_by_an_html_editor(): void
    {
        $order = Order::create(['title' => 'Hello world']);

        $result = $this->mustache()
            ->setEntity($order)
            ->setText('{{ order.title | limit: 5, &quot;!&quot; }} {{ order.title | limit: 5, “?” }}')
            ->replace();

        $this->assertSame('Hello! Hello?', $result);
    }

    public function test_filters_apply_to_var_date_and_config_tokens(): void
    {
        config(['app.name' => 'acme']);

        $result = $this->mustache()
            ->setVar('html', '<b>A & B</b>')
            ->setDate(Carbon::create(2026, 1, 15))
            ->setText('{{ var.html | e }} {{ date.raw | limit: 4, "" }} {{ config.app.name | uppercase }}')
            ->replace();

        $this->assertSame('&lt;b&gt;A &amp; B&lt;/b&gt; 2026 ACME', $result);
    }

    public function test_same_path_with_and_without_filters_in_one_text(): void
    {
        $user = User::create(['name' => 'john']);
        $order = Order::create(['title' => 'Order #1', 'user_id' => $user->id]);

        $result = $this->mustache()
            ->setEntity($order)
            ->setText('{{order.assignedUser.name}} {{ order.assignedUser.name | uppercase }} {{order.assignedUser.name|wrap}} {{ order.assignedUser.name }}')
            ->replace();

        $this->assertSame('john JOHN <john> john', $result);
    }

    // Фільтр на вкладеному relation — рівно один раз
    public function test_filter_on_nested_relation_applies_once(): void
    {
        $order = Order::create(['title' => 'Order #1']);
        Comment::create(['order_id' => $order->id, 'body' => 'First']);

        $result = $this->mustache()->setEntity($order)->setText('{{ order.comments.body | wrap }}')->replace();

        $this->assertSame('<First>', $result);
    }

    public function test_unknown_filter_is_skipped(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->mustache()->setEntity($order)->setText('{{ order.title | nope | uppercase }}')->replace();

        $this->assertSame('ORDER #1', $result);
    }

    // Помилка в аргументах фільтра — з шаблону, не з коду: значення без цього фільтра, виняток у лог
    public function test_filter_with_bad_arguments_is_skipped_and_reported(): void
    {
        config(['str-tokens.formatters.rnd' => 'round']);

        $reported = [];
        $this->app->make(\Illuminate\Contracts\Debug\ExceptionHandler::class)
            ->reportable(function (\Throwable $e) use (&$reported) {
                $reported[] = get_class($e);

                return false;
            });

        $order = Order::create(['title' => ' Order #1 ']);

        $result = $this->mustache()
            ->setEntity($order)
            ->setVar('price', '12.345')
            ->setText('{{ order.title | trim: a, b, c | uppercase }}|{{ var.price | rnd: 2 }}')
            ->replace();

        $this->assertSame(' ORDER #1 |12.345', $result);
        $this->assertSame([\ArgumentCountError::class, \TypeError::class], $reported);
    }

    // Помилка в конфігу — від розробника, має падати
    public function test_misconfigured_formatter_still_throws_in_filters(): void
    {
        config(['str-tokens.formatters.broken' => 'Not\\A\\Real\\Class']);

        $this->expectException(\InvalidArgumentException::class);

        $this->mustache()->setVar('x', 'a')->setText('{{ var.x | broken }}')->replace();
    }

    public function test_default_replaces_only_an_empty_value(): void
    {
        $result = $this->mustache()
            ->setVars(['empty' => '', 'spaces' => '  ', 'zero' => '0', 'set' => 'May 5'])
            ->setText('{{ var.empty | default: "not set" }}|{{ var.spaces | default: "not set" }}|{{ var.zero | default: "-" }}|{{ var.set | default: "not set" }}|{{ var.empty | default }}')
            ->replace();

        $this->assertSame('not set|not set|0|May 5|', $result);
    }

    public function test_default_on_an_empty_model_field_and_in_a_chain(): void
    {
        $order = Order::create(['title' => '']);

        $result = $this->mustache()->setEntity($order)->setText('{{ order.title | trim | default: "untitled" | uppercase }}')->replace();
        $brackets = $this->tokens()->setEntity($order)->setText('[order:title:default]')->replace();

        $this->assertSame('UNTITLED', $result);
        $this->assertSame('', $brackets);
    }

    public function test_filter_on_an_unresolved_token(): void
    {
        $result = $this->mustache()->setText('A{{ foo.bar | uppercase }}B')->replace();
        $kept = $this->mustache()->doNotClearEmptyTokens()->setText('A{{ foo.bar | uppercase }}B')->replace();

        $this->assertSame('AB', $result);
        $this->assertSame('A{{ foo.bar | uppercase }}B', $kept);
    }

    // У mustache останній сегмент через крапку — не форматер, а частина шляху
    public function test_dot_suffix_is_not_a_formatter_in_mustache(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->mustache()->setEntity($order)->setText('{{ order.title.uppercase }}')->replace();

        $this->assertSame('Order #1', $result);
    }

    public function test_pipe_has_no_special_meaning_in_brackets(): void
    {
        $order = Order::create(['title' => 'Order #1']);

        $result = $this->tokens()->setEntity($order)->setText('[order:title|uppercase] [order:title:uppercase]')->replace();

        $this->assertSame(' ORDER #1', $result);
    }
}
