<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add members.code (VARCHAR 20, UNIQUE).
     * Step 1: add as nullable.
     * Step 2: backfill sequential MEM-XXXX codes by id order.
     * Step 3: on MySQL, make NOT NULL (SQLite stays nullable — enforced by observer).
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
        });

        // Backfill: assign MEM-0001, MEM-0002... by id order for existing rows
        $members = DB::table('members')->orderBy('id')->get(['id']);
        $counter = 1;
        foreach ($members as $member) {
            DB::table('members')->where('id', $member->id)->update([
                'code' => 'MEM-' . str_pad($counter++, 4, '0', STR_PAD_LEFT),
            ]);
        }

        // On MySQL only: enforce NOT NULL after backfill
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE members MODIFY COLUMN code VARCHAR(20) NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};

