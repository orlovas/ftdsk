<?php

namespace App\Enums;

enum BuyerType: string
{
    /** Privatus asmuo: turi 14 dienų atsisakymo teisę (D-255). */
    case Person = 'person';

    /** Įmonė ar individuali veikla: 14 dienų atsisakymo nėra (D-460). */
    case Company = 'company';
}
