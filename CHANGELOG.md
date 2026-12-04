# Changelog

All notable changes to `fomvasss/laravel-str-tokens` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

## [2.10.0] - 2026-12-04

### Added
- `default` formatter — replaces an empty value (`null`, `''`, whitespace only) with its argument: `{{ deal.dueAt | default: "not set" }}`; `"0"` is kept. If you published the config with your own `formatters`, add `'default' => \Fomvasss\LaravelStrTokens\Formatters\DefaultFormatter::class` to use it

## [2.9.0] - 2026-12-01

### Added
- `{{type.field}}` token syntax alongside `[type:field]`, chosen per call: `StrToken::syntax('mustache')->setEntity($deal)->setText($text)->replace()`. Nested relations, `strToken*()` methods, `var`/`date`/`config` tokens and clearing of empty tokens work the same in both; whitespace inside the braces is ignored (`{{ deal.amount }}`). In `mustache` mode literal `[...]` text is left untouched, and vice versa
- Filters in the `mustache` syntax: `{{ deal.title | e | uppercase }}`, `{{ deal.description | limit: 100, "…" }}` — a chain of `formatters` entries after `|`, with arguments after `:`, applied once to the resolved value of any token type (model, `var`, `date`, `config`). A formatter now receives filter arguments as extra parameters after the value. An unknown filter, or arguments a filter can't accept, skip that filter instead of failing the whole text (the latter is passed to `report()`)
- `syntax` config option — the default syntax, `brackets` unless changed; existing templates keep working as before
- `e` formatter — HTML-escapes the value: `[deal:title:e]`. If you published the config, add `'e' => 'e'` to your `formatters` to use it
- `StrToken::convertKey($key, $to)` and `StrToken::convertKeys($records, $to)` — convert a token key, or the `key` field of a token catalog (e.g. a model's `tokensList()`), between the two syntaxes. A single formatter without arguments carries over (`[deal:title:e]` ↔ `{{deal.title | e}}`); a key that can't be expressed in the target syntax is returned unchanged

### Changed
- `token_match_pattern` and `token_split_character` now apply to the `brackets` syntax only

### Fixed
- A formatter on a nested relation token (e.g. `[order:manager:email:urlLink]`) is now applied once — previously it ran twice, producing a link inside a link. The same way a related model's field that shares its name with a formatter (`[order:manager:name]` with a formatter called `name`) is no longer formatted — like `[user:name]` at the top level, a formatter only applies as a segment after the field
- Enum values (an enum-cast model attribute, or an enum passed to `setVar()`) now resolve to the backed value, or the case name for a pure enum — previously they resolved to an empty string, and a formatter on them (`[order:status:uppercase]`) threw a `TypeError`
- A token through an empty `hasMany`/`belongsToMany` relation now resolves to an empty string instead of `[]`
- `[date:*]` tokens without `setDate()` now always use the current time — previously the time of the first such call stuck for every later call in the same process (e.g. all notifications handled by a queue worker until it restarted)
- A formatter suffix is now found using the configured `token_split_character` — with a custom separator (e.g. `.`) formatters were previously never applied

## [2.8.1] - 2026-08-18

### Added
- `Y` date format: `[date:Y]` → `2026`

### Changed
- Default `date` format is now `Y.m.d` (was `d.m.Y`): `[date:date]` renders `2026.08.18` instead of `18.08.2026`. If you rely on the old output without a published config, publish it and set `'date' => 'd.m.Y'`

## [2.8.0] - 2026-08-17

### Changed
- Type coercion into `formatters` and custom `strToken*()` methods is now strict. The package's own built-in calls are unaffected (values are cast explicitly first), but a custom formatter or `strToken*()` method with a strictly-typed non-string parameter (e.g. `int`) may now need to accept `string` instead, since arguments always arrive as strings
- Minimum PHP raised to `^8.0.2` (previously declared `>=7.0.0`, which did not reflect actual compatibility — the formatter classes require PHP 8.0+ union types). Verified compatible with PHP 8.4
- `Formatters\LoverrcaseFormatter` renamed to `Formatters\LowercaseFormatter` (typo fix). Only relevant if you referenced the class directly — the `'lowercase'` config key is unchanged. No BC alias was kept

### Fixed
- Nested relation tokens (e.g. `[chat:lastChannel:name]`) now resolve correctly when the relation method name differs from the related model's class name — previously silently resolved to an empty string whenever the two didn't match (e.g. a `lastChannel()` relation returning a `Channel` model)
- A model method that is actually a Laravel 9+ attribute accessor, not an Eloquent relation, is no longer mistaken for an unresolved relation and dropped — its value is now returned instead of an empty string
- `formatters` now match the token's formatter suffix exactly instead of by substring — a field whose name merely *contained* a configured formatter's key (e.g. field `fullname` with a formatter named `name`) no longer had that formatter silently applied to it
- A token blocked by `disable_model_tokens` / `strTokenBlacklist()` no longer prints debug output
- An unresolvable `formatters` entry now throws `InvalidArgumentException`, as already documented, instead of a fatal error
- Built-in `formatters` (`uppercase`, `lowercase`, `trim`, `clearHtml`) no longer treat the string `"0"` as empty and silently discard it
- A non-scalar resolved value (e.g. a JSON-cast array column read without a formatter) no longer crashes the final replace step or silently becomes the literal text `"Array"` — it now resolves to an empty string, same as any other unresolved token

### Security
- `urlLink` formatter now HTML-escapes the value before embedding it in the generated `<a href='...'>` tag — an unescaped quote in the source value could break out of the attribute and inject arbitrary HTML
- A token naming a relation (e.g. `[order:manager:email]`) resolved with `can_traverse_relations` disabled no longer leaks the related model's full attribute set as JSON — it now resolves to an empty string, as the config option intends

## [2.7.0] - 2026-05-27

### Added
- Funding links (Monobank, Ko-fi, USDT TRC20) in README — no functional change

## [2.6.0] - 2026-05-02

### Changed
- Added Laravel 13 support

## [2.5.0] - 2026-03-24

### Changed
- Built-in formatters (`uppercase`, `lowercase`, `clearHtml`) moved to dedicated classes — no change to how you configure or use `formatters` in `config/str-tokens.php`

## [2.4.0] - 2025-09-24

### Added
- `formatters` config option — append `:formatterName` to any token (e.g. `[user:name:uppercase]`) to post-process its resolved value. Built-in: `trim`, `uppercase`, `lowercase`, `urlLink`, `clearHtml`; custom formatters can be any callable, invokable class (with a `handle()` method), or global function name

## [2.3.0] - 2025-03-05

### Changed
- Added Laravel 12 support

## [2.2.0] - 2025-03-04

### Changed
- Restored Laravel 9 support (dropped by mistake in 2.0)

## [2.1.0] - 2025-03-04

### Fixed
- Calling `setEntities()` now clears a previously set `setEntity()` — the two are not meant to be combined; if both end up set anyway, `setEntity()` still takes priority

## [2.0] - 2024-03-20

### Added
- Laravel 11 support
- A custom `strToken*()` method on a model is now recognized for a plain top-level token too (e.g. `[order:total]` calling `strTokenTotal()`) — previously this only worked for tokens with a `:`-separated sub-part

### Changed
- Minimum supported Laravel version raised to 10 (dropped 5.6–9 support)

## [1.6.0] - 2023-06-15

### Changed
- Added Laravel 10 support

## [1.5.0] - 2023-03-08

### Added
- `token_split_character` config — customize the `:` separator used inside a token
- `token_match_pattern` config — customize the token regex entirely (e.g. switch from `[type:name]` to a different bracket/delimiter style)
- `can_traverse_relations` config — disable automatic traversal into Eloquent relations for nested tokens
- `disable_model_tokens` config, plus `strTokenWhitelist()` / `strTokenBlacklist()` methods on a model — restrict which fields/tokens a model exposes

## [1.4.0] - 2022-02-12

### Changed
- Added Laravel 9 support

## [1.3.0] - 2020-11-09

### Changed
- Added Laravel 8 support

## [1.2.2] - 2020-04-16

### Fixed
- `[config:...]` and `[var:...]` tokens no longer return an empty string for numeric/boolean values — only non-scalar values (arrays, objects) are rejected now

## [1.2.0] - 2020-03-03

### Changed
- Added Laravel 7 support

## [1.1.0] - 2020-02-25

### Added
- `setVar()` / `setVars()` — arbitrary key-value tokens not tied to any Eloquent model, e.g. `[var:myKey]`

## [1.0.0] - 2019-09-12

### Added
- Initial stable release: `[type:field]` token resolution against Eloquent models, `setEntity()` / `setEntities()`, relation traversal, custom `strToken*()` methods on models, `[date:...]` and `[config:...]` tokens, Laravel 6 support

## [0.5.1] - 2019-05-09

### Changed
- Added Laravel 5.8 support

## [0.4.0] - 2019-02-10

### Added
- Support for resolving tokens against multiple entities at once (`setEntities()`)

## [0.2.1] - 2018-10-28

### Added
- `many` relations resolve using the first related model
- Taxonomy relation support (`tx` prefix) for [fomvasss/laravel-taxonomy](https://github.com/fomvasss/laravel-taxonomy)

## [0.0.1] - 2018-10-27

### Added
- Initial release
