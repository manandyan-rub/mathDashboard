<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Layouts made in the visual editor keep their design (layers as JSON) so
 * they can be opened in the editor again. The template column still holds
 * the HTML that is drawn; it is generated from the design.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('layouts', function (Blueprint $table) {
            $table->json('design')->nullable()->after('template');
        });
    }

    public function down(): void
    {
        Schema::table('layouts', fn (Blueprint $table) => $table->dropColumn('design'));
    }
};
