<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates the parents' admin account, the only login the app has.
 *
 * The password is random and printed once in the migrate output: it never sits in
 * .env or in git, and the parents change it in "Minha conta" on the panel. An app
 * that already has a user (e.g. created by the old seeder) is left untouched.
 */
return new class extends Migration
{
    public const EMAIL = 'admin@festa.local';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (app()->runningUnitTests() || DB::table('users')->exists()) {
            return;
        }

        $password = Str::password(16, symbols: false);

        DB::table('users')->insert([
            'name' => 'Pais do Lorenzo',
            'email' => self::EMAIL,
            'password' => Hash::make($password),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        echo PHP_EOL
            .'  Conta do admin criada'.PHP_EOL
            .'  E-mail: '.self::EMAIL.PHP_EOL
            .'  Senha:  '.$password.PHP_EOL
            .'  Guarde a senha agora: ela não aparece de novo. Troque em "Minha conta" no painel.'.PHP_EOL
            .PHP_EOL;
    }

    /**
     * Reverse the migrations.
     *
     * Nothing to undo: deleting the parents' account (possibly renamed since) would lock them out.
     */
    public function down(): void
    {
        //
    }
};
