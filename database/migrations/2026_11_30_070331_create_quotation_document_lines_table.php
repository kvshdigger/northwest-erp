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
        Schema::create('quotation_document_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id')->index();
            $table->unsignedBigInteger('quotation_line_id')->index();
            $table->string('kind', 30);
            $table->unsignedBigInteger('document_id');
            $table->unsignedBigInteger('document_line_id');
            $table->json('snapshot');
            $table->unique(['kind', 'document_line_id']);
            $table->index(['kind', 'document_id']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_document_lines');
    }
};
