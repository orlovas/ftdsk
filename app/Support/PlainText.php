<?php

namespace App\Support;

/**
 * Tekstas be valdymo ženklų, eilučių skyriklių ir krypties keitimo ženklų: toks rodomas svečiams ir spausdinamas sąskaitoje.
 * Viena taisyklė fotografo vardui (AccountController) ir pirkėjo formai (BillingProfileSaver).
 */
final class PlainText
{
    public const string PATTERN = '/^[^\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+$/uD';
}
