<?php

namespace App\Storage;

use RuntimeException;

/**
 * Antroji saugykla neatsakė arba atsakė klaida: apie kopiją nieko nežinome, bandyti reikia vėliau.
 * SFTP neatskiria laikino sutrikimo nuo atsisakymo taip aiškiai kaip HTTP, todėl ir blogas nustatymas
 * ateina čia: jį parodo perspėjimas, kad nuotrauka per ilgai be kopijos (D-036).
 */
final class ArchiveStoreUnavailable extends RuntimeException {}
