<?php

namespace App\Exceptions;

use RuntimeException;

/** Kol klientas skaitė, praėjo dar viena para ir grąžinama suma sumažėjo: ji parodoma iš naujo, niekas neatšaukiama. */
final class WithdrawalAmountChanged extends RuntimeException {}
