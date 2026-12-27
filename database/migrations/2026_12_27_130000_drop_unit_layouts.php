<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rooms live inside the floor plan geometry, next to the shape they belong to. The table was never filled. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_layout_id'));
        Schema::drop('unit_layouts');
    }

    public function down(): void
    {
        Schema::create('unit_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('image')->nullable();
            $table->json('geometry')->nullable();
            $table->timestamps();
        });
        Schema::table('units', fn (Blueprint $table) => $table->foreignId('unit_layout_id')->nullable()->after('floor_id')->constrained()->nullOnDelete());
    }
};
