<?php

namespace App\Services\DotAssistant;

interface IntentSuggestion
{
    public function suggest(string $command, array $allowedActions): ?string;
}
