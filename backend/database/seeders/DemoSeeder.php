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
use App\Modules\Documents\Services\DocumentNumbers;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Services\ExpenseRecorder;
use App\Modules\Markets\Models\Market;
use App\Modules\Markets\Models\MarketBond;
use App\Modules\Markets\Support\MarketSteps;
use App\Modules\Orders\Models\Order;
use App\Modules\Settings\Models\AdminPieceType;
use App\Modules\Settings\Models\Bank;
use App\Modules\Settings\Models\ExpenseCategory;
use App\Modules\Settings\Models\ProcedureType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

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
        $this->letterhead($josa);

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
        // Marque propre (à confirmer par le client) : quelques produits d'hygiène vendus sous la marque JOSA.
        $brands = ['Eau de Javel' => 'JOSA', 'Savon liquide' => 'JOSA'];
        foreach ($products as [$designation, $category, $unit, $packaging, $origin, $price, $spec]) {
            Product::firstOrCreate(['designation' => $designation], ['brand' => $brands[$designation] ?? null,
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
        $this->markets();
        $this->orders();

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

    /**
     * Marchés publics de la maquette aux étapes 1 à 4 :
     * CHU Bogodogo (nouveau), CHU Yalgado (offre financière en cours, 2 lots, TTC), CMA Pissy (soumis).
     */
    private function markets(): void
    {
        if (Market::exists()) {
            return;
        }

        $admin = User::where('username', 'abdine')->value('id');
        $authority = fn (string $acronym) => ContractingAuthority::where('acronym', $acronym)->value('id');
        $procedure = fn (string $name) => ProcedureType::where('name', $name)->value('id');
        $bank = fn (string $name) => Bank::where('name', $name)->value('id');
        $today = Carbon::today();

        $make = function (array $fiche, array $lots, array $done) use ($admin) {
            $market = Market::create($fiche + [
                'created_by' => $admin,
                'technical_pieces' => array_keys(MarketSteps::TECHNICAL_PIECES),
                'completed_steps' => [],
            ]);
            foreach (array_values($lots) as $i => [$name, $items]) {
                $lot = $market->lots()->create(['position' => $i + 1, 'name' => $name]);
                foreach ($items as $j => [$designation, $quantity, $delay]) {
                    $p = Product::where('designation', $designation)->firstOrFail();
                    $lot->items()->create([
                        'position' => $j + 1, 'product_id' => $p->id, 'designation' => $p->designation,
                        'origin' => $p->origin_country, 'unit' => $p->packaging ?: $p->unit, 'quantity' => $quantity,
                        'unit_price' => $p->reference_price, 'delivery_time' => $delay, 'proposed_spec' => $p->proposed_spec,
                    ]);
                }
            }
            foreach ($done as $step) {
                $market->complete($step);
            }
            $market->save();

            return $market;
        };

        // 1. CHU de Bogodogo : fiche créée, dossier pas encore acheté.
        $make([
            'title' => "Acquisition d'instruments et de petit matériel médical au profit du CHU de Bogodogo",
            'procedure_type_id' => $procedure('Demande de prix'), 'contracting_authority_id' => $authority('CHU-B'),
            'notice_reference' => 'N°2026-61/MS/SG/CHU-B/DG/PRM', 'notice_date' => $today->copy()->subDays(3),
            'review' => 'RMP N°4561, page 27', 'funding_source' => 'Budget CHU-B, gestion 2026',
            'file_price' => 20000, 'budget' => 6000000, 'bond_amount' => 150000, 'execution_days' => 30,
            'deposit_deadline' => $today->copy()->addDays(12)->setTime(9, 0), 'amounts_mode' => 'HTVA',
        ], [['Lot unique', []]], []);

        // 2. CHU Yalgado : dossier acheté, caution demandée, offre financière en cours (2 lots, TTC).
        $yo = $make([
            'title' => 'Acquisition de consommables médico-chirurgicaux au profit du CHU Yalgado Ouédraogo',
            'procedure_type_id' => $procedure("Appel d'offres ouvert"), 'contracting_authority_id' => $authority('CHU-YO'),
            'notice_reference' => 'N°2026-034/MS/SG/CHU-YO/DG/PRM', 'notice_date' => $today->copy()->subDays(12),
            'review' => 'RMP N°4538, page 41', 'funding_source' => 'Budget CHU-YO, gestion 2026',
            'file_price' => 50000, 'budget' => 28000000, 'bond_amount' => 600000, 'execution_days' => 60,
            'deposit_deadline' => $today->copy()->addDays(5)->setTime(9, 0), 'amounts_mode' => 'TTC',
            'purchased_on' => $today->copy()->subDays(10), 'purchase_amount' => 50000,
        ], [
            ['Lot 1 : consommables de soins', [['Seringue 5 ml avec aiguille', 1200, '30 jours'], ['Compresses stériles 10 x 10', 400, '30 jours']]],
            ['Lot 2 : matériels de protection', [["Gants d'examen non stériles", 2000, '30 jours']]],
        ], ['achat', 'caution']);
        MarketBond::create([
            'market_id' => $yo->id, 'bank_id' => $bank('Bank Of Africa Burkina Faso'), 'amount' => 600000,
            'deposit_deadline' => $today->copy()->addDays(5), 'validity' => '120 jours', 'status' => 'pending',
        ]);
        app(ExpenseRecorder::class)->syncFor($yo, 'dossier', [
            'label' => 'Achat du dossier CHU-YO', 'amount' => 50000, 'spent_on' => $yo->purchased_on->toDateString(),
            'beneficiary' => 'Centre Hospitalier Universitaire Yalgado Ouédraogo', 'subject' => $yo,
        ])?->update(['status' => Expense::APPROVED, 'validated_by' => $admin, 'validated_at' => $today->copy()->subDays(9)]);

        // 3. CMA Pissy : étapes 1 à 4 terminées, offre déposée.
        $pissy = $make([
            'title' => "Fourniture de produits d'hygiène et d'entretien au profit du CMA de Pissy",
            'procedure_type_id' => $procedure('Demande de prix'), 'contracting_authority_id' => $authority('CMA Pissy'),
            'notice_reference' => 'N°2026-08/MS/RCEN/DRS/CMA-P', 'notice_date' => $today->copy()->subDays(40),
            'review' => 'RMP N°4502, page 63', 'funding_source' => "Budget de l'État, gestion 2026",
            'file_price' => 15000, 'budget' => 4200000, 'bond_amount' => 100000, 'execution_days' => 30,
            'deposit_deadline' => $today->copy()->subDays(14)->setTime(10, 0), 'amounts_mode' => 'HTVA',
            'purchased_on' => $today->copy()->subDays(35), 'purchase_amount' => 15000,
        ], [['Lot unique : produits d\'hygiène', [
            ['Eau de Javel', 300, '15 jours'], ['Savon liquide', 250, '15 jours'], ['Vinaigre blanc', 120, '15 jours'], ['Savon en poudre', 60, '15 jours'],
        ]]], ['achat', 'caution', 'financiere', 'technique']);
        MarketBond::create([
            'market_id' => $pissy->id, 'bank_id' => $bank('Ecobank Burkina'), 'amount' => 100000, 'validity' => '90 jours',
            'status' => 'granted', 'expires_on' => $today->copy()->addDays(62),
        ]);

        // Ouverture des plis du CMA Pissy (étape 5 en cours) : notre offre et trois concurrents.
        $pissy->load('lots.items');
        $lot = $pissy->lots->first();
        $ours = $lot->totalHt();
        $pissy->bids()->create(['market_lot_id' => $lot->id, 'is_self' => true, 'amount_read' => $ours, 'position' => 0]);
        $competitors = Competitor::orderBy('id')->take(3)->get();
        foreach ([[0.94, 0.95, 'Erreur de quantité corrigée'], [1.08, null, null], [1.15, null, 'Pièces administratives incomplètes']] as $i => [$ratio, $corrected, $note]) {
            if ($c = $competitors->get($i)) {
                $pissy->bids()->create([
                    'market_lot_id' => $lot->id, 'competitor_id' => $c->id, 'position' => $i + 1,
                    'amount_read' => (int) round($ours * $ratio, -3),
                    'amount_corrected' => $corrected ? (int) round($ours * $corrected, -3) : null,
                    'observations' => $note,
                ]);
            }
        }
        $pissy->update(['submitted_at' => $today->copy()->subDays(14)->setTime(9, 40), 'submission_place' => 'Secrétariat du CMA de Pissy']);

        // 4. CHR de Dori : marché gagné (maquette), ordre de service reçu, enregistrement saisi à valider.
        $dori = $make([
            'title' => 'Acquisition de matériels de bureau au profit du Centre Hospitalier Régional de Dori',
            'procedure_type_id' => $procedure('Demande de prix'), 'contracting_authority_id' => $authority('CHR-DR'),
            'notice_reference' => 'N°2026-11/MS/SG/CHR-DR/DG/PRCP', 'notice_date' => $today->copy()->subDays(80),
            'review' => 'RMP N°4441, page 89', 'funding_source' => 'Budget CHR-DR, gestion 2026',
            'file_price' => 20000, 'budget' => 11000000, 'bond_amount' => 300000, 'execution_days' => 45,
            'deposit_deadline' => $today->copy()->subDays(60)->setTime(9, 0), 'amounts_mode' => 'HTVA',
            'purchased_on' => $today->copy()->subDays(75), 'purchase_amount' => 20000,
            'submitted_at' => $today->copy()->subDays(60)->setTime(8, 30), 'submission_place' => 'Secrétariat de la PRM CHR-DR',
        ], [['Lot unique', [['Bureau agent', 10, '45 jours'], ['Armoire métallique deux battants', 8, '45 jours'], ['Chaise visiteur agent', 60, '45 jours']]]],
            ['achat', 'caution', 'financiere', 'technique', 'soumission', 'administratif', 'resultat', 'contrat']);
        $dori->lots()->update(['result' => 'retenu']);
        $dori->update([
            'proforma_number' => app(DocumentNumbers::class)->next('proforma'), 'proforma_date' => $today->copy()->subDays(40),
            'contract_received_on' => $today->copy()->subDays(35), 'contract_sent_on' => $today->copy()->subDays(33),
            'contract_returned_on' => $today->copy()->subDays(32), 'service_order_on' => $today->copy()->subDays(32),
            'registration_on' => $today->copy()->subDay(), 'registration_duty' => 6000,
        ]);

        // 5. DRS du Centre-Est : marché exécuté (gants commandés en Malaisie), prêt bancaire, livré en deux fois
        // avec 4 jours de retard, facturé ; un paiement partiel validé et un encaissement à valider.
        $drs = $make([
            'title' => 'Fourniture de matériels de protection et de soins au profit de la DRS du Centre-Est',
            'procedure_type_id' => $procedure('Demande de prix'), 'contracting_authority_id' => $authority('DRS-CE'),
            'notice_reference' => 'N°2026-05/MS/SG/DRS-CE/DAF', 'notice_date' => $today->copy()->subDays(170),
            'review' => 'RMP N°4302, page 12', 'funding_source' => "Budget de l'État, gestion 2026",
            'file_price' => 20000, 'budget' => 8500000, 'bond_amount' => 200000, 'execution_days' => 30,
            'deposit_deadline' => $today->copy()->subDays(150)->setTime(9, 0), 'amounts_mode' => 'HTVA',
            'purchased_on' => $today->copy()->subDays(165), 'purchase_amount' => 20000,
            'submitted_at' => $today->copy()->subDays(150)->setTime(8, 45), 'submission_place' => 'DAF de la DRS-CE, Tenkodogo',
        ], [['Lot unique', [["Gants d'examen non stériles", 1500, '30 jours'], ['Compresses stériles 10 x 10', 600, '30 jours']]]],
            ['achat', 'caution', 'financiere', 'technique', 'soumission', 'administratif', 'resultat', 'contrat', 'enregistrement', 'financement', 'execution']);
        $drs->lots()->update(['result' => 'retenu']);
        $drs->load('lots.items');
        $numbers = app(DocumentNumbers::class);
        $os = $today->copy()->subDays(110);
        $drs->update([
            'proforma_number' => $numbers->next('proforma'), 'proforma_date' => $today->copy()->subDays(125),
            'contract_received_on' => $os->copy()->subDays(6), 'contract_sent_on' => $os->copy()->subDays(4),
            'contract_returned_on' => $os, 'service_order_on' => $os,
            'registration_on' => $os->copy()->addDay(), 'registration_duty' => 6000,
            'funding_origin' => 'pret', 'funding_bank_id' => $bank('Coris Bank International'), 'funding_amount' => 5000000,
            'funding_on' => $os->copy()->addDays(2), 'funding_rate' => 9, 'funding_months' => 6, 'funding_fees' => 50000,
            'funding_repayment_on' => $today->copy()->addDays(10),
            'execution_type' => 'exterieure',
            'execution_external' => [
                'supplier' => ['name' => 'Supermax Healthcare', 'country' => 'Malaisie', 'proforma' => 'SMX-PI-2026-0418', 'currency' => 'USD', 'currency_amount' => 4100, 'amount' => 2450000, 'lead_time' => '3 semaines'],
                'transport' => ['mode' => 'Bateau puis route', 'forwarder' => 'SDV Burkina', 'amount' => 620000],
                'customs' => ['declarant' => 'SDV Burkina', 'amount' => 380000, 'documents' => 'DAU, BL maritime'],
                'delivery' => ['place' => 'Magasin de la DRS-CE, Tenkodogo', 'condition' => 'Bon état'],
            ],
            'technical_reception_on' => $today->copy()->subDays(74), 'reception_on' => $today->copy()->subDays(73),
            'reception_pv_on' => $today->copy()->subDays(72),
            'invoice_number' => $numbers->next('invoice'), 'invoice_date' => $today->copy()->subDays(70),
        ]);
        $items = $drs->lots->first()->items;
        foreach ([[85, [900, 600]], [76, [600, 0]]] as [$ago, $quantities]) {
            $delivery = $drs->deliveries()->create([
                'number' => $numbers->next('delivery'), 'delivered_on' => $today->copy()->subDays($ago),
                'place' => 'Magasin de la DRS-CE, Tenkodogo', 'receiver' => 'M. Ilboudo, magasinier', 'created_by' => $admin,
            ]);
            foreach ($items as $k => $item) {
                if ($quantities[$k] > 0) {
                    $delivery->lines()->create(['market_item_id' => $item->id, 'quantity' => $quantities[$k]]);
                }
            }
        }
        $r = $drs->registration();
        $drs->update(['registration_rate' => $r['rate'], 'registration_total' => $r['total'], 'registration_validated_at' => $os->copy()->addDays(2), 'registration_validated_by' => $admin]);
        $recorder = app(ExpenseRecorder::class);
        $approve = fn (?Expense $e, string $status = Expense::APPROVED) => $e?->update(['status' => $status, 'validated_by' => $admin, 'validated_at' => $os->copy()->addDays(3)]);
        $approve($recorder->syncFor($drs, 'enregistrement', ['label' => 'Enregistrement du marché DRS-CE aux impôts', 'amount' => $r['total'], 'spent_on' => $os->copy()->addDay()->toDateString(), 'beneficiary' => 'Direction Générale des Impôts', 'subject' => $drs]), Expense::PAID);
        $approve($recorder->syncFor($drs, 'interets', ['label' => 'Intérêts et frais du prêt — DRS-CE', 'amount' => $drs->fundingInterest() + 50000, 'spent_on' => $drs->funding_repayment_on->toDateString(), 'beneficiary' => 'Coris Bank International', 'subject' => $drs]));
        $approve($recorder->syncFor($drs, 'marchandises', ['label' => 'Achat des fournitures à l’extérieur — Supermax Healthcare (Malaisie)', 'amount' => 2450000, 'spent_on' => $os->copy()->addDays(3)->toDateString(), 'beneficiary' => 'Supermax Healthcare', 'subject' => $drs]), Expense::PAID);
        $approve($recorder->syncFor($drs, 'transport', ['label' => 'Transport international (Bateau puis route) — DRS-CE', 'amount' => 620000, 'spent_on' => $os->copy()->addDays(20)->toDateString(), 'beneficiary' => 'SDV Burkina', 'subject' => $drs]), Expense::PAID);
        $approve($recorder->syncFor($drs, 'douane', ['label' => 'Droits et taxes de douane — DRS-CE', 'amount' => 380000, 'spent_on' => $os->copy()->addDays(22)->toDateString(), 'beneficiary' => 'SDV Burkina', 'subject' => $drs]), Expense::PAID);
        $drs->receipts()->create(['kind' => 'paiement', 'received_on' => $today->copy()->subDays(20), 'amount' => 2500000, 'mode' => 'Virement',
            'reference' => 'Trésor OP 2026/1143', 'validated_at' => $today->copy()->subDays(19), 'validated_by' => $admin, 'created_by' => $admin]);
        $drs->receipts()->create(['kind' => 'paiement', 'received_on' => $today->copy()->subDays(2), 'amount' => 1000000, 'mode' => 'Chèque',
            'reference' => 'Chèque BICIA-B n° 4418207', 'created_by' => $admin]);
    }

    /** Marchés privés (maquette) : une commande livrée à facturer, une commande extérieure en cours, une commande payée. */
    private function orders(): void
    {
        if (Order::exists()) {
            return;
        }
        $admin = User::where('username', 'abdine')->value('id');
        $today = Carbon::today();
        $numbers = app(DocumentNumbers::class);
        $client = fn (string $name) => Client::where('name', $name)->value('id');
        $line = function (string $designation, float $quantity) {
            $p = Product::where('designation', $designation)->firstOrFail();

            return ['product_id' => $p->id, 'designation' => $p->designation, 'brand' => $p->brand, 'unit' => $p->packaging ?: $p->unit,
                'quantity' => $quantity, 'unit_price' => $p->reference_price];
        };
        $make = function (array $attributes, array $lines) use ($admin) {
            $order = Order::create($attributes + ['created_by' => $admin]);
            foreach ($lines as $i => $l) {
                $order->lines()->create($l + ['position' => $i + 1]);
            }

            return $order->load('lines');
        };
        $deliver = function (Order $order, Carbon $on, string $receiver) use ($numbers, $admin) {
            $d = $order->deliveries()->create(['number' => $numbers->next('delivery'), 'delivered_on' => $on, 'place' => $order->client->address, 'receiver' => $receiver, 'created_by' => $admin]);
            foreach ($order->lines as $l) {
                $d->lines()->create(['order_line_id' => $l->id, 'quantity' => $l->quantity]);
            }
        };
        $finish = function (Order $order) {
            $order->refreshStatus();
            $order->save();
        };

        // 1. Clinique Les Flamboyants : livrée, facture à émettre ; remise de 5 %.
        $c1 = $make([
            'client_id' => $client('Clinique Les Flamboyants'), 'order_type' => 'locale', 'ordered_on' => $today->copy()->subDays(6),
            'discount_type' => 'percent', 'discount_value' => 5, 'proforma_number' => $numbers->next('proforma'), 'proforma_date' => $today->copy()->subDays(6),
            'confirmed_on' => $today->copy()->subDays(5), 'client_reference' => 'BC-2026-118',
        ], [$line('Eau de Javel', 40), $line('Savon liquide', 25), $line('Vinaigre blanc', 20)]);
        $deliver($c1, $today->copy()->subDays(2), 'Mme Ouédraogo, intendante');
        $finish($c1);

        // 2. Pharmacie du Progrès : commande extérieure (gants de Malaisie), confirmée, en attente de livraison.
        $c2 = $make([
            'client_id' => $client('Pharmacie du Progrès'), 'order_type' => 'exterieure', 'ordered_on' => $today->copy()->subDays(18),
            'proforma_number' => $numbers->next('proforma'), 'proforma_date' => $today->copy()->subDays(18), 'confirmed_on' => $today->copy()->subDays(16),
            'external' => [
                'supplier' => ['name' => 'Supermax Healthcare', 'country' => 'Malaisie', 'amount' => 1450000, 'lead_time' => '2 semaines'],
                'transport' => ['mode' => 'Bateau puis route', 'forwarder' => 'Bolloré Transport', 'amount' => 310000, 'eta' => $today->copy()->addDays(12)->toDateString()],
                'customs' => ['declarant' => 'Bolloré Transport', 'amount' => 0],
                'delivery' => ['place' => 'Avenue Kwamé Nkrumah, Ouagadougou'],
            ],
        ], [$line("Gants d'examen non stériles", 500)]);
        $recorder = app(ExpenseRecorder::class);
        $recorder->syncFor($c2, 'marchandises', ['label' => 'Achat des produits à l’extérieur — Supermax Healthcare (commande Pharmacie du Progrès)',
            'amount' => 1450000, 'spent_on' => $today->copy()->subDays(15)->toDateString(), 'beneficiary' => 'Supermax Healthcare', 'subject' => $c2])
            ?->update(['status' => Expense::PAID, 'validated_by' => $admin, 'validated_at' => $today->copy()->subDays(15)]);
        $recorder->syncFor($c2, 'transport', ['label' => 'Transport international (Bateau puis route) — commande Pharmacie du Progrès',
            'amount' => 310000, 'spent_on' => $today->copy()->subDays(10)->toDateString(), 'beneficiary' => 'Bolloré Transport', 'subject' => $c2]);
        $finish($c2);

        // 3. Moussa SAWADOGO : livrée, facturée, payée ; remise de 2 500 FCFA.
        $c3 = $make([
            'client_id' => $client('Moussa SAWADOGO'), 'order_type' => 'locale', 'ordered_on' => $today->copy()->subDays(35),
            'discount_type' => 'amount', 'discount_value' => 2500, 'proforma_number' => $numbers->next('proforma'), 'proforma_date' => $today->copy()->subDays(35),
            'confirmed_on' => $today->copy()->subDays(34),
        ], [$line('Savon en poudre', 30), $line('Eau de Javel', 10)]);
        $deliver($c3, $today->copy()->subDays(30), 'Moussa SAWADOGO');
        $c3->update(['invoice_number' => $numbers->next('invoice'), 'invoice_date' => $today->copy()->subDays(30)]);
        $c3->receipts()->create(['received_on' => $today->copy()->subDays(25), 'amount' => $c3->amounts()['total'], 'mode' => 'Mobile money',
            'reference' => 'OM 2611250930', 'validated_at' => $today->copy()->subDays(25), 'validated_by' => $admin, 'created_by' => $admin]);
        $finish($c3);
    }

    /** En-tête et pied de page JOSA, découpés dans le papier à en-tête fourni par le client. */
    private function letterhead(Structure $josa): void
    {
        foreach (['header_path' => 'josa-entete.jpg', 'footer_path' => 'josa-pied.jpg'] as $column => $file) {
            if (! $josa->{$column}) {
                $path = "structures/{$josa->id}/branding/{$file}";
                Storage::disk('public')->put($path, file_get_contents(__DIR__.'/assets/'.$file));
                $josa->update([$column => $path]);
            }
        }
    }
}
