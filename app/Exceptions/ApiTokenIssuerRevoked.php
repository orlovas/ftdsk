<?php

namespace App\Exceptions;

use RuntimeException;

/** Įrenginys, iš kurio prašomas tokenas, tuo metu jau atjungtas (pvz., ką tik pakeistas el. paštas). */
final class ApiTokenIssuerRevoked extends RuntimeException {}
