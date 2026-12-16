<?php

namespace App\Http\Controllers;

use App\Models\EmailChangeRequest;
use App\Services\EmailChangeApplier;
use App\Support\TokenPage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * W5b: el. pašto keitimo patvirtinimas (D-208). GET tik parodo, ką patvirtins, POST pritaiko: pašto skeneriai, kurie
 * atidaro nuorodas laiške, keitimo neįvykdo. Abu atsakymai – be talpinimo ir be Referer žetonui.
 */
final class EmailChangeController extends Controller
{
    public function show(string $token): Response
    {
        $change = EmailChangeRequest::findByToken($token);

        if ($change === null) {
            return $this->unusable(EmailChangeApplier::NOT_FOUND, 404);
        }

        if (! $change->usable()) {
            return $this->unusable(EmailChangeApplier::EXPIRED, 410);
        }

        return TokenPage::harden(response()->view('email-change.show', ['email' => $change->new_email, 'token' => $token]));
    }

    public function apply(Request $request, EmailChangeApplier $applier, string $token): Response
    {
        $result = $applier->apply($token, $request);

        return match ($result) {
            EmailChangeApplier::CHANGED => TokenPage::harden(response()->view('email-change.done')),
            EmailChangeApplier::NOT_FOUND => $this->unusable($result, 404),
            EmailChangeApplier::EXPIRED => $this->unusable($result, 410),
            EmailChangeApplier::TAKEN => $this->unusable($result, 409),
        };
    }

    private function unusable(string $reason, int $status): Response
    {
        return TokenPage::harden(response()->view('email-change.unusable', ['reason' => $reason], $status));
    }
}
