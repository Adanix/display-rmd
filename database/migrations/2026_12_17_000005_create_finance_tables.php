<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fund_accounts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('category', 32);
            $table->decimal('target_amount', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_tv')->default(false);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'code']);
            $table->index(['mosque_id', 'is_active', 'category']);
        });

        Schema::create('finance_entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('fund_account_id')->constrained('fund_accounts')->restrictOnDelete();
            $table->string('entry_type', 24);
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->timestamp('occurred_at');
            $table->string('reference', 100)->nullable();
            $table->string('description', 240);
            $table->string('counterparty_label', 160)->nullable();
            $table->boolean('public_donor_consent')->default(false);
            $table->foreignUlid('attachment_media_id')->nullable()->constrained('media_assets')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->foreignUlid('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('posted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->ulid('reversal_of_id')->nullable()->unique();
            $table->text('reversal_reason')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamps();

            $table->foreign('reversal_of_id')->references('id')->on('finance_entries')->restrictOnDelete();
            $table->index(['mosque_id', 'fund_account_id', 'status', 'occurred_at'], 'finance_entries_reporting_idx');
            $table->index(['mosque_id', 'status', 'entry_type']);
        });

        Schema::create('finance_reports', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('fund_account_id')->nullable()->constrained('fund_accounts')->restrictOnDelete();
            $table->string('period_type', 20)->default('monthly');
            $table->string('period_label', 120);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('opening_balance', 15, 2);
            $table->decimal('total_income', 15, 2);
            $table->decimal('total_expense', 15, 2);
            $table->decimal('closing_balance', 15, 2);
            $table->json('snapshot');
            $table->string('status', 20)->default('draft');
            $table->foreignUlid('generated_by')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['mosque_id', 'fund_account_id', 'period_start', 'period_end', 'version'], 'finance_reports_version_unique');
            $table->index(['mosque_id', 'status', 'period_end']);
        });

        Schema::create('donation_instructions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->foreignUlid('fund_account_id')->constrained('fund_accounts')->restrictOnDelete();
            $table->string('recipient_name', 160);
            $table->string('bank_name', 80)->nullable();
            $table->text('account_number_encrypted')->nullable();
            $table->string('account_holder', 160)->nullable();
            $table->foreignUlid('qris_media_id')->nullable()->constrained('media_assets')->restrictOnDelete();
            $table->string('purpose', 32);
            $table->string('instruction_text', 300)->nullable();
            $table->boolean('is_pinned_qris')->default(false);
            $table->string('status', 24)->default('draft');
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignUlid('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['mosque_id', 'status', 'purpose']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_instructions');
        Schema::dropIfExists('finance_reports');
        Schema::dropIfExists('finance_entries');
        Schema::dropIfExists('fund_accounts');
    }
};
