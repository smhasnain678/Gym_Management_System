<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the member_code_sequences table (atomic counter).
     * One-row table, locked with lockForUpdate for concurrency safety.
     * Never uses MAX(code) or MAX(id) — uses only the counter.
     */
    public function up(): void
    {
        Schema::create('member_code_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();
        });

        // Seed the counter to the highest currently-assigned code number.
        // If members table already has codes from the backfill, pick the max.
        $maxCode = DB::table('members')->orderByRaw("CAST(SUBSTR(code, 5) AS INTEGER) DESC")->value('code');
        $lastValue = 0;
        if ($maxCode) {
            $lastValue = (int) substr($maxCode, 4);
        }

        DB::table('member_code_sequences')->insert([
            'last_value'  => $lastValue,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('member_code_sequences');
    }
};

