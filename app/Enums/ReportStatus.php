<?php

namespace App\Enums;

/**
 * Pranešimo būsena (D-304): naujas, pagal jį imtasi veiksmų (galerija užblokuota, D-272) arba atmestas.
 * Reikšmė saugoma duomenų bazėje, todėl nekeičiama.
 */
enum ReportStatus: string
{
    case New = 'new';
    case Actioned = 'actioned';
    case Rejected = 'rejected';
}
