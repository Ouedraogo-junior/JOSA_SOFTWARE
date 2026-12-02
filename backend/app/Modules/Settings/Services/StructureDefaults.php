<?php

namespace App\Modules\Settings\Services;

use App\Modules\Core\Models\Structure;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ExpenseCategory;
use App\Modules\Settings\Models\ProcedureType;
use App\Modules\Settings\Models\Salutation;
use App\Modules\Settings\Models\Unit;
use Illuminate\Database\Eloquent\Model;

/**
 * Listes de départ d'une nouvelle structure. Appelé à la création de chaque structure ;
 * peut être relancé sans créer de doublon. Chaque structure modifie ensuite ses listes.
 */
class StructureDefaults
{
    public const BANKS = [
        'Bank Of Africa Burkina Faso',
        'Coris Bank International',
        'Ecobank Burkina',
        'Orabank Burkina',
        'Société Générale Burkina Faso',
        'United Bank for Africa Burkina',
    ];

    public const UNITS = [
        'Unité', 'Boîte', 'Carton', 'Paquet', 'Flacon', 'Bidon', 'Litre', 'Kilogramme', 'Rame', 'Lot', 'Forfait',
    ];

    public const PROCEDURE_TYPES = [
        'Demande de prix',
        'Demande de cotation',
        "Appel d'offres ouvert",
        "Appel d'offres restreint",
        'Entente directe',
    ];

    /** Formules d'appel proposées dans les lettres. */
    public const SALUTATIONS = [
        'Monsieur le Directeur',
        'Madame la Directrice',
        'Camarade Directeur',
        "Monsieur le Président de la Commission d'attribution des marchés",
    ];

    /** Catégories utilisées par les dépenses automatiques (code) puis libres. */
    public const EXPENSE_CATEGORIES = [
        ['code' => 'dossier', 'name' => 'Achat de dossier'],
        ['code' => 'caution', 'name' => 'Frais de caution'],
        ['code' => 'pieces', 'name' => 'Pièces administratives'],
        ['code' => 'enregistrement', 'name' => 'Impôts et enregistrement'],
        ['code' => 'marchandises', 'name' => 'Achat de marchandises'],
        ['code' => 'transport', 'name' => 'Transport'],
        ['code' => 'douane', 'name' => 'Douane'],
        ['code' => 'interets', 'name' => 'Intérêts bancaires'],
        ['code' => 'frais_generaux', 'name' => 'Frais généraux'],
    ];

    /**
     * Les 6 pièces administratives exigées au dépôt.
     * Durées de validité et coûts : VALEURS FICTIVES à confirmer par le client.
     */
    public const ADMIN_PIECES = [
        ['code' => 'ASF', 'name' => 'Attestation de situation fiscale', 'validity_days' => 90, 'default_cost' => 2000],
        ['code' => 'ASC', 'name' => 'Attestation de situation cotisante (CNSS)', 'validity_days' => 90, 'default_cost' => 2000],
        ['code' => 'AJE', 'name' => "Attestation de l'Agence judiciaire de l'État", 'validity_days' => 90, 'default_cost' => 2000],
        ['code' => 'DRTSS', 'name' => 'Attestation de la Direction régionale du travail et de la sécurité sociale', 'validity_days' => 90, 'default_cost' => 2000],
        ['code' => 'RCCM', 'name' => 'Registre du commerce et du crédit mobilier', 'validity_days' => null, 'default_cost' => 5000],
        ['code' => 'CNF', 'name' => 'Certificat de non faillite', 'validity_days' => 90, 'default_cost' => 2000],
    ];

    public function provision(Structure $structure): void
    {
        // structure_id est protégé contre l'affectation en masse : on l'autorise ici seulement.
        Model::unguarded(fn () => $this->createDefaults($structure->id));
    }

    private function createDefaults(int $sid): void
    {
        foreach ([Bank::class => self::BANKS, Unit::class => self::UNITS, ProcedureType::class => self::PROCEDURE_TYPES, Salutation::class => self::SALUTATIONS] as $model => $names) {
            foreach ($names as $name) {
                $model::withoutGlobalScopes()->firstOrCreate(['structure_id' => $sid, 'name' => $name]);
            }
        }

        foreach (self::EXPENSE_CATEGORIES as $category) {
            ExpenseCategory::withoutGlobalScopes()->firstOrCreate(
                ['structure_id' => $sid, 'code' => $category['code']],
                ['name' => $category['name']],
            );
        }

        foreach (self::ADMIN_PIECES as $position => $piece) {
            AdminPieceType::withoutGlobalScopes()->firstOrCreate(
                ['structure_id' => $sid, 'code' => $piece['code']],
                $piece + ['position' => $position + 1],
            );
        }
    }
}
