<?php

namespace App\Modules\Platform\Console;

use App\Modules\Core\Models\User;
use Illuminate\Console\Command;

/** Premier Superadmin, créé une fois sur le serveur ; ensuite tout se fait dans l'espace d'administration. */
class CreateSuperadmin extends Command
{
    protected $signature = 'app:superadmin {username : pseudo de connexion} {--name= : nom affiché} {--email=} {--password= : sinon demandé}';

    protected $description = 'Crée (ou promeut) un administrateur de la plateforme (Superadmin)';

    public function handle(): int
    {
        $username = mb_strtolower(trim($this->argument('username')));
        $user = User::where('username', $username)->first();
        $password = $this->option('password') ?: ($user && ! $this->confirm('Le compte existe. Changer son mot de passe ?', false) ? null : $this->secret('Mot de passe (6 caractères au moins)'));
        if ($password !== null && mb_strlen($password) < 6) {
            $this->error('Le mot de passe doit faire au moins 6 caractères.');

            return self::FAILURE;
        }

        $user ??= new User(['username' => $username]);
        $user->fill(array_filter([
            'name' => $this->option('name') ?: ($user->name ?: $username),
            'email' => $this->option('email'),
            'password' => $password,
        ], fn ($v) => $v !== null) + ['is_platform_admin' => true, 'active' => true, 'must_change_password' => false])->save();

        $this->info("Superadmin « {$user->username} » prêt. Connectez-vous puis ouvrez /admin.");

        return self::SUCCESS;
    }
}
