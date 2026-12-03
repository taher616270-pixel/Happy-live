<?php

return [
    /*
    | The App Go Market: the fixed card on the App Features screen sends the admin here to get new features and add-ons.
    | Temporarily the company site; it becomes the market's own address with the App Go update that carries it.
    */
    'market_url' => env('APPGO_MARKET_URL', 'https://utdsoftware.com'),

    /* The card's art, by theme and size: <prefix>-{light,dark}-{lg,md,sm}.svg under public/ (no text in it, the text is HTML beside it). */
    'market_card_image_prefix' => 'images/app_features/appgo-market',
];
