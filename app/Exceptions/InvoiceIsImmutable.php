<?php

namespace App\Exceptions;

use LogicException;

/**
 * Išduotas dokumentas nesikeičia (D-276): taisoma tik nauju dokumentu.
 */
final class InvoiceIsImmutable extends LogicException {}
