<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kabineto veiksmas su prenumerata negalimas dabar: nėra gyvos prenumeratos, jau atšaukta, bandymo laikotarpis ar tas pats
 * intervalas. Tai ne Stripe klaida (ji – PaymentGatewayFailed), o pati užklausa netinka paskyros būsenai.
 */
final class SubscriptionActionNotAvailable extends RuntimeException {}
