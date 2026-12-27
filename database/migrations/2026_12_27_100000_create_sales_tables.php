<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('phone', 20)->unique();
            $table->string('email')->nullable();
            // Encrypted by the model.
            $table->text('passport')->nullable();
            $table->text('pinfl')->nullable();
            $table->text('address')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manager_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('phone', 20)->index();
            $table->text('message')->nullable();
            $table->string('source', 20);
            $table->string('status', 20)->default('new')->index();
            $table->timestamps();
        });

        Schema::create('deals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('stage', 20)->index();
            $table->char('currency', 3);
            $table->text('comment')->nullable();
            $table->string('lost_reason')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('deal_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            // Price at the moment of booking, in minimal currency units.
            $table->unsignedBigInteger('price');
            $table->unique(['deal_id', 'unit_id']);
        });

        Schema::create('reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            // Equals unit_id while the unit is held and null afterwards: the database itself forbids a second holder.
            $table->unsignedBigInteger('active_unit_id')->nullable()->unique();
            // Null means that the hold does not expire: paperwork has started or the unit is sold.
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('title');
            $table->timestamp('due_at')->index();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('price_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('old_price')->nullable();
            $table->char('old_currency', 3);
            $table->unsignedBigInteger('new_price')->nullable();
            $table->char('new_currency', 3);
            $table->timestamp('created_at');
        });

        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->morphs('subject');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->string('comment', 1000)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['activities', 'price_changes', 'tasks', 'reservations', 'deal_units', 'deals', 'leads', 'clients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
