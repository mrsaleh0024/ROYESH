<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_greenhouse', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('greenhouse_id')->constrained()->cascadeOnDelete();
            $table->primary(['customer_id', 'greenhouse_id']);
            $table->index('greenhouse_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_greenhouse');
    }
};
