<?php

namespace Database\Seeders;

use App\Modules\Administrative\Models\CompanyAdminPiece;
use App\Modules\Administrative\Models\Litigation;
use App\Modules\Administrative\Models\StaffMember;
use App\Modules\Catalog\Models\Client;
use App\Modules\Catalog\Models\Competitor;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Models\ExpenseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Données de démonstration de JOSA AMC, reprises de la maquette.
 * Les montants et dates sont fictifs.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $josa = Structure::where('rccm', 'BF-OUA-01-2025-M00666')->firstOrFail();
        app(CurrentStructure::class)->set($josa, Role::Admin);

        $products = [
            ['Chaise visiteur agent', 'Mobilier et matériel de bureau', 'Unité', null, 'Burkina Faso', 50000, 'Chaise sans accoudoir, tube rond 25 x 2 mm, assise et dossier rembourrés.'],
            ['Bureau agent', 'Mobilier et matériel de bureau', 'Unité', null, 'Burkina Faso', 300000, 'Bureau semi-métallique (métal-bois, contre-plaqué 20 mm), caisson 3 tiroirs.'],
            ['Armoire métallique deux battants', 'Mobilier et matériel de bureau', 'Unité', null, 'Burkina Faso', 200000, 'H 200 x L 100 x P 45 cm, 5 rayons, 2 battants à serrure.'],
            ['Tensiomètre électronique', 'Équipement médical', 'Unité', null, 'Japon', 45000, 'Bras, mémoire 60 mesures, brassard adulte.'],
            ["Lit d'hospitalisation à manivelle", 'Mobilier médical', 'Unité', null, 'Turquie', 385000, '2 manivelles, barrières latérales, roues à frein.'],
            ['Compresses stériles 10 x 10', 'Consommable médico-chirurgical', 'Paquet', 'Paquet de 50', 'Inde', 3800, 'Gaze hydrophile 12 plis.'],
            ['Seringue 5 ml avec aiguille', 'Consommable médico-chirurgical', 'Carton', 'Carton de 100', 'Chine', 6500, 'Usage unique, stérile.'],
            ["Gants d'examen non stériles", 'Consommable médico-chirurgical', 'Boîte', 'Boîte de 100', 'Malaisie', 4500, 'Latex, non poudrés.'],
            ['Vinaigre blanc', "Produit d'hygiène", 'Bidon', 'Bidon de 5 L', 'Burkina Faso', 3500, null],
            ['Eau de Javel', "Produit d'hygiène", 'Bidon', 'Bidon de 5 L', 'Burkina Faso', 3000, 'Concentration 12°.'],
            ['Savon liquide', "Produit d'hygiène", 'Bidon', 'Bidon de 5 L', 'Burkina Faso', 6000, null],
            ['Savon en poudre', "Produit d'hygiène", 'Paquet', 'Paquet de 1 kg', 'Burkina Faso', 1500, null],
        ];
        foreach ($products as [$designation, $category, $unit, $packaging, $origin, $price, $spec]) {
            Product::firstOrCreate(['designation' => $designation], [
                'category' => $category, 'unit' => $unit, 'packaging' => $packaging,
                'origin_country' => $origin, 'reference_price' => $price, 'proposed_spec' => $spec,
            ]);
        }

        $authorities = [
            ['Centre Hospitalier Régional de Dori', 'CHR-DR', 'Dori'],
            ['Centre Hospitalier Universitaire Yalgado Ouédraogo', 'CHU-YO', 'Ouagadougou'],
            ['Centre Hospitalier Universitaire de Bogodogo', 'CHU-B', 'Ouagadougou'],
            ['Centre Médical avec Antenne chirurgicale de Pissy', 'CMA Pissy', 'Ouagadougou'],
            ['Direction Régionale de la Santé du Centre-Est', 'DRS-CE', 'Tenkodogo'],
        ];
        foreach ($authorities as [$name, $acronym, $city]) {
            ContractingAuthority::firstOrCreate(['name' => $name], ['acronym' => $acronym, 'city' => $city]);
        }

        foreach (['Faso Équipements SARL', 'Hygiène Plus SARL', 'Medicare Afrique', 'Sahel Mobilier'] as $name) {
            Competitor::firstOrCreate(['name' => $name]);
        }

        Client::firstOrCreate(['name' => 'Clinique Les Flamboyants'], [
            'type' => 'entreprise', 'contact_name' => 'Service des achats', 'phone' => '+226 25 00 00 00',
            'ifu' => '00000001A', 'rccm' => 'BF-OUA-DEMO-B-0001', 'address' => 'Ouagadougou',
        ]);
        Client::firstOrCreate(['name' => 'Pharmacie du Progrès'], [
            'type' => 'entreprise', 'phone' => '+226 25 00 00 01', 'ifu' => '00000002B', 'rccm' => 'BF-OUA-DEMO-B-0002',
        ]);
        Client::firstOrCreate(['name' => 'Moussa SAWADOGO'], ['type' => 'particulier', 'phone' => '+226 70 00 00 00']);

        $staff = [
            ['DIESSONGO Abdine M-H', 'Directeur Général', "Gestion d'entreprise", 8, null],
            ['KABORÉ Boureima', 'Responsable technique', 'Menuiserie métallique', 15, '1979-08-21'],
            ['OUÉDRAOGO Mariam', 'Responsable commerciale', 'Licence en marketing', 6, '1992-03-04'],
            ['ZONGO Paul', 'Logisticien', 'BTS transport et logistique', 9, '1988-11-17'],
        ];
        foreach ($staff as [$name, $position, $qualification, $years, $birth]) {
            StaffMember::firstOrCreate(['full_name' => $name], [
                'position' => $position, 'qualification' => $qualification,
                'years_experience' => $years, 'birth_date' => $birth,
            ]);
        }

        Litigation::firstOrCreate(['opponent' => 'Néant'], ['cause' => 'Aucun litige en cours', 'closed' => true]);

        // Pièces obtenues à des dates différentes pour montrer les états : valide, bientôt expirée, expirée, manquante (CNF).
        $issued = ['ASF' => 20, 'ASC' => 80, 'AJE' => 100, 'DRTSS' => 30, 'RCCM' => 400];
        foreach ($issued as $code => $daysAgo) {
            $type = AdminPieceType::where('code', $code)->first();
            if ($type && ! CompanyAdminPiece::where('admin_piece_type_id', $type->id)->exists()) {
                $date = Carbon::today()->subDays($daysAgo);
                CompanyAdminPiece::create([
                    'admin_piece_type_id' => $type->id,
                    'issued_at' => $date->toDateString(),
                    'expires_at' => $type->validity_days ? $date->copy()->addDays($type->validity_days)->toDateString() : null,
                ]);
            }
        }

        $this->expenses();

        app(CurrentStructure::class)->clear();
    }

    /**
     * Dépenses de la maquette dans les quatre états. Celles des marchés seront rattachées
     * à leur marché quand le module Marchés sera en place ; ici, elles sont en frais généraux.
     */
    private function expenses(): void
    {
        if (Expense::exists()) {
            return;
        }

        $admin = User::where('username', 'abdine')->value('id');
        $agent = User::where('username', 'mariam')->value('id');
        $cat = fn (string $code) => ExpenseCategory::where('code', $code)->value('id');
        $day = fn (int $ago) => Carbon::today()->subDays($ago)->toDateString();

        $rows = [
            // [catégorie, objet, bénéficiaire, montant, il y a N jours, statut, demandeur, mode de paiement]
            ['frais_generaux', 'Loyer du bureau – novembre', 'SCI Wend-Panga', 250000, 3, 'pending', $agent, null],
            ['transport', 'Transport Ouagadougou – Dori (1re livraison)', 'Transports Sahel Express', 350000, 7, 'pending', $agent, null],
            ['marchandises', 'Commande gants fournisseur Malaisie (acompte 50 %)', 'Supermax Healthcare', 980000, 15, 'pending', $admin, null],
            ['dossier', "Achat du dossier d'appel d'offres CHU Yalgado", 'CHU Yalgado Ouédraogo', 50000, 10, 'approved', $agent, null],
            ['marchandises', 'Achat tôles et bois (fabrication mobilier)', 'Quincaillerie Wend-Kuuni', 3850000, 35, 'paid', $admin, 'virement'],
            ['caution', 'Commission caution de soumission', 'Coris Bank International', 15000, 126, 'paid', $admin, 'debit_compte'],
            ['frais_generaux', 'Abonnement internet – octobre', 'Orange Burkina', 45000, 40, 'rejected', $agent, null],
        ];

        foreach ($rows as [$code, $label, $beneficiary, $amount, $ago, $status, $by, $method]) {
            Expense::create([
                'expense_category_id' => $cat($code), 'label' => $label, 'beneficiary' => $beneficiary,
                'amount' => $amount, 'spent_on' => $day($ago), 'status' => $status, 'requested_by' => $by,
                'validated_by' => $status === 'pending' ? null : $admin,
                'validated_at' => $status === 'pending' ? null : Carbon::today()->subDays(max($ago - 1, 0)),
                'rejection_reason' => $status === 'rejected' ? 'Facture déjà réglée par prélèvement. Merci de vérifier.' : null,
                'paid_on' => $status === 'paid' ? $day(max($ago - 2, 0)) : null,
                'payment_method' => $method,
                'paid_by' => $status === 'paid' ? $admin : null,
            ]);
        }
    }
}
