<?php

namespace App\Storage;

use RuntimeException;

/**
 * Saugykla neatsakė arba atsakė klaida: apie objektą nieko nežinome, bandyti reikia vėliau.
 */
final class OriginalStoreUnavailable extends RuntimeException {}
