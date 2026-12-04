# Laravel Str Tokens

Replace `[type:field]`-style tokens/shortcodes in a string with real values pulled from Eloquent models, config, dates, or arbitrary variables — the same idea as Drupal's token system, built for Laravel.

[![PHP](https://img.shields.io/badge/PHP-8.0.2%2B-blue)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-9--13-red)](https://laravel.com/)
[![Latest Stable Version](https://img.shields.io/packagist/v/fomvasss/laravel-str-tokens.svg)](https://packagist.org/packages/fomvasss/laravel-str-tokens)
[![Total Downloads](https://img.shields.io/packagist/dt/fomvasss/laravel-str-tokens.svg)](https://packagist.org/packages/fomvasss/laravel-str-tokens)
[![License](https://img.shields.io/packagist/l/fomvasss/laravel-str-tokens.svg)](LICENSE.md)

---

## Why

Any app that builds text from a template ends up writing the same glue code: notification/email bodies with
placeholders, admin-configurable message templates, CMS-style content blocks, SMS text with client data,
generated documents. This package turns that into one small, declarative API: write `[order:title]` in a
string, hand it an `Order` model, get the real title back — including nested relations, custom formatting
rules, and values that have nothing to do with a model at all (dates, config, arbitrary variables).

## Features

- `[type:field]` token resolution against **any Eloquent model** — no base class, no interface required
- **Nested relations**: `[order:manager:email]` walks the `manager()` relation and resolves `email` on the result, to any depth
- **Custom tokens** per model via `strToken*()` methods — full control, optional extra arguments (`[chat:message:100]`)
- **Formatters**: `[user:name:uppercase]` post-processes the resolved value; ships with `uppercase`, `lowercase`, `trim`, `e`, `clearHtml`, `urlLink`, `default`, plus your own
- **Multiple entities** in one string via `setEntities(['user' => $user, 'order' => $order])`
- Standalone token namespaces that don't need any model: `[var:...]`, `[date:...]`, `[config:...]`
- **Access control**: per-model `strTokenWhitelist()` / `strTokenBlacklist()`, or a global `disable_model_tokens` / `disable_configs` config list — keep secrets like `password` or `api_token` out of reach even if a template author tries
- **Two token syntaxes**: `[type:field]` (default) or `{{type.field}}` (recommended for new projects) — same resolution rules for both, `{{ }}` adds [filter chains](#filters-in-mustache), plus a key converter for token catalogs
- Ships as a Facade (`StrToken`) and a container-resolvable class (`StrTokenGenerator`)

## Requirements

- PHP ^8.0.2
- Laravel (`illuminate/support`) ^9 – ^13

## Installation

```bash
composer require fomvasss/laravel-str-tokens
```

The service provider and `StrToken` facade are auto-discovered. To customize the config, publish it:

```bash
php artisan vendor:publish --provider="Fomvasss\LaravelStrTokens\ServiceProvider"
```

This creates `config/str-tokens.php`.

**New project? Use the `{{type.field}}` syntax.** It is the familiar one for anyone who has written email or
CRM templates, it doesn't clash with Markdown links or `[...]` placeholders in text, and it supports
[filter chains](#filters-in-mustache) (`{{ deal.title | e | uppercase }}`). A config file with just this key
is enough — the rest is merged from the package defaults:

```php
// config/str-tokens.php
return [
    'syntax' => 'mustache',
];
```

The default stays `[type:field]` in 2.x so existing projects keep working; examples below use it unless
stated otherwise.

## Quick example

```php
use Fomvasss\LaravelStrTokens\Facades\StrToken;

$text = <<<TXT
Order: [order:title] (#[order:id])
Status: [order:status]
Manager: [order:manager:fullname] <[order:manager:email]>
Channel: [order:channel:name]
Support line: [var:supportPhone]
Today: [date:date]
TXT;

$result = StrToken::setText($text)
    ->setEntity($order)
    ->setVar('supportPhone', '+380 44 000 0000')
    ->replace();
```

```text
Order: Order #1042 (#1)
Status: Status: active
Manager: Taylor Otwell <taylor@laravel.com>
Channel: Telegram
Support line: +380 44 000 0000
Today: 17.08.2026
```

## Core concepts

### Token syntax

A token is `[type:name]` (or `{{type.name}}`, see [Syntaxes](#syntaxes-typefield-and-typefield)). `type` identifies *what* to resolve against (a model, or one of the built-in
namespaces below); `name` is everything after the first `:` — it may contain further colons, which is how
nested relations and formatters are expressed (`manager:email`, `name:uppercase`).

### Syntaxes: `[type:field]` and `{{type.field}}`

Two presets, one parsing and resolution engine:

| Syntax | Token | Separator |
|---|---|---|
| `brackets` (default) | `[deal:responsible:name]` | `:` |
| `mustache` | `{{deal.responsible.name}}` | `.` |

Pick one per call with `syntax()`:

```php
StrToken::syntax('mustache')
    ->setEntity($deal)
    ->setText('Amount: {{ deal.amount }}, manager: {{ deal.responsible.name | e | uppercase }}')
    ->replace();
```

- Both resolve the same way: nested relations, `strToken*()` methods with extra segments
  (`{{deal.cf.company}}` calls `strTokenCf($deal, 'cf', 'company')`), `var`/`date`/`config` tokens
  (`{{config.app.name}}`), clearing of empty tokens.
- Formatters differ: `brackets` takes one as the last segment (`[deal:title:uppercase]`), `mustache` takes
  a chain of [filters](#filters-in-mustache) after `|` (`{{ deal.title | e | uppercase }}`). In `mustache` a
  trailing `.uppercase` is just another path segment, not a formatter.
- Whitespace inside the braces is ignored: `{{ deal.amount }}` is the same token as `{{deal.amount}}`.
- In `mustache` the dot separates path segments, so a `strToken*()` argument can't contain one:
  `{{deal.total.1.5}}` passes `1` and `5`, while `[deal:total:1.5]` passes `1.5`. Filter arguments have no
  such limit (`{{ deal.total | round: 1.5 }}`).
- Each syntax leaves the other one alone: in `mustache` mode, literal `[...]` text is never touched, and
  vice versa.
- `syntax()` returns a new generator instead of changing the shared one, so the next `StrToken::` call
  in the same process (a queue worker, Octane) is back on the default syntax.

The default syntax comes from `config('str-tokens.syntax')` and is `brackets`; `mustache` is recommended for new projects.

#### Filters in `mustache`

```text
{{ path | filter | filter: arg1, arg2 }}
```

```php
'{{ deal.title | e }}' // HTML-escaped
'{{ deal.responsible.name | trim | uppercase }}' // applied left to right
'{{ var.clientName | e }}' // works on var, date and config tokens too
'{{ deal.description | limit: 100, "…" }}' // arguments after ":", comma-separated
```

- A filter is any entry of the [`formatters`](#formatters) config; its arguments are passed after the value:
  `'limit' => fn (?string $v, $length = '100', $end = '...') => Str::limit((string) $v, (int) $length, $end)`.
  Arguments always arrive as strings.
- Quote an argument that contains a comma: `"a, b"` or `'a, b'`. Quotes an HTML editor turned into `&quot;`
  or typographic `“…”` are understood too.
- Filters run once on the resolved value, whatever the token type and however deep the relation.
- An unknown filter name is skipped, so a typo in a template doesn't break the whole text. The same goes
  for arguments a filter can't take (too many for a built-in PHP function, or the wrong type): that filter
  is skipped and the error goes to `report()`, so it shows up in your logs. A misconfigured `formatters`
  entry still throws.
- The same path with different filters in one text is fine: `{{deal.title}}` and `{{ deal.title | e }}`
  each get their own result.

#### Converting token keys

Keep model token catalogs in one syntax and convert them for the other audience:

```php
StrToken::convertKey('[deal:number]', 'mustache'); // {{deal.number}}
StrToken::convertKey('{{ deal.cf.company }}', 'brackets'); // [deal:cf:company]
StrToken::convertKey('[config:app.name]', 'mustache'); // {{config.app.name}}
StrToken::convertKey('[deal:title:e]', 'mustache'); // {{deal.title | e}}

// A list of records with a `key` field — other fields are left as-is
StrToken::convertKeys(Deal::tokensList(), 'mustache');
// [['key' => '{{deal.number}}', 'name' => 'Deal number'], ...]
```

For `config`, `var` and `date` tokens the name is moved over whole, so a dotted config path stays one
key: `{{config.app.name}}` converts back to `[config:app.name]`, not `[config:app:name]`. A single
formatter without arguments carries over both ways (`[deal:title:e]` ↔ `{{deal.title | e}}`). A key
`brackets` can't express — several filters, filter arguments, a filter on `var`/`date`/`config` — is
returned unchanged, as is a string that isn't a single token of the other syntax.

### One entity: `setEntity()`

```php
StrToken::setText('[order:title], placed by [order:manager:fullname]')
    ->setEntity($order)
    ->replace();
```

The token `type` must match `Str::snake(class_basename($entity))` — an `App\Models\Order` instance is
addressed as `[order:...]`, an `App\Models\BlogPost` as `[blog_post:...]`. If your token prefix can't (or
shouldn't) match the class name, use `setEntities()` instead — its keys are whatever you want them to be.

### Multiple entities: `setEntities()`

```php
StrToken::setText('Manager: [manager:fullname], Client: [client:fullname], Order: [order:title]')
    ->setEntities([
        'manager' => $manager,
        'client' => $client,
        'order' => $order,
    ])
    ->replace();

// Manager: Taylor Otwell, Client: Vasyl Fomin, Order: Order #1042
```

The array key is the token prefix — it doesn't need to relate to the model's class name at all.

> **Don't combine `setEntity()` and `setEntities()`.** Calling `setEntities()` clears whatever `setEntity()`
> set before it; calling `setEntity()` after `setEntities()` does *not* clear `setEntities()`, and `setEntity()`
> takes priority. Pick one per `replace()` call.

### Nested relations

Any real Eloquent relation method on the entity can be walked, to any depth — the relation method's *name*
does not need to match the related model's class name:

```php
// Order::manager() is a belongsTo(User::class) — name doesn't matter
'[order:manager:fullname]'

// walks two relations deep
'[order:manager:company:name]'

// a hasMany/BelongsToMany relation resolves against its FIRST related model
'[order:comments:body]'
```

A relation that resolves to `null` (e.g. an unassigned `belongsTo`) simply produces an empty string —
no error.

Set `can_traverse_relations => false` in the config to disable this globally; a nested token then resolves
to an empty string instead of walking the relation (see [Configuration](#configuration)).

### Standalone tokens — no model required

| Token | Resolves to |
|---|---|
| `[var:name]` | A value set via `setVar('name', $value)` / `setVars([...])`. Missing key → `''`. |
| `[date:format]` | The date set via `setDate($carbon)` (defaults to `now()`), formatted using `date.formats.{format}` from the config. `[date:raw]` returns the `Carbon` instance itself. |
| `[config:some.key]` | `config('some.key')`, unless it matches a `disable_configs` pattern. |

```php
StrToken::setText('[var:price] — offer valid until [date:long] — app: [config:app.name]')
    ->setDate(now()->addDays(3))
    ->setVar('price', '$49')
    ->replace();
```

## Custom tokens: `strToken*()` methods

Define a method named `Str::camel('str_token_' . $name)` on the model to fully control how a token
resolves — e.g. `[order:status]` looks for `strTokenStatus()`. This takes priority over relation traversal
and plain field access.

```php
class Order extends Model
{
    // [order:status] -> "Status: active"
    public function strTokenStatus(): string
    {
        return 'Status: ' . $this->status;
    }
}
```

**Extra arguments** — every `:`-separated segment of the token, including the method's own name, is passed
through as a string argument after the model itself. This is how you build a parameterized token:

```php
class Chat extends Model
{
    // [chat:lastMessage]      -> full text
    // [chat:lastMessage:100]  -> first 100 characters
    public function strTokenLastMessage(self $chat, string $key, ?string $limit = null): string
    {
        $text = strip_tags((string) $chat->lastMessage?->content);

        return $limit ? \Illuminate\Support\Str::limit($text, (int) $limit) : $text;
    }
}
```

Arguments always arrive as strings (they come from exploding the raw token text) — type-hint them as
`?string` and cast inside the method, not as `int`/`float`, or a strict-typed parameter will throw.

## Formatters

Append `:formatterName` as the *last* segment of a token to post-process its resolved value:

```php
'[user:name:uppercase]' // "JOHN"
'[user:email:lowercase]'
'[user:bio:clearHtml]' // strip_tags()
'[user:name:e]' // HTML-escaped: "A &amp; B"
'[user:website:urlLink]' // wraps into <a href="...">...</a>, value is HTML-escaped
```

Built-in formatters (`config('str-tokens.formatters')`):

| Key | Effect |
|---|---|
| `trim` | PHP's `trim()` |
| `e` | Laravel's `e()` — HTML-escapes the value |
| `uppercase` | `mb_strtoupper()` |
| `lowercase` | `mb_strtolower()` |
| `clearHtml` | `strip_tags()` |
| `urlLink` | Wraps the (HTML-escaped) value in `<a href='...'>...</a>` |
| `default` | Replaces an empty value (`null`, `''`, whitespace only) with its argument: `{{ deal.dueAt \| default: "not set" }}`. `"0"` is kept. Useful in `mustache` only — `brackets` can't pass the argument |

Values are inserted as-is, without HTML escaping. When the template is HTML and the values come from
users (a client's name, a deal title), escape them — otherwise `<` or `&` in a value breaks the markup or
injects HTML:

- `mustache`: `{{ deal.title | e }}`, `{{ var.clientName | e }}` — works for every token type.
- `brackets`: `[deal:title:e]` — model tokens only; `[var:...]`, `[date:...]` and `[config:...]` take the
  whole name as the key, so escape those values before `setVar()` / `setVars()` (e.g. with `e()`).

> The `formatters` list in a **published** config replaces the package's one entirely, so a formatter added
> to the package later (like `e`) is not available until you add it to your `config/str-tokens.php`.

Register your own — a formatter is any callable, an invokable class with a `handle(?string $value): string`
method, or a global function name:

```php
// config/str-tokens.php
'formatters' => [
    // ...defaults...
    'money' => fn (?string $v) => number_format((float) $v, 2) . ' UAH',
],
```

```php
'[order:total:money]'
```

**Only one formatter per `brackets` token** — `[user:name:uppercase:trim]` does not chain both; the *last*
segment after the final `:` is looked up as-is. To combine several transforms, use the `mustache` syntax
with a [filter chain](#filters-in-mustache), or write one custom `strToken*()` method that does both.

## Restricting what's exposed

Templates are often edited by someone other than a developer (an admin UI, a client-configurable
notification). Three independent ways to keep sensitive fields out of reach:

```php
class User extends Model
{
    // Only these tokens resolve for this model — everything else is silently empty
    public function strTokenWhitelist(): array
    {
        return ['name', 'email'];
    }

    // Or: block specific ones, allow everything else
    public function strTokenBlacklist(): array
    {
        return ['password', 'remember_token', 'api_token'];
    }
}
```

```php
// config/str-tokens.php — applies to every model
'disable_model_tokens' => ['*password*', '*token*', '*secret*'],

// blocks [config:...] lookups the same way
'disable_configs' => ['app.key', 'auth.*', 'mail.*', 'services.*', 'password', '*token*'],
```

All four accept [`Str::is()`](https://laravel.com/docs/strings#method-str-is) glob patterns (`*` wildcards),
and are checked against the *full* token name — so `manager:*` blocks every field of that relation in
one line.

## Configuration

Everything below lives in `config/str-tokens.php` after publishing it; all keys are optional.

| Key | Default | Purpose |
|---|---|---|
| `syntax` | `brackets` | Default syntax: `brackets` or `mustache`, see [Syntaxes](#syntaxes-typefield-and-typefield) |
| `token_split_character` | `:` | `brackets` only: separator inside a token name (`type:a:b:c`) |
| `token_match_pattern` | `/\[([^\s\[\]:]*):([^\[\]]*)\]/` | `brackets` only: the whole token regex |
| `can_traverse_relations` | `true` | Set `false` to disable nested-relation resolution globally |
| `disable_model_tokens` | `[]` | Glob patterns blocked on every model |
| `disable_configs` | see file | Glob patterns blocked for `[config:...]` |
| `date.formats` | `short`, `medium`, `long`, `time`, `date`, `Y`, `my` | Named formats for `[date:name]`; add your own key/format pair |
| `formatters` | `trim`, `e`, `uppercase`, `lowercase`, `clearHtml`, `urlLink`, `default` | See [Formatters](#formatters) |

## Use cases

**Admin-configurable notification templates.** Store the template text (mail subject/body, SMS text) in the
DB, let an admin edit it with a list of available tokens, resolve it against the real model when the
notification actually sends:

```php
$template = NotificationTemplate::where('key', 'OrderShipped')->first();

$body = StrToken::setText($template->body)
    ->setEntity($order)
    ->replace();
```

**Blade.**

```blade
@php($body = \StrToken::setEntity($article)->setDate($article->created_at)
    ->setText('[article:title] — published [date:short]')
    ->replace())
<h3>{!! $body !!}</h3>
```

**Building an SMS/email body with a length cap** — combine a custom `strToken*()` method with its own
parameter instead of relying on formatter chaining (see [Custom tokens](#custom-tokens-strtoken-methods)).

**Multi-tenant/CMS content blocks** where several unrelated records feed one string — use `setEntities()`
with descriptive keys instead of forcing everything onto one model's relations.

## Behavior notes

- An unresolved token becomes `''` by default. Call `->doNotClearEmptyTokens()` to leave *genuinely unmatched*
  token types as literal text instead — this only applies to a token type that doesn't match any known
  entity/`var`/`date`/`config` at all; `[var:missingKey]` still resolves to `''` either way, since the `var`
  namespace always produces a value (empty if the key is missing).
- A resolved value that isn't a string, number, bool, or `Stringable` object (e.g. a JSON-cast array column
  read without a formatter) resolves to `''` rather than the literal text `Array` or a fatal error.
- `[date:raw]` returns the actual `Carbon` instance, not a formatted string — useful when you want to pass
  it on to more Carbon methods before printing it yourself.

## Testing

```bash
composer test
# or
vendor/bin/phpunit
```

## Related

- [laravel-simple-taxonomy](https://github.com/fomvasss/laravel-simple-taxonomy) — if a model uses it, its
  taxonomy relations are reachable via the `tx` prefix convention (`[article:txCategories:name]`); not
  required otherwise.

## License

MIT — see [LICENSE](LICENSE.md).

## Support

If this package is useful to you, consider supporting its development:

[![Monobank](https://img.shields.io/badge/Donate-Monobank-black)](https://send.monobank.ua/jar/5xsqtHvVrY)
[![Ko-Fi](https://img.shields.io/badge/Donate-Ko--fi-FF5E5B?logo=ko-fi&logoColor=white)](https://ko-fi.com/fomvasss)
[![USDT TRC20](https://img.shields.io/badge/Donate-USDT%20TRC20-26A17B?logo=tether&logoColor=white)](https://link.trustwallet.com/send?coin=195&address=THLgp6DxiAtbNHvgnKV56vk1L38UuUagKf&token_id=TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t)

> USDT TRC20 address: `THLgp6DxiAtbNHvgnKV56vk1L38UuUagKf`
