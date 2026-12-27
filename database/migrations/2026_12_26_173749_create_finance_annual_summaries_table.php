<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_annual_summaries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('mosque_id')->constrained('mosques')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('title', 120)->nullable();
            $table->decimal('total_income', 15, 2)->default(0);
            $table->decimal('total_expense', 15, 2)->default(0);
            $table->decimal('closing_balance', 15, 2)->default(0);
            $table->string('notes', 300)->nullable();
            $table->boolean('show_on_tv')->default(true);
            $table->foreignUlid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['mosque_id', 'year']);
            $table->index(['mosque_id', 'show_on_tv', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_annual_summaries');
    }
};
