<?php

return [
    'local_checkout' => env('SHOP_LOCAL_CHECKOUT', false),
    'telegram_token' => env('TELEGRAM_BOT_TOKEN', ''),
    'telegram_bot_username' => env('TELEGRAM_BOT_USERNAME', 'MorningCafe8Bot'),
    'telegram_webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
    'telegram_app_url' => env('TELEGRAM_MINI_APP_URL', ''),
    'telegram_admin_chat_id' => env('TELEGRAM_ADMIN_CHAT_ID', ''),
    'large_surcharge' => 50,
    'pickup_minutes' => [15, 30, 45],
    'sizes' => ['S', 'M', 'L'],
    'sweetness' => ['0', '25', '50', '75', '100'],
    'menu' => [
        ['Palm Sugar Latte','ឡាតេស្ករត្នោត',325,'coffee','iced'],
        ['Iced Americano','អាមេរិកាណូទឹកកក',200,'coffee','iced'],
        ['Flat White','ហ្វ្លាតវ៉ាយ',275,'coffee','hot'],
        ['Butter Croissant','គ្រួសង់ប៊ឺ',200,'bakes'],
        ['Iced Matcha Latte','ម៉ាត់ឆាឡាតេទឹកកក',350,'tea','iced'],
        ['Chocolate Cookie','ខូគីសូកូឡា',150,'bakes'],
    ],
];
