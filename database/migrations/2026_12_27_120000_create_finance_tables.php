<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->date('date')->unique();
            // Tiyins for one US dollar: 12 186,46 is stored as 1218646.
            $table->unsignedBigInteger('usd');
            $table->string('source', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Terms never change after creation: a mistake in a draft means a new contract.
        Schema::create('contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->constrained()->restrictOnDelete();
            // Equals deal_id while the contract is in force and null afterwards: one live contract per deal.
            $table->unsignedBigInteger('active_deal_id')->nullable()->unique();
            $table->string('number', 50)->nullable()->unique();
            $table->date('date');
            $table->string('status', 20)->index();
            $table->char('currency', 3);
            // Set only when the price currency differs from the contract currency.
            $table->unsignedBigInteger('rate')->nullable();
            // Hundredths of a percent: -250 is a 2.5 % discount.
            $table->integer('adjustment')->default(0);
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('down_payment');
            $table->unsignedSmallInteger('months');
            // Encrypted copy of the buyer's details at the moment of the contract.
            $table->text('buyer');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('signed_at')->nullable()->index();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason')->nullable();
            $table->timestamps();
        });

        // Kept apart so that lists do not load it. Encrypted by the model.
        Schema::create('contract_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->unique()->constrained()->restrictOnDelete();
            $table->mediumText('content');
            $table->timestamp('created_at');
        });

        Schema::create('payment_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->date('due_on')->index();
            $table->unsignedBigInteger('amount');
            $table->unique(['contract_id', 'number']);
        });

        // Append only. Money that left (refund, reversal) is negative, so a balance is always a plain sum.
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->date('paid_on')->index();
            $table->bigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('rate')->nullable();
            $table->bigInteger('contract_amount');
            $table->string('method', 20);
            $table->string('document', 100)->nullable();
            $table->string('comment')->nullable();
            // Unique: a payment can be reversed only once.
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['payments', 'payment_schedules', 'contract_documents', 'contracts', 'exchange_rates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
