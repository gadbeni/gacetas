<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega columna `numero` para almacenar el número de norma
     * (ej: "412" para "LEY DEPARTAMENTAL N° 412").
     * Esto evita depender de regex en el title.
     */
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('numero')->nullable()->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropColumn('numero');
        });
    }
};
