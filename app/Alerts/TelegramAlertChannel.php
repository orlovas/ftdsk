<?php

namespace App\Alerts;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * Žinutė į Telegram čatą per boto API (D-051). Botui skirtas žetonas yra adreso kelyje, todėl jis niekada
 * nepatenka į klaidų pranešimus: ryšio klaidos tekste yra visas adresas, ir jis čia pakeičiamas bendru tekstu.
 */
final class TelegramAlertChannel implements AlertChannel
{
    private const MAX_TEXT_LENGTH = 4000;

    /**
     * @param  array{token: string|null, chat_id: string|null, timeout_seconds: int}  $config
     *
     * @throws InvalidArgumentException kai nustatymo trūksta ar žetonas neatrodo kaip žetonas (jo reikšmė nerodoma)
     */
    public function __construct(private readonly array $config)
    {
        foreach (['token', 'chat_id'] as $setting) {
            if (blank($config[$setting])) {
                throw new InvalidArgumentException('ftdsk.alerts.telegram.'.$setting.' is not set.');
            }
        }

        if (preg_match('/^\d+:[A-Za-z0-9_-]+\z/', (string) $config['token']) !== 1) {
            throw new InvalidArgumentException('ftdsk.alerts.telegram.token does not look like a bot token.');
        }
    }

    public function send(string $message): void
    {
        try {
            $response = Http::timeout($this->config['timeout_seconds'])
                ->asJson()
                ->post('https://api.telegram.org/bot'.$this->config['token'].'/sendMessage', [
                    'chat_id' => $this->config['chat_id'],
                    'text' => mb_substr($message, 0, self::MAX_TEXT_LENGTH),
                    'disable_web_page_preview' => true,
                ]);
        } catch (ConnectionException) {
            throw new AlertChannelUnavailable('Telegram is unreachable.');
        } catch (Throwable $exception) {
            // Bet kuri kita Http kliento klaida (nukreipimų riba ir pan.): jos tekste gali būti adresas su žetonu,
            // todėl perduodama tik klasė.
            throw new AlertChannelUnavailable('Telegram request failed: '.$exception::class);
        }

        if ($response->failed()) {
            throw new AlertChannelUnavailable('Telegram refused the message: HTTP '.$response->status().' '.(string) $response->json('description', ''));
        }
    }
}
