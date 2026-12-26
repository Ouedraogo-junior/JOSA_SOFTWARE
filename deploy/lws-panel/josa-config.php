<?php
// Réponses pour l'installation, afin de ne rien avoir à saisir dans le terminal du serveur.
// 1. Remplissez entre les apostrophes   2. Envoyez ce fichier dans htdocs   3. bash ~/htdocs/josa-installer.sh
// Ouvert depuis le web, il n'affiche rien ; l'installeur le retire de htdocs, puis l'efface à la fin.
// Si un mot de passe contient une apostrophe ' ou une barre \, mettez une barre \ devant.
return [
    'adresse' => 'gestion.groupejosa.com',

    // Base de données (LWS Panel)
    'base_serveur' => 'localhost',
    'base_nom' => '',
    'base_utilisateur' => '',
    'base_mot_de_passe' => '',

    // Mot de passe que vous choisissez pour le compte Superadmin « fasodev » (8 caractères au moins)
    'superadmin_mot_de_passe' => '',

    // Structure JOSA AMC avec son en-tête et ses modèles, sans marchés
    'creer_structure_josa' => true,
];
