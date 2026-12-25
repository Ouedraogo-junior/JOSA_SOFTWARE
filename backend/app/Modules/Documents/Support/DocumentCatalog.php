<?php

namespace App\Modules\Documents\Support;

/**
 * Documents d'un marché public (cahier des charges, étapes 2 à 10).
 * kind : letter (modèle modifiable) ou table (produit des données) ; bundle : assemblage de pièces.
 * scope : lot (un document par lot), staff (un par membre du personnel proposé), delivery (un par livraison).
 */
class DocumentCatalog
{
    public const DOCUMENTS = [
        'caution' => ['title' => 'Demande de caution', 'step' => 'caution', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'soumission' => ['title' => 'Lettre de soumission', 'step' => 'financiere', 'kind' => 'letter', 'scope' => 'lot', 'sign' => true],
        'bpu' => ['title' => 'Bordereau des prix unitaires', 'step' => 'financiere', 'kind' => 'table', 'scope' => 'lot', 'sign' => true],
        'bpf' => ['title' => 'Bordereau des prix pour les fournitures', 'step' => 'financiere', 'kind' => 'table', 'scope' => 'lot', 'sign' => true],
        'bpc' => ['title' => 'Bordereau des prix et calendrier de réalisation', 'step' => 'financiere', 'kind' => 'table', 'scope' => 'lot', 'sign' => true],
        'garde' => ['title' => 'Page de garde', 'step' => 'technique', 'kind' => 'table', 'scope' => null, 'sign' => false],
        'candidat' => ['title' => 'Formulaire de renseignements sur le candidat', 'step' => 'technique', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'procuration' => ['title' => 'Procuration du signataire', 'step' => 'technique', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'qualification_infos' => ['title' => 'Renseignements sur la qualification', 'step' => 'technique', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'personnel' => ['title' => 'Tableau du personnel proposé', 'step' => 'technique', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'qualification_form' => ['title' => 'Formulaire de qualification', 'step' => 'technique', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'ethique' => ['title' => "Engagement au code d'éthique et de déontologie", 'step' => 'technique', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'garantie' => ['title' => 'Engagement de garantie', 'step' => 'technique', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'fournitures' => ['title' => 'Liste des fournitures et calendrier de livraison', 'step' => 'technique', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'specifications' => ['title' => 'Résumé des spécifications techniques', 'step' => 'technique', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'attestation' => ['title' => 'Attestation de travail', 'step' => 'technique', 'kind' => 'letter', 'scope' => 'staff', 'sign' => true],
        'cv' => ['title' => 'CV du personnel proposé', 'step' => 'technique', 'kind' => 'table', 'scope' => 'staff', 'sign' => true],
        'bordereau_envoi' => ['title' => "Bordereau d'envoi des pièces administratives", 'step' => 'administratif', 'kind' => 'letter', 'scope' => null, 'sign' => true],
        'proforma' => ['title' => 'Facture proforma', 'step' => 'resultat', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'livraison' => ['title' => 'Bordereau de livraison', 'step' => 'execution', 'kind' => 'table', 'scope' => 'delivery', 'sign' => false],
        'facture' => ['title' => 'Facture', 'step' => 'execution', 'kind' => 'table', 'scope' => null, 'sign' => true],
        'offre_financiere' => ['title' => 'Offre financière complète', 'step' => 'financiere', 'kind' => 'bundle', 'scope' => 'lot', 'sign' => false],
        'offre_technique' => ['title' => 'Offre technique complète', 'step' => 'technique', 'kind' => 'bundle', 'scope' => null, 'sign' => false],
    ];

    /** Pièces de l'offre technique (clé de MarketSteps::TECHNICAL_PIECES) → document(s). */
    public const TECHNICAL = [
        'garde' => 'garde', 'candidat' => 'candidat', 'procuration' => 'procuration',
        'qualification_infos' => 'qualification_infos', 'personnel' => 'personnel', 'qualification_form' => 'qualification_form',
        'ethique' => 'ethique', 'garantie' => 'garantie', 'fournitures' => 'fournitures', 'specifications' => 'specifications',
        'attestations' => 'attestation', 'cv' => 'cv',
    ];

    /** Modèles de lettres modifiables dans Paramètres › Modèles. */
    public const LETTERS = [
        'caution' => 'Demande de caution',
        'soumission' => 'Lettre de soumission',
        'candidat' => 'Formulaire de renseignements sur le candidat',
        'procuration' => 'Procuration du signataire',
        'qualification_form' => 'Formulaire de qualification',
        'ethique' => "Engagement au code d'éthique et de déontologie",
        'garantie' => 'Engagement de garantie',
        'attestation' => 'Attestation de travail',
        'bordereau_envoi' => "Bordereau d'envoi des pièces administratives",
    ];

    /** Documents qu'on peut remplacer par son propre fichier (Word, PDF, image) : lettre de soumission et pièces techniques. */
    public static function replaceable(string $type): bool
    {
        $def = self::DOCUMENTS[$type] ?? null;

        return $def !== null && $def['kind'] !== 'bundle' && ($type === 'soumission' || $def['step'] === 'technique');
    }

    /** Champs dont la valeur est un bloc HTML (tableau), insérés tels quels dans la lettre. */
    public const BLOCK_FIELDS = ['pieces_tableau'];

    /** Champs proposés dans l'éditeur, par groupe. */
    public const FIELDS = [
        'Document' => ['ville' => 'Ville', 'date' => 'Date du document'],
        'Structure' => [
            'structure_nom' => 'Raison sociale', 'structure_sigle' => 'Sigle', 'structure_rccm' => 'RCCM', 'structure_ifu' => 'IFU',
            'structure_annee_rccm' => "Année d'enregistrement", 'structure_adresse' => 'Adresse', 'structure_telephone' => 'Téléphone',
            'structure_email' => 'E-mail', 'structure_compte' => 'Compte bancaire',
            'signataire_nom' => 'Signataire', 'signataire_fonction' => 'Fonction du signataire', 'signataire_naissance' => 'Date de naissance du signataire',
            'signataire_lieu_naissance' => 'Lieu de naissance du signataire', 'signataire_cnib' => 'CNIB du signataire',
        ],
        'Marché' => [
            'marche_intitule' => 'Intitulé du marché', 'marche_reference' => "Référence de l'avis", 'marche_date_avis' => "Date de l'avis",
            'marche_revue' => 'Revue des marchés publics', 'marche_financement' => 'Financement', 'delai_execution' => "Délai d'exécution",
            'procedure' => 'Procédure', 'procedure_min' => 'Procédure (minuscule)', 'avis_libelle' => 'Avis de … (début de phrase)',
            'avis_libelle_min' => 'avis de … (dans la phrase)', 'autorite_nom' => 'Autorité contractante', 'autorite_sigle' => "Sigle de l'autorité",
            'autorite_ville' => "Ville de l'autorité",
        ],
        'Offre' => [
            'lot_intitule' => 'Intitulé du lot', 'montant' => 'Montant (chiffres)', 'montant_lettres' => 'Montant (lettres)',
            'mode' => 'HTVA / TTC', 'mode_long' => 'Hors TVA / TTC', 'additifs' => 'Additifs', 'rabais' => 'Rabais',
            'garantie_mois' => 'Garantie (mois)', 'garantie_mois_lettres' => 'Garantie (mois, lettres)',
        ],
        "Bordereau d'envoi" => [
            'bordereau_destinataire' => 'Destinataire', 'marche_numero' => 'N° de l’avis (avec « N° »)', 'bordereau_formule' => "Formule d'appel", 'a_procedure' => 'à la / à l’ + procédure',
            'lots_mention' => 'Mention des lots', 'pieces_tableau' => 'Tableau des pièces transmises',
        ],
        'Caution' => [
            'banque' => 'Banque', 'formule_appel' => "Formule d'appel", 'caution_montant' => 'Montant de la caution',
            'caution_montant_lettres' => 'Montant de la caution (lettres)', 'caution_delai_depot' => 'Délai de dépôt',
            'caution_validite' => 'Délai de validité',
        ],
        'Employé' => [
            'employe_nom' => "Nom de l'employé", 'employe_naissance' => 'Date de naissance', 'employe_lieu_naissance' => 'Lieu de naissance',
            'employe_poste' => 'Poste', 'employe_embauche_annee' => "Année d'embauche",
        ],
    ];

    public static function get(string $type): ?array
    {
        return self::DOCUMENTS[$type] ?? null;
    }

    public static function defaultBody(string $type): string
    {
        return (string) file_get_contents(__DIR__.'/../Resources/templates/'.$type.'.html');
    }
}
