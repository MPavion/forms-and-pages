<?php

/*
 * AI reports. Keys, the default provider and the monthly cap are entered under Admin > Settings (stored encrypted);
 * this file only holds things that change with the AI companies' price lists. Update the prices when they change.
 */
return [
    'providers' => [
        'anthropic' => ['label' => 'Claude (Anthropic)', 'model' => 'claude-opus-5-5'],
        'gemini' => ['label' => 'Gemini (Google)', 'model' => 'gemini-3.5-flash-lite'],
        'openai' => ['label' => 'ChatGPT (OpenAI)', 'model' => 'gpt-6.1-terra'],
    ],

    // US dollars per million tokens (input, output), from each company's price page, December 2026.
    'prices' => [
        'claude-opus-5-5' => [4.00, 20.00],
        'claude-sonnet-5-5' => [2.00, 10.00],
        'claude-haiku-5-5' => [0.10, 0.50],
        'gemini-3.5-flash-lite' => [0.30, 2.50],
        'gemini-3.1-pro-preview' => [2.00, 12.00],
        'gpt-6.1-terra' => [1.00, 5.00],
        'gpt-6.2-sol' => [2.00, 10.00],
        'gpt-6-luna' => [0.10, 0.50],
    ],
    // A model not in the list above is counted at this price, so the cap errs on the safe side.
    'unknown_price' => [10.00, 50.00],

    // Turns the dollar prices into pounds for the monthly cap.
    'gbp_per_usd' => 0.80,

    'default_cap_gbp' => 10,

    'max_output_tokens' => 8000,

    // Martin's brain, where marking criteria are kept. The token is entered under Admin > Settings.
    'brain_url' => 'https://brain.pavion.net/mcp',
    // PDF reports (Browsershot). Only needed when node, npm or Chrome are not where Browsershot looks.
    'pdf' => ['node' => env('BROWSERSHOT_NODE'), 'npm' => env('BROWSERSHOT_NPM'), 'chrome' => env('BROWSERSHOT_CHROME'),
        'node_modules' => env('BROWSERSHOT_NODE_MODULES')], // Puppeteer installed outside the app folder
];
