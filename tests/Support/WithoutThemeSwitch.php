<?php

namespace Tests\Support;

/**
 * Temos perjungiklis (partials/theme) yra kiekviename puslapyje ir nieko nekeičia serveryje. Testas, kuris skaičiuoja
 * ekrano mygtukus, pirmiausia jį iškerpa, kad „vienintelis mygtukas – atsijungimas“ liktų tikra patikra.
 */
trait WithoutThemeSwitch
{
    protected function withoutThemeSwitch(string $html): string
    {
        $rest = preg_replace('#<div class="theme"[^>]* data-theme-switch hidden>.*?</div>#s', '', $html, -1, $count);

        $this->assertSame(1, $count, 'Puslapyje turi būti vienas temos perjungiklis.');

        return (string) $rest;
    }
}
