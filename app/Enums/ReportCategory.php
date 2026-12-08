<?php

namespace App\Enums;

/**
 * Pranešimo apie turinį kategorija (D-304). Reikšmė saugoma duomenų bazėje, todėl nekeičiama.
 */
enum ReportCategory: string
{
    // Vaikų seksualinis išnaudojimas: el. paštas neprivalomas (DSA 16 str. 2 d. c p.), perspėjime – „skubu“ (D-271).
    case Csam = 'csam';
    case Copyright = 'copyright';
    case Privacy = 'privacy';
    case Other = 'other';

    public function needsContact(): bool
    {
        return $this !== self::Csam;
    }

    public function isUrgent(): bool
    {
        return $this === self::Csam;
    }

    public function label(): string
    {
        return (string) __('ftdsk.report.category.'.$this->value);
    }
}
