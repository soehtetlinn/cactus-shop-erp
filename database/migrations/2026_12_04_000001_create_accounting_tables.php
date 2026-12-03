<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('name_th')->nullable();
            $table->string('type', 20); // asset | liability | equity | income | expense
            $table->string('subtype', 30)->nullable(); // cash, bank, receivable, inventory, payable, cogs ...
            $table->boolean('active')->default(true);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index('type');
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('type', 20); // sale | purchase | bank | cash | general
            $table->foreignId('default_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('journal_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('reference')->nullable();
            $table->string('memo')->nullable();
            $table->string('state', 10)->default('draft'); // draft | posted
            $table->timestamp('posted_at')->nullable();
            $table->nullableMorphs('source');
            $table->string('source_kind', 30)->nullable(); // e.g. sale, sale_reversal, receipt, expense
            $table->foreignId('reversed_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['date', 'state']);
        });

        Schema::create('journal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('label')->nullable();
            $table->string('partner')->nullable();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->timestamps();
            $table->index('account_id');
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->date('date');
            $table->decimal('amount', 14, 2);
            $table->string('reference')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('journal_items');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('accounts');
    }
};
