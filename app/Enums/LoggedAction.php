<?php

namespace App\Enums;

/**
 * Veiksmai, kurie rašomi į action_log (D-205). Reikšmė saugoma duomenų bazėje, todėl jos nekeičiamos.
 */
enum LoggedAction: string
{
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case AdminCreated = 'admin_created';
    case AdminDisabled = 'admin_disabled';
    case AdminTotpReset = 'admin_totp_reset';
}
