<?php

namespace App\Modules\Core\Database\Seeders;

use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Role;
use Illuminate\Database\Seeder;

/**
 * Données de départ : JOSA AMC, une structure de démonstration et les comptes de test.
 * Mot de passe de tous les comptes de démonstration : « password ».
 */
class CoreSeeder extends Seeder
{
    public function run(): void
    {
        $josa = Structure::updateOrCreate(['rccm' => 'BF-OUA-01-2025-M00666'], [
            'name' => 'JOSA Assistance Médico-Chirurgicale SARL',
            'acronym' => 'JOSA AMC',
            'legal_form' => 'SARL',
            'ifu' => '00201330S',
            'bank_account' => 'BPBF : BF253 01009 005000993401 63',
            'address' => '09 BP 690 Ouaga 09',
            'city' => 'Ouagadougou',
            'phone' => '+226 70 18 91 91 / +226 64 25 49 49',
            'email' => 'josaamc@outlook.com',
            'signatory_name' => 'Abdine M-H DIESSONGO',
            'signatory_title' => 'Directeur Général',
            'brand_color' => '#0B2D63',
            'accent_color' => '#F07F0A',
        ]);

        // Deuxième structure fictive : sert à vérifier que les données restent séparées.
        $demo = Structure::updateOrCreate(['rccm' => 'BF-OUA-DEMO-0001'], [
            'name' => 'Faso Équipements Démo SARL',
            'acronym' => 'FED',
            'legal_form' => 'SARL',
            'ifu' => '00000000X',
            'city' => 'Bobo-Dioulasso',
            'signatory_name' => 'Responsable Démo',
            'signatory_title' => 'Gérant',
            'brand_color' => '#1E6B4F',
            'accent_color' => '#E0A100',
        ]);

        // Connexion par pseudo ou e-mail. Un compte peut ne pas avoir d'e-mail.
        $platform = $this->user('fasodev', 'Junior Omar OUEDRAOGO', 'admin@fasodev.bf', isPlatformAdmin: true);
        $admin = $this->user('abdine', 'Abdine M-H DIESSONGO', 'admin@josa.bf');
        $agent = $this->user('mariam', 'Mariam OUÉDRAOGO');
        $secretary = $this->user('aicha', 'Aïcha SAWADOGO', 'secretariat@josa.bf');

        $josa->users()->syncWithoutDetaching([
            $admin->id => ['role' => Role::Admin->value],
            $agent->id => ['role' => Role::Agent->value],
            $secretary->id => ['role' => Role::Agent->value],
            $platform->id => ['role' => Role::Admin->value],
        ]);

        // L'administrateur JOSA est aussi agent dans la structure de démonstration.
        $demo->users()->syncWithoutDetaching([
            $admin->id => ['role' => Role::Agent->value],
            $platform->id => ['role' => Role::Admin->value],
        ]);
    }

    private function user(string $username, string $name, ?string $email = null, bool $isPlatformAdmin = false): User
    {
        return User::updateOrCreate(['username' => $username], [
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'is_platform_admin' => $isPlatformAdmin,
            'email_verified_at' => $email ? now() : null,
        ]);
    }
}
