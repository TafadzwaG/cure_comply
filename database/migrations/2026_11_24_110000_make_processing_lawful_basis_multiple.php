<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** An activity can rest on several lawful bases, so the single value becomes a list. */
    public function up(): void
    {
        Schema::table('processing_activities', function (Blueprint $table) {
            $table->json('lawful_bases')->nullable()->after('purpose');
        });

        DB::table('processing_activities')->whereNotNull('lawful_basis')->orderBy('id')->each(function ($row) {
            DB::table('processing_activities')->where('id', $row->id)->update(['lawful_bases' => json_encode([$row->lawful_basis])]);
        });

        Schema::table('processing_activities', function (Blueprint $table) {
            $table->dropColumn('lawful_basis');
        });
    }

    public function down(): void
    {
        Schema::table('processing_activities', function (Blueprint $table) {
            $table->string('lawful_basis')->nullable()->after('purpose');
        });

        DB::table('processing_activities')->whereNotNull('lawful_bases')->orderBy('id')->each(function ($row) {
            DB::table('processing_activities')->where('id', $row->id)->update(['lawful_basis' => (json_decode($row->lawful_bases, true) ?: [null])[0]]);
        });

        Schema::table('processing_activities', function (Blueprint $table) {
            $table->dropColumn('lawful_bases');
        });
    }
};
