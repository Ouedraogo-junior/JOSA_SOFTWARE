<?php

namespace App\Modules\Platform\Console;

use App\Modules\Administrative\Models\Litigation;
use App\Modules\Catalog\Models\ContractingAuthority;
use App\Modules\Core\Models\Structure;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentStructure;
use App\Modules\Core\Support\Role;
use App\Modules\Platform\Support\TemporaryPassword;
use App\Modules\Settings\Models\AdminPieceType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Structure JOSA AMC prête à l'emploi en production : identité, papier à en-tête, listes et modèles de lettres,
 * pièces administratives du bordereau d'envoi, autorités contractantes, premier administrateur.
 * Aucune donnée fictive : ni marché, ni commande, ni dépense, ni personnel, ni produit.
 */
class InstallJosa extends Command
{
    protected $signature = 'app:josa {--admin=abdine : pseudo du premier administrateur} {--name=Abdine M-H DIESSONGO : son nom}';

    protected $description = 'Crée la structure JOSA AMC (en-tête, modèles, réglages) et son administrateur, sans données de démonstration';

    public const IDENTITY = [
        'name' => 'JOSA Assistance Médico-Chirurgicale SARL',
        'acronym' => 'JOSA AMC',
        'legal_form' => 'SARL',
        'rccm' => 'BF-OUA-01-2025-M00666',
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
    ];

    public const AUTHORITIES = [
        ['Centre Hospitalier Régional de Dori', 'CHR-DR', 'Dori'],
        ['Centre Hospitalier Universitaire Yalgado Ouédraogo', 'CHU-YO', 'Ouagadougou'],
        ['Centre Hospitalier Universitaire de Bogodogo', 'CHU-B', 'Ouagadougou'],
        ['Centre Médical avec Antenne chirurgicale de Pissy', 'CMA Pissy', 'Ouagadougou'],
        ['Direction Régionale de la Santé du Centre-Est', 'DRS-CE', 'Tenkodogo'],
    ];

    /** Libellés et ordre des bordereaux d'envoi du client. */
    private const PIECES = [
        'CNF' => 'Certificat de non-faillite',
        'RCCM' => 'Attestation d’inscription au RCCM',
        'ASF' => 'Attestation de situation fiscale',
        'AJE' => 'Attestation de Non Engagement au Trésor',
        'ASC' => 'Attestation de situation cotisante',
        'ASMP' => 'Attestation de soumission aux marchés publics',
    ];

    public function handle(CurrentStructure $current): int
    {
        if (Structure::where('rccm', self::IDENTITY['rccm'])->exists()) {
            $this->info('La structure JOSA AMC existe déjà : rien à faire.');

            return self::SUCCESS;
        }
        $username = mb_strtolower(trim($this->option('admin')));
        if (User::where('username', $username)->exists()) {
            $this->error("Le pseudo « {$username} » est déjà pris : relancez avec --admin=autre.pseudo");

            return self::FAILURE;
        }

        $password = TemporaryPassword::make();
        DB::transaction(function () use ($current, $username, $password) {
            // Banques, catégories, taux, formules d'appel et modèles de lettres sont posés à la création de la structure.
            $josa = Structure::create(self::IDENTITY + ['active' => true]);
            self::letterhead($josa);
            $admin = User::create([
                'name' => $this->option('name'), 'username' => $username, 'password' => $password,
                'must_change_password' => true, 'active' => true,
            ]);
            $josa->users()->attach($admin->id, ['role' => Role::Admin->value]);

            $current->set($josa, Role::Admin);
            try {
                foreach (self::AUTHORITIES as [$name, $acronym, $city]) {
                    ContractingAuthority::create(['name' => $name, 'acronym' => $acronym, 'city' => $city]);
                }
                Litigation::create(['opponent' => 'Néant', 'cause' => 'Aucun litige en cours', 'closed' => true]);
                $this->pieces();
            } finally {
                $current->clear();
            }
        });

        $this->info('Structure JOSA AMC créée, avec son en-tête et ses modèles.');
        $this->line("Administrateur : {$username}");
        $this->line("Mot de passe provisoire : {$password}   (à noter ; il sera changé à la première connexion)");

        return self::SUCCESS;
    }

    private function pieces(): void
    {
        $position = 0;
        foreach (self::PIECES as $code => $name) {
            AdminPieceType::updateOrCreate(['code' => $code], ['name' => $name, 'position' => $position++]);
        }
        AdminPieceType::whereNotIn('code', array_keys(self::PIECES))->orderBy('position')->get()
            ->each(function (AdminPieceType $t) use (&$position) {
                $t->update(['position' => $position++]);
            });
    }

    /** Bandeaux d'en-tête et de pied de page de JOSA, s'ils ne sont pas déjà réglés. */
    public static function letterhead(Structure $josa): void
    {
        foreach (['header_path' => 'josa-entete.jpg', 'footer_path' => 'josa-pied.jpg'] as $column => $file) {
            if (! $josa->{$column}) {
                $path = "structures/{$josa->id}/branding/{$file}";
                Storage::disk('public')->put($path, file_get_contents(database_path('seeders/assets/'.$file)));
                $josa->update([$column => $path]);
            }
        }
    }
}
