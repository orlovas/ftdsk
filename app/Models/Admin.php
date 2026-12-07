<?php

namespace App\Models;

use App\Enums\AdminRole;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Paslaugos savininko administratorius (ADR-B17, D-201). Kuriamas tik komanda ftdsk:admin-create.
 *
 * @property string $id
 * @property string $email
 * @property string $password_hash
 * @property string $totp_secret
 * @property int|null $totp_last_step
 * @property AdminRole $role
 * @property Carbon|null $disabled_at
 * @property Carbon|null $last_login_at
 */
class Admin extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use HasUlids;

    /**
     * Nė vieno masinio priskyrimo: kiekvieną lauką komanda ar paslauga nustato aiškiai.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /**
     * Niekada į masyvą ar JSON (pvz., jei kas nors išvestų modelį į žurnalą ar atsakymą).
     *
     * @var list<string>
     */
    protected $hidden = ['password_hash', 'totp_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'totp_secret' => 'encrypted',
            'totp_last_step' => 'integer',
            'role' => AdminRole::class,
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Administratoriaus el. paštas normalizuojamas taip pat kaip fotografo: vienas adresas – vienas įrašas.
     */
    public static function findByEmail(string $email): ?self
    {
        return self::query()->where('email', Account::normalizeEmail($email))->first();
    }

    /**
     * Prisijungęs administratorius iš guard „admin“ (ne numatytojo guard, D-200) – administravimo valdikliams po
     * AuthenticateAdmin. Be jo – programuotojo klaida (maršrutas be AuthenticateAdmin), ne tyliai praleista patikra.
     */
    public static function signedIn(Request $request): self
    {
        $admin = $request->user('admin');

        if (! $admin instanceof self) {
            throw new LogicException('This admin screen or action runs only after AuthenticateAdmin.');
        }

        return $admin;
    }

    /**
     * Guard „admin“ tikrina šį stulpelį (D-202).
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * „Prisiminti mane“ nėra (D-202): tuščias vardas išjungia remember žetoną.
     */
    public function getRememberTokenName(): string
    {
        return '';
    }
}
