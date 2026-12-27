<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
            // The language of the page, so that the manager knows how to greet the person.
            $table->string('locale', 5)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn('locale');
        });
    }
};
