<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->json('name');
            $table->json('description')->nullable();
            $table->json('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->date('completion_date')->nullable();
            $table->string('cover')->nullable();
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 50);
            $table->decimal('position_x', 8, 2)->default(0);
            $table->decimal('position_y', 8, 2)->default(0);
            $table->decimal('rotation', 5, 2)->default(0);
            $table->decimal('floor_height', 4, 2)->default(3);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'name']);
        });

        Schema::create('floor_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('image')->nullable();
            $table->decimal('meters_per_pixel', 12, 8)->nullable();
            $table->json('geometry')->nullable();
            $table->timestamps();
        });

        Schema::create('floors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('block_id')->constrained()->restrictOnDelete();
            $table->foreignId('floor_plan_id')->constrained()->restrictOnDelete();
            $table->smallInteger('number');
            $table->timestamps();
            $table->unique(['block_id', 'number']);
        });

        Schema::create('unit_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('image')->nullable();
            $table->json('geometry')->nullable();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('block_id')->constrained()->restrictOnDelete();
            $table->foreignId('floor_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_layout_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('entrance')->nullable();
            $table->string('number', 20);
            $table->string('plan_code', 30);
            $table->string('type', 20);
            $table->unsignedTinyInteger('rooms')->nullable();
            $table->decimal('area', 8, 2);
            $table->decimal('living_area', 8, 2)->nullable();
            // Minimal currency units: tiyin or cents.
            $table->unsignedBigInteger('price')->nullable();
            $table->char('currency', 3);
            $table->string('status', 20)->default('free')->index();
            $table->timestamps();
            $table->unique(['block_id', 'type', 'number']);
            $table->unique(['floor_id', 'plan_code']);
        });
    }

    public function down(): void
    {
        foreach (['units', 'unit_layouts', 'floors', 'floor_plans', 'blocks', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
