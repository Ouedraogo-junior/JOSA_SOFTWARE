<?php

namespace App\Modules\Core\Support;

/**
 * Recherche de la barre du haut : chaque module propose ses résultats
 * [type, label, sub, link], par ordre d'importance.
 */
class Search
{
    /** @var array<callable(string): iterable<array>> */
    private array $sources = [];

    public function register(callable $source): void
    {
        $this->sources[] = $source;
    }

    public function find(string $q, int $limit = 12): array
    {
        $out = [];
        foreach ($this->sources as $source) {
            foreach ($source($q) as $row) {
                $out[] = $row + ['sub' => null];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** Motif LIKE sûr. */
    public static function like(string $q): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q).'%';
    }
}
