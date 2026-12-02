<?php

namespace App\Modules\Core\Support;

/**
 * Alertes affichées sous la cloche de la barre du haut.
 *
 * Chaque module enregistre une source d'alertes au démarrage (pièces qui expirent,
 * dépenses à valider, dates de dépôt…). Une source renvoie une liste d'alertes :
 * [
 *   'key' => identifiant stable, 'icon' => nom d'icône, 'tone' => red|orange|amber|blue|green,
 *   'title' => texte principal, 'subtitle' => précision, 'link' => page à ouvrir,
 *   'admin_only' => réservée à l'administrateur,
 * ]
 */
class Alerts
{
    private const ORDER = ['red' => 0, 'orange' => 1, 'amber' => 2, 'blue' => 3, 'green' => 4];

    /** @var array<callable(CurrentStructure): iterable<array>> */
    private array $sources = [];

    public function register(callable $source): void
    {
        $this->sources[] = $source;
    }

    /** Alertes de la structure active visibles par l'utilisateur, les plus urgentes d'abord. */
    public function forCurrentUser(CurrentStructure $current): array
    {
        $alerts = [];
        foreach ($this->sources as $source) {
            foreach ($source($current) as $alert) {
                if (! empty($alert['admin_only']) && ! $current->isAdmin()) {
                    continue;
                }
                $alerts[] = $alert + ['subtitle' => null, 'link' => null, 'admin_only' => false];
            }
        }

        usort($alerts, fn ($a, $b) => (self::ORDER[$a['tone']] ?? 9) <=> (self::ORDER[$b['tone']] ?? 9));

        return $alerts;
    }
}
