<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_due_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alumni_id')->constrained('alumni')->cascadeOnDelete();
            $table->foreignId('fee_template_id')->constrained('fee_templates')->cascadeOnDelete();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['alumni_id', 'fee_template_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_due_waivers');
    }
};
