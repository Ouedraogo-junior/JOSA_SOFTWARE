<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Carbon;

/**
 * Tableau de bord (cahier des charges section 8) : chaque module y ajoute sa partie
 * (marchés, commandes, dépenses). Pas de montants : seulement l'état de l'activité.
 */
class Dashboard
{
    public const PERIODS = [
        'annee' => 'Cette année',
        '12mois' => '12 derniers mois',
        'tout' => 'Depuis le début',
    ];

    /** @var array<string, callable(array{from: ?Carbon, to: Carbon}): array> */
    private array $sections = [];

    public function register(string $key, callable $section): void
    {
        $this->sections[$key] = $section;
    }

    /** @return array{from: ?Carbon, to: Carbon} */
    public static function range(string $period): array
    {
        $to = Carbon::today()->endOfDay();

        return match ($period) {
            '12mois' => ['from' => Carbon::today()->subYear()->addDay(), 'to' => $to],
            'tout' => ['from' => null, 'to' => $to],
            default => ['from' => Carbon::today()->startOfYear(), 'to' => $to],
        };
    }

    public function build(string $period): array
    {
        $range = self::range($period);

        return [
            'period' => ['key' => $period, 'label' => self::PERIODS[$period], 'from' => $range['from']?->toDateString(), 'to' => $range['to']->toDateString()],
            'periods' => collect(self::PERIODS)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'sections' => array_map(fn (callable $s) => $s($range), $this->sections),
        ];
    }
}
