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
    // Operatorius atšaukė paskyros (arba visų paskyrų, kai taikinys null) įrenginių sesijas ir API tokenus per ftdsk:revoke-sessions; be meta.
    case SessionsRevoked = 'sessions_revoked';
    // Rašymo veiksmo patvirtinimo kodas netiko (D-203); meta: action, locked.
    case StepUpFailed = 'step_up_failed';
    // Administratorius išdavė kvietimą (W3, D-209); taikinys – kvietimas, meta: plan, valid_days. Nuoroda nerašoma.
    case InviteIssued = 'invite_issued';
    // Operatorius atsisiuntė mėnesio CSV buhalterijai (D-490); taikinys – jis pats, meta: month.
    case AccountingExported = 'accounting_exported';
    // Administratorius išsiuntė prisijungimo nuorodą į išsaugotą paskyros el. paštą (W4, D-204); taikinys – paskyra, be meta.
    case LoginLinkSent = 'login_link_sent';
    // Administratorius paprašė pakeisti paskyros el. paštą (W5a, D-208); taikinys – paskyra, be meta (adresas nerašomas).
    case EmailChangeRequested = 'email_change_requested';
    // Fotografas patvirtino nuorodą ir el. paštas pakeistas (W5b, D-208); veikėjas – sistema, taikinys – paskyra, be meta.
    case EmailChanged = 'email_changed';
    // Fotografas sutiko su sąlygomis: registracijos formoje (G2, D-319) arba pakvietimo mygtuku „Pradėti“; veikėjas – sistema,
    // taikinys – paskyra, be meta.
    // Laikas – eilutės created_at; IP nerašomas (ActionLog::record be užklausos). Sąlygų versijos žurnale nėra.
    case TermsAccepted = 'terms_accepted';
    // Operatorius užblokavo galeriją (D-272) ir nuėmė blokavimą; taikinys – albumas, meta: report_id (jei pagal pranešimą).
    // Priežastis į žurnalą nerašoma (laisvas tekstas, WP-10): ji albume ir pranešime.
    case AlbumBlocked = 'album_blocked';
    case AlbumUnblocked = 'album_unblocked';
    // Pasibaigė ftdsk+ galiojimas, paskyra perkelta į Free (D-327, LIM2); veikėjas – komanda, taikinys – paskyra, be meta.
    case PlanExpired = 'plan_expired';
    // Administratorius pakeitė paskyros sąlygas (LIM3, D-326); taikinys – paskyra, meta: tik pakeisti laukai
    // (plan, plan_until, quota_bytes, max_file_bytes, max_devices, note_changed, referred_changed). Pastabos tekstas nerašomas (laisvas tekstas, WP-10).
    case AccountTermsChanged = 'account_terms_changed';
    // Operatorius nuėmė ginčo žymą (D-495); taikinys – paskyra, be meta.
    case DisputeCleared = 'dispute_cleared';
    // Operatorius pradėjo visų albumų eksportą (D-452); taikinys – paskyra, be meta: priežastis – account_exports.reason.
    case ExportRequested = 'export_requested';
    // Pirkėjas pateikė atsisakymo per 14 dienų pareiškimą (D-503, ToS 12); veikėjas – sistema, taikinys – paskyra,
    // meta: subscription. Pateikimo laikas – eilutės created_at; IP nerašomas. Ar pinigai grąžinti – ne čia, o invoices.
    case WithdrawalReceived = 'withdrawal_received';
    // Fotografas pats pakeitė adreso dalį, kol neturėjo paskelbtų galerijų (D-346); taikinys – paskyra,
    // meta nėra: senas ir naujas adresas į žurnalą nerašomi (D-377).
    case SlugChanged = 'slug_changed';

    // Administratorius atidarė fotografo duomenis (D-198, D-205): rašoma per ActionLog::viewed(), ne dažniau kaip kas valandą.
    case ViewAccount = 'view_account';
    case ViewAlbum = 'view_album';
    case ViewPhotos = 'view_photos';
    // Pranešimo apie turinį kortelė (D-273): joje pranešėjo vardas ir el. paštas.
    case ViewReport = 'view_report';

    public function isView(): bool
    {
        return str_starts_with($this->value, 'view_');
    }
}
