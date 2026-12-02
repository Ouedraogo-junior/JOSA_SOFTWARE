<?php

namespace App\Modules\Documents\Support;

/**
 * Montant en toutes lettres, en français (orthographe traditionnelle des documents administratifs).
 * 10 625 000 → « dix millions six cent vingt-cinq mille ». Même règle que l'interface (enLettres.ts).
 */
class NumberToWords
{
    private const UNITS = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];

    private const TENS = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante'];

    public static function convert(int|float $value): string
    {
        $n = (int) round(abs($value));
        if ($n === 0) {
            return 'zéro';
        }
        $parts = [];
        foreach ([[1_000_000_000, 'milliard'], [1_000_000, 'million']] as [$size, $word]) {
            $q = intdiv($n, $size);
            if ($q > 0) {
                $parts[] = self::below1000($q, true).' '.$word.($q > 1 ? 's' : '');
                $n %= $size;
            }
        }
        $thousands = intdiv($n, 1000);
        if ($thousands > 0) {
            $parts[] = $thousands === 1 ? 'mille' : self::below1000($thousands, false).' mille';
            $n %= 1000;
        }
        if ($n > 0) {
            $parts[] = self::below1000($n, true);
        }

        return ($value < 0 ? 'moins ' : '').implode(' ', $parts);
    }

    /** Avec majuscule initiale : « Dix millions six cent vingt-cinq mille ». */
    public static function capitalized(int|float $value): string
    {
        $words = self::convert($value);

        return mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);
    }

    private static function below100(int $n, bool $plural): string
    {
        if ($n < 20) {
            return self::UNITS[$n];
        }
        $t = intdiv($n, 10);
        $u = $n % 10;
        if ($t <= 6) {
            return self::TENS[$t].($u === 0 ? '' : ($u === 1 ? ' et un' : '-'.self::UNITS[$u]));
        }
        if ($t === 7) {
            return 'soixante'.($u === 1 ? ' et onze' : '-'.self::UNITS[10 + $u]);
        }
        if ($n === 80) {
            return $plural ? 'quatre-vingts' : 'quatre-vingt';
        }

        return 'quatre-vingt-'.self::UNITS[$n - 80];
    }

    private static function below1000(int $n, bool $plural): string
    {
        $h = intdiv($n, 100);
        $r = $n % 100;
        $out = '';
        if ($h > 0) {
            $out = $h === 1 ? 'cent' : self::UNITS[$h].' cent'.($r === 0 && $plural ? 's' : '');
        }
        if ($r > 0) {
            $out .= ($out ? ' ' : '').self::below100($r, $plural);
        }

        return $out;
    }
}
