<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Checkout Session negali būti sukurta: mygtukas dar neatsirado, nėra ko pirkti arba prenumerata jau gyva (B10).
 */
final class PurchaseNotAvailable extends RuntimeException {}
