<?php

namespace App\Enums;

/**
 * Administratoriaus rašymo veiksmai (ADR-B17, D-204): baltasis POST maršrutų sąrašas ir teisės pagal vaidmenį.
 * Naujas veiksmas = vienas atvejis čia + valdiklis su maršrutu, kurio middleware – AuthorizeAdminAction::for(atvejis).
 * Kad kiekvienas ne GET maršrutas /admin turi šį middleware ir kiekvienas atvejis – ne daugiau kaip vieną maršrutą,
 * tikrina tests/Feature/Admin/AdminActionRoutesTest.
 *
 * Reikšmė patenka į action_log (meta „action“), todėl jos nekeičiamos.
 */
enum AdminAction: string
{
    // W3: išduoti kvietimą (D-209).
    case IssueInvite = 'issue_invite';
    // W4: išsiųsti prisijungimo nuorodą į jau išsaugotą paskyros el. paštą.
    case SendLoginLink = 'send_login_link';
    // W5: pakeisti paskyros el. paštą (D-208).
    case ChangeEmail = 'change_email';
    // R2: užblokuoti galeriją pagal pagrįstą pranešimą ir nuimti blokavimą (D-272).
    case BlockAlbum = 'block_album';
    case UnblockAlbum = 'unblock_album';
    // LIM3: pakeisti paskyros sąlygas – tarifą, jo pabaigą ir sutartas ribas (D-326).
    case ChangeTerms = 'change_terms';
    // D-495: nuimti ginčo žymą (accounts.payment_disputed_at), kad paskyra vėl galėtų pirkti ftdsk+.
    case ClearDispute = 'clear_dispute';
    // D-452: pradėti visų albumų eksportą uždarant paslaugą ar nutraukiant sutartį.
    case RequestExport = 'request_export';
    // D-490: mėnesio CSV buhalterijai – jame pirkėjų rekvizitai.
    case ExportAccounting = 'export_accounting';

    /**
     * owner gali viską, support – tik išsiųsti prisijungimo nuorodą (D-204).
     */
    public function allows(AdminRole $role): bool
    {
        // Ir čia match be default: naujo atvejio teisės nustatomos aiškiai.
        return match ($this) {
            self::SendLoginLink => true,
            self::IssueInvite, self::ChangeEmail, self::BlockAlbum, self::UnblockAlbum, self::ChangeTerms, self::ClearDispute, self::RequestExport, self::ExportAccounting => $role === AdminRole::Owner,
        };
    }

    /**
     * Ar veiksmui reikia šviežio TOTP kodo (D-203). Dabar – visiems: visi atvejai rašo. match be default: naujas
     * atvejis, neįrašytas čia, krenta teste, o ne tyliai gauna vieną ar kitą atsakymą.
     */
    public function needsStepUp(): bool
    {
        return match ($this) {
            self::IssueInvite, self::SendLoginLink, self::ChangeEmail, self::BlockAlbum, self::UnblockAlbum, self::ChangeTerms, self::ClearDispute, self::RequestExport, self::ExportAccounting => true,
        };
    }
}
