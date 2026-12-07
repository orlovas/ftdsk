<?php

namespace App\Alerts;

use App\Enums\AdminAction;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Perspėjimas apie kiekvieną atliktą administratoriaus rašymo veiksmą (D-206). Žinutėje tik veiksmas, administratoriaus
 * id ir taikinio tipas su id: jokio el. pašto, adreso dalies, nuorodos ar vardų (žinutė eina į Telegram, WP-10).
 * Kviečia veiksmo valdiklis po sėkmės, per defer(): Telegram laukiamas iki 10 s, o atsakymas administratoriui neturi jo
 * laukti. Neišsiųsta žinutė veiksmo neatšaukia – jis jau įrašytas į action_log.
 */
final class AdminActionAlerts
{
    public function __construct(private readonly AlertSender $sender) {}

    public function performed(Admin $admin, AdminAction $action, Model $target): void
    {
        $this->sender->send(
            'ftdsk admin: '.$action->value.' by admin '.$admin->getKey().', '.Str::snake(class_basename($target)).' '.$target->getKey().'.',
            'Admin action alert not delivered.',
        );
    }
}
