<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Invités : une personne sans compte inscrite par un client en même temps que lui.
     * Chaque invité a sa propre réservation (une place), rattachée à celle du titulaire.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // Clé étrangère vers la même table (relation « auto-référencée ») : l'id de la réservation du titulaire.
            // constrained('bookings') : il faut nommer la table, Laravel devinerait "guest_ofs" à partir du nom.
            // nullOnDelete : si le coach retire le titulaire, ses invités gardent leur place (l'annulation
            // par le titulaire, elle, supprime ses invités dans le code, cf. CancelBooking)
            $table->foreignId('guest_of_id')->nullable()->after('client_id')
                ->constrained('bookings')->nullOnDelete();

            // Un invité n'a pas d'adresse : les mails le concernant partent chez le titulaire.
            // change() : modifie une colonne existante (il faut redonner toute sa définition)
            $table->string('email', 254)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Les invités n'ont pas d'email : impossible de remettre la colonne obligatoire tant qu'ils existent
        DB::table('bookings')->whereNull('email')->delete();

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guest_of_id');
            $table->string('email', 254)->nullable(false)->change();
        });
    }
};
