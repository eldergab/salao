<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 30)->default('bank');
            $table->string('bank_name', 120)->nullable();
            $table->string('agency', 30)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->string('pix_key')->nullable();
            $table->bigInteger('opening_balance_cents')->default(0);
            $table->date('opening_balance_date')->nullable();
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['salon_id', 'active']);
        });

        Schema::create('finance_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('finance_categories')
                ->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['salon_id', 'type', 'active']);
        });

        Schema::create('finance_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('type', 30);
            $table->unsignedSmallInteger('installments_limit')->default(1);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['salon_id', 'active']);
        });

        Schema::create('finance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();

            $table->foreignId('account_id')
                ->nullable()
                ->constrained('finance_accounts')
                ->restrictOnDelete();

            $table->foreignId('category_id')
                ->nullable()
                ->constrained('finance_categories')
                ->restrictOnDelete();

            $table->foreignId('payment_method_id')
                ->nullable()
                ->constrained('finance_payment_methods')
                ->restrictOnDelete();

            $table->foreignId('appointment_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('type', 20);
            $table->string('status', 20)->default('pending');
            $table->string('description', 190);
            $table->string('reference', 100)->nullable();
            $table->bigInteger('amount_cents');
            $table->date('due_date')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['salon_id', 'type', 'status']);
            $table->index(['salon_id', 'due_date']);
            $table->index(['salon_id', 'paid_at']);
        });

        Schema::create('finance_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();

            $table->foreignId('source_account_id')
                ->constrained('finance_accounts')
                ->restrictOnDelete();

            $table->foreignId('destination_account_id')
                ->constrained('finance_accounts')
                ->restrictOnDelete();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->uuid('reference')->unique();
            $table->unsignedBigInteger('amount_cents');
            $table->dateTime('transferred_at');

            // Controle de estorno sem apagar a transferência original.
            $table->dateTime('reversed_at')->nullable();

            $table->foreignId('reversed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('reversal_reason', 190)->nullable();

            $table->string('description', 190)->nullable();
            $table->timestamps();

            $table->index(['salon_id', 'transferred_at']);
        });

        Schema::create('finance_account_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();

            $table->foreignId('account_id')
                ->constrained('finance_accounts')
                ->restrictOnDelete();

            $table->string('direction', 10); // credit ou debit

            // Origem: payment, transfer, adjustment ou outra operação financeira.
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');

            $table->unsignedBigInteger('amount_cents');
            $table->dateTime('occurred_at');
            $table->string('description', 190)->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('reversal_of_id')
                ->nullable()
                ->constrained('finance_account_entries')
                ->restrictOnDelete();

            $table->unique('reversal_of_id', 'finance_entries_reversal_unique');

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['account_id', 'source_type', 'source_id', 'direction'],
                'finance_entries_source_unique'
            );

            $table->index(['salon_id', 'occurred_at']);
            $table->index(['account_id', 'occurred_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('finance_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salon_id')->constrained()->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('entity_type', 80);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('action', 40);
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['salon_id', 'entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_audit_logs');
        Schema::dropIfExists('finance_account_entries');
        Schema::dropIfExists('finance_transfers');
        Schema::dropIfExists('finance_transactions');
        Schema::dropIfExists('finance_payment_methods');
        Schema::dropIfExists('finance_categories');
        Schema::dropIfExists('finance_accounts');
    }
};
