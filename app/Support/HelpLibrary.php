<?php

namespace App\Support;

/**
 * Pagalbos straipsniai iš failų. Failo vieta yra ir adresas: {kalba}/{temos adreso dalis}/{straipsnis}.md. Temų kalbų porą
 * sieja topics.php, straipsnių – antraštės „key“. Adreso dalys iš užklausos čia tik palyginamos su tuo, kas rasta diske,
 * ir į failų kelius nepatenka.
 */
final class HelpLibrary
{
    private readonly string $root;

    public function __construct(?string $root = null)
    {
        $this->root = $root ?? resource_path('help');
    }

    /**
     * @return array<string, array<string, string>> temos raktas => kalba => adreso dalis ir „photo“, rodymo tvarka
     */
    public function topics(): array
    {
        return require $this->root.'/topics.php';
    }

    public function topicSlug(string $topic, string $locale): string
    {
        return $this->topics()[$topic][$locale];
    }

    public function topicKey(string $locale, string $slug): ?string
    {
        foreach ($this->topics() as $key => $slugs) {
            if ($slugs[$locale] === $slug) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<string, HelpArticle> adreso dalis => straipsnis, temos tvarka
     */
    public function articles(string $topic, string $locale): array
    {
        $articles = [];

        foreach (glob($this->root.'/'.$locale.'/'.$this->topicSlug($topic, $locale).'/*.md') ?: [] as $path) {
            $article = HelpArticle::fromFile($path);
            $articles[$article->slug] = $article;
        }

        uasort($articles, fn (HelpArticle $a, HelpArticle $b): int => [$a->order, $a->slug] <=> [$b->order, $b->slug]);

        return $articles;
    }

    /** Tas pats straipsnis kita kalba. */
    public function pair(HelpArticle $article, string $topic, string $locale): ?HelpArticle
    {
        return array_find($this->articles($topic, $locale), fn (HelpArticle $other): bool => $other->key === $article->key);
    }
}
