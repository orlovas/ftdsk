<?php

namespace Tests\Support;

/**
 * Testai, kurie tikrina darbuotojų paslaugas compose failuose: duomenų tiekėjas abiem failams.
 */
trait ComposeFiles
{
    /**
     * Vietinė aplinka ir serveris (PR 7) turi tuos pačius darbuotojus.
     *
     * @return array<string, array{string}>
     */
    public static function composeFiles(): array
    {
        return ['local' => ['compose.yaml'], 'server' => ['compose.prod.yaml']];
    }
}
