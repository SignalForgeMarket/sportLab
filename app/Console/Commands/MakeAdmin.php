<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('analysis:admin {email : The email of a registered user} {--revoke : Remove the admin role}')]
#[Description('Give (or remove) the admin role that opens the Analysis Center')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No user has this email.');

            return self::FAILURE;
        }
        $user->is_admin = ! $this->option('revoke');
        $user->save();
        $this->info($user->is_admin ? "{$user->email} is now an admin." : "{$user->email} is no longer an admin.");

        return self::SUCCESS;
    }
}
