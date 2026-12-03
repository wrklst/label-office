<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | The addresses of the reverse proxies in front of the application, as a
    | comma-separated list, or "*" for whichever server hands the request
    | over. Only they are believed when they say that a visitor came over
    | HTTPS and from which address. Without it, an installation behind a
    | proxy that ends HTTPS builds its links for plain HTTP.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
