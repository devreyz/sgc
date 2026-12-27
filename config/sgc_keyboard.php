<?php

return [
    /*
    |--------------------------------------------------------------------------
    | SGC Keyboard (Teclado inteligente, sugestões e calculadora)
    |--------------------------------------------------------------------------
    | Defina SGC_KEYBOARD_ENABLED=false no .env para reverter instantaneamente
    | ao teclado nativo do dispositivo em toda a aplicação.
    */
    'enabled' => (bool) env('SGC_KEYBOARD_ENABLED', true),

    'max_suggestions' => (int) env('SGC_KEYBOARD_MAX_SUGGESTIONS', 8),
];
