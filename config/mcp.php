<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Where an app may be connected from
    |--------------------------------------------------------------------------
    |
    | An AI assistant that a person connects to their account names an
    | address the access is sent to. Any app can register itself, so only
    | the addresses of known assistants are taken: with every address
    | allowed, a link from a stranger could ask a signed-in admin to hand
    | access to the stranger's own site. A program on the person's own
    | computer (localhost) is always among them.
    |
    | ponytail: a fixed list. An assistant that is not on it still connects
    | with a token made under Settings, API tokens; move the list into the
    | settings when installations ask for other assistants.
    |
    */

    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'https://chatgpt.com',
        'https://vscode.dev',
        'http://localhost',
        'http://127.0.0.1',
    ],

    /*
    |--------------------------------------------------------------------------
    | Desktop apps
    |--------------------------------------------------------------------------
    |
    | A desktop app takes its access back through an address of its own
    | kind instead of a web address. These kinds are taken.
    |
    */

    'custom_schemes' => [
        'claude',
        'cursor',
        'vscode',
    ],

];
