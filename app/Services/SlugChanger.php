<?php

namespace App\Services;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Models\Account;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fotografo adreso dalies keitimas pačio fotografo (D-346): kol paskyra neturi nė vienos paskelbtos galerijos. Kas buvo
 * paskelbta, išlieka „paskelbta“ ir paskelbtos galerijos adresas (ftd.sk/{adresas}/…) jau galėjo patekti klientui, todėl
 * po pirmo paskelbimo adresas nebekeičiamas. Senas adresas atsilaisvina iškart.
 *
 * Patikra ir keitimas vyksta vienoje transakcijoje su paskyros eilutės užraktu; tą pačią eilutę užrakina ir
 * AlbumPublisher, todėl skelbimas ir keitimas viens kito nesumaišo. Adreso formą ir rezervuotus vardus tikrina
 * PhotographerSlug (SlugPolicy) – kvietėjas prieš šią klasę.
 */
final class SlugChanger
{
    public function __construct(private readonly ActionLog $log) {}

    /** Ar adreso keisti nebegalima: bent viena paskyros galerija kada nors buvo paskelbta (net jei vėliau išmesta į šiukšliadėžę). */
    public static function isLocked(Account $account): bool
    {
        return $account->albums()->whereNotNull('published_at')->exists();
    }

    /**
     * @throws ValidationException klaida laukelyje „slug“: adresas užrakintas, nepasikeitė arba jau užimtas
     */
    public function change(Account $account, string $slug, ?Request $request): void
    {
        try {
            DB::transaction(function () use ($account, $slug, $request): void {
                $locked = Account::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

                if (self::isLocked($locked)) {
                    throw ValidationException::withMessages(['slug' => __('ftdsk.slug.change_locked')]);
                }

                if ($locked->slug === $slug) {
                    throw ValidationException::withMessages(['slug' => __('ftdsk.slug.change_same')]);
                }

                $locked->slug = $slug;
                $locked->save();

                // Žurnale – tik faktas, be adresų (D-377): adreso dalyje gali būti vardas, o žurnalas nekeičiamas.
                $this->log->record(ActorType::System, null, LoggedAction::SlugChanged, $locked, [], $request);
            });
        } catch (UniqueConstraintViolationException) {
            // Kitas fotografas ką tik paėmė tą patį adresą: tikrinimas valdiklyje tik gražesniam pranešimui.
            throw ValidationException::withMessages(['slug' => __('ftdsk.slug.taken')]);
        }
    }
}
