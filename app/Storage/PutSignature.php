<?php

namespace App\Storage;

use Aws\Signature\S3SignatureV4;

/**
 * Pasirašytam PUT įtraukia Content-Length ir If-None-Match į pasirašytas antraštes.
 *
 * AWS SDK šios antraštės pasirašomose nuorodose nepasirašo (SignatureV4::getHeaderBlacklist(): content-length,
 * if-none-match ir kt.), todėl „ContentLength“ PutObject komandoje pats savaime nieko neriboja: SignedHeaders
 * lieka „host“ ir pagal nuorodą galima įkelti bet kokio dydžio objektą. Čia content-length iš sąrašo išimamas,
 * ir saugykla atmeta PUT, kurio dydis nesutampa su pasirašytu (S3: SignatureDoesNotMatch, 403).
 *
 * Naudojama tik nuorodoms, kurias gauna naršyklė (OriginalStore::uploadUrl), ne programos pačios užklausoms.
 */
final class PutSignature extends S3SignatureV4
{
    /**
     * @return array<string, true>
     */
    protected function getHeaderBlacklist(): array
    {
        $blacklist = parent::getHeaderBlacklist();

        unset($blacklist['content-length'], $blacklist['if-none-match']);

        return $blacklist;
    }
}
