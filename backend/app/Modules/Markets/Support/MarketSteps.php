<?php

namespace App\Modules\Markets\Support;

use App\Modules\Markets\Models\Market;

/**
 * Les 12 étapes d'un marché public (maquette et cahier des charges).
 *
 * Règles :
 * - une étape terminée débloque la suivante ;
 * - les étapes 1 (achat) et 2 (caution) ne bloquent pas : on peut passer à l'offre financière
 *   sans les avoir terminées (cahier des charges v0.2) ; elles restent alors « à compléter » ;
 * - l'étape 6 (dossier administratif) ne bloque pas non plus ;
 * - les étapes 10 à 12 sont réservées à l'administrateur ;
 * - « part » : partie du développement qui livre l'étape (null = disponible).
 */
class MarketSteps
{
    public const STEPS = [
        ['key' => 'achat', 'title' => 'Achat du dossier', 'blocking' => false, 'admin' => false, 'part' => null],
        ['key' => 'caution', 'title' => 'Demande de caution', 'blocking' => false, 'admin' => false, 'part' => null],
        ['key' => 'financiere', 'title' => 'Offre financière', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'technique', 'title' => 'Offre technique', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'soumission', 'title' => 'Soumission', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'administratif', 'title' => 'Dossier administratif', 'blocking' => false, 'admin' => false, 'part' => null],
        ['key' => 'resultat', 'title' => 'Résultat', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'contrat', 'title' => 'Contrat et OS', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'enregistrement', 'title' => 'Enregistrement', 'blocking' => true, 'admin' => false, 'part' => null],
        ['key' => 'financement', 'title' => 'Financement', 'blocking' => true, 'admin' => true, 'part' => null],
        ['key' => 'execution', 'title' => 'Exécution', 'blocking' => true, 'admin' => true, 'part' => null],
        ['key' => 'paiement', 'title' => 'Paiement', 'blocking' => true, 'admin' => true, 'part' => null],
    ];

    /** Statuts de la maquette, selon l'étape en cours. */
    public const STATUSES = [
        'preparation' => 'En préparation',
        'soumis' => 'Soumis',
        'resultat_attendu' => 'Résultat attendu',
        'gagne' => 'Gagné',
        'en_execution' => 'En exécution',
        'paiement' => 'Paiement',
        'perdu' => 'Perdu',
        'en_recours' => 'En recours',
        'cloture' => 'Clôturé',
    ];

    /** Pièces de l'offre technique (cahier des charges, étape 4), dans l'ordre d'assemblage. */
    public const TECHNICAL_PIECES = [
        'garde' => 'Page de garde',
        'candidat' => 'Formulaire de renseignements sur le candidat',
        'procuration' => 'Procuration du signataire',
        'qualification_infos' => 'Renseignements sur la qualification',
        'personnel' => 'Tableau du personnel proposé',
        'qualification_form' => 'Formulaire de qualification',
        'ethique' => "Engagement au code d'éthique et de déontologie",
        'garantie' => 'Engagement de garantie',
        'fournitures' => 'Liste des fournitures et calendrier de livraison',
        'specifications' => 'Résumé des spécifications techniques',
        'attestations' => 'Attestations de travail',
        'cv' => 'CV du personnel proposé',
    ];

    /** Pièces du dossier de paiement (étape 12). */
    public const PAYMENT_PIECES = [
        'aje' => 'Attestation AJE (liquidation)',
        'pv' => 'PV de réception',
        'livraison' => 'Bordereau de livraison',
        'contrat' => 'Contrat enregistré',
        'facture' => 'Facture définitive timbrée (500 F) avec sticker des impôts',
    ];

    public static function keys(): array
    {
        return array_column(self::STEPS, 'key');
    }

    public static function index(string $key): int
    {
        $i = array_search($key, self::keys(), true);

        return $i === false ? -1 : $i;
    }

    public static function get(string $key): ?array
    {
        $i = self::index($key);

        return $i < 0 ? null : self::STEPS[$i];
    }

    /** Une étape est ouverte quand toutes les étapes bloquantes qui la précèdent sont terminées. */
    public static function accessible(Market $market, string $key): bool
    {
        $done = $market->completed_steps ?? [];
        foreach (array_slice(self::STEPS, 0, self::index($key)) as $step) {
            if ($step['blocking'] && ! in_array($step['key'], $done, true)) {
                return false;
            }
        }

        return true;
    }

    /** Étape en cours : la première non terminée après la dernière étape terminée. */
    public static function current(array $done): string
    {
        $last = -1;
        foreach (self::STEPS as $i => $step) {
            if (in_array($step['key'], $done, true)) {
                $last = $i;
            }
        }
        foreach (array_slice(self::STEPS, $last + 1) as $step) {
            if (! in_array($step['key'], $done, true)) {
                return $step['key'];
            }
        }

        return 'paiement';
    }

    /** Statut affiché, d'après l'étape en cours (perdu, en recours et clôturé sont posés par les étapes 6 et 11). */
    public static function status(string $current): string
    {
        return match (true) {
            self::index($current) <= self::index('technique') => 'preparation',
            $current === 'soumission' => 'soumis',
            $current === 'administratif', $current === 'resultat' => 'resultat_attendu',
            self::index($current) <= self::index('financement') => 'gagne',
            $current === 'execution' => 'en_execution',
            default => 'paiement',
        };
    }

    /**
     * État de chaque étape pour le stepper :
     * done (terminée), current (en cours), todo (passée sans être terminée : à compléter),
     * upcoming (pas encore atteinte), avec « open » si on peut l'ouvrir.
     */
    public static function states(Market $market, bool $isAdmin): array
    {
        $done = $market->completed_steps ?? [];
        $currentIndex = self::index($market->current_step);

        return array_map(function (array $step, int $i) use ($market, $done, $currentIndex, $isAdmin) {
            $state = match (true) {
                in_array($step['key'], $done, true) => 'done',
                $i === $currentIndex => 'current',
                $i < $currentIndex => 'todo',
                default => 'upcoming',
            };

            return [
                'key' => $step['key'],
                'number' => $i + 1,
                'title' => $step['title'],
                'state' => $state,
                'blocking' => $step['blocking'],
                'admin' => $step['admin'],
                'locked_for_me' => $step['admin'] && ! $isAdmin,
                'open' => self::accessible($market, $step['key']),
                'available' => $step['part'] === null,
                'part' => $step['part'],
            ];
        }, self::STEPS, array_keys(self::STEPS));
    }
}
