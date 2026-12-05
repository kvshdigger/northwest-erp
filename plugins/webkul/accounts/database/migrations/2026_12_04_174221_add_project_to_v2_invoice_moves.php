<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts_account_moves', fn (Blueprint $table) =>$table->unsignedBigInteger('v2_project_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('accounts_account_moves', fn (Blueprint $table) =>$table->dropColumn('v2_project_id'));
    }
};
