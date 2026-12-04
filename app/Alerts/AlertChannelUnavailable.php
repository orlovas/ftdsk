<?php

namespace App\Alerts;

use RuntimeException;

/**
 * Žinutė nepristatyta (nėra ryšio, Telegram atsisakė). Pranešime niekada nėra adreso su botui skirtu žetonu.
 */
final class AlertChannelUnavailable extends RuntimeException {}
