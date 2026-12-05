<?php

return [
    // Disabled by default: existing QR-only cards still validate publicly.
    // Enable temporarily only for a controlled transition of older eight-digit cards.
    'legacy_login' => (bool) env('CAMPODOT_LEGACY_LOGIN', false),
];
