<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('v2_cashbook_classifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('move_line_id')->unique();
            $table->unsignedBigInteger('project_id')->nullable()->index();
            $table->unsignedBigInteger('claim_id')->nullable()->unique();
            $table->string('category', 100);
            $table->string('receipt_path')->nullable();
            $table->uuid('request_id')->nullable()->unique();
            $table->unsignedBigInteger('creator_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('v2_cashbook_classifications');
    }
};
