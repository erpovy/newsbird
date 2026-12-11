<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:make-admin {email : E-mail address of an existing user} {--super : Also make them a super admin}')]
#[Description('Grant administrator (or super admin) rights to an existing user')]
class MakeAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Bu e-posta ile kayıtlı kullanıcı bulunamadı.');

            return self::FAILURE;
        }

        $isSuper = (bool) $this->option('super');
        $user->forceFill(['is_admin' => true, 'is_super_admin' => $isSuper || $user->is_super_admin])->save();
        $this->info($isSuper ? "{$user->email} artık superadmin." : "{$user->email} artık yönetici.");

        return self::SUCCESS;
    }
}
