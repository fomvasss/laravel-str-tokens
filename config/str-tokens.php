<?php

return [

    /* -----------------------------------------------------------------
     |  Token syntax by default: 'brackets' ([type:field]) or 'mustache' ({{type.field}})
     |  Per call: StrToken::syntax('mustache')->...->replace()
     | -----------------------------------------------------------------
     */
    'syntax' => 'brackets',

    /* -----------------------------------------------------------------
     |  Customize how your tokens are parsed
     | -----------------------------------------------------------------
     */
    // 'can_traverse_relations' => false,

    // Overrides for the 'brackets' syntax only
    // 'token_split_character' => ':',
    // 'token_match_pattern' => '/\[([^\s\[\]:]*):([^\[\]]*)\]/',


    /* -----------------------------------------------------------------
     |  Date formats in tokens
     | -----------------------------------------------------------------
     */
    'date' => [
        'formats' => [
            'short' => 'm/d/Y - H:i',
            'medium' => 'D, m/d/Y - H:i',
            'long' => 'l, F j, Y - H:i',
            'time' => 'H:i:s',
            'date' => 'Y.m.d',
            'Y' => 'Y',
            'my' => 'm/y', // You can make own date format name: [date:my]
        ],
    ],


    /* -----------------------------------------------------------------
     |  Patterns disabled configs use in token
     | -----------------------------------------------------------------
     */
    'disable_configs' => [
        'app.key',
        'auth.*',
        'mail.*',
        'services.*',
        'password',
        '*token*',
    ],
    /* -----------------------------------------------------------------
     |  Patterns disabled configs use in token
     | -----------------------------------------------------------------
     */
    // 'disable_model_tokens' => [],

    /* -----------------------------------------------------------------
     |  Formatters result string
     | -----------------------------------------------------------------
     */
    'formatters' => [
        'trim' => 'trim', // You can use any PHP function as formatter
        'e' => 'e', // HTML-escape the value (Laravel's e() helper)
        'uppercase' => \Fomvasss\LaravelStrTokens\Formatters\UppercaseFormatter::class,
        'lowercase' => \Fomvasss\LaravelStrTokens\Formatters\LowercaseFormatter::class,
        'urlLink' => \Fomvasss\LaravelStrTokens\Formatters\UrlLinkFormatter::class,
        'clearHtml' => \Fomvasss\LaravelStrTokens\Formatters\ClearHtmlFormatter::class,
        'default' => \Fomvasss\LaravelStrTokens\Formatters\DefaultFormatter::class, // {{ deal.dueAt | default: "not set" }}
    ],
];
