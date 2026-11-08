<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MemberCodeService
{
    /**
     * Atomically increment the member_code_sequences counter and return
     * the next formatted code (e.g. "MEM-0001").
     *
     * Uses lockForUpdate to prevent concurrent duplicate codes.
     * NEVER uses max('code') or max('id') — always reads from the counter.
     */
    public function next(): string
    {
        $nextValue = DB::transaction(function () {
            $sequence = DB::table('member_code_sequences')
                ->lockForUpdate()
                ->first();

            $newValue = $sequence->last_value + 1;

            DB::table('member_code_sequences')
                ->where('id', $sequence->id)
                ->update([
                    'last_value' => $newValue,
                    'updated_at' => now(),
                ]);

            return $newValue;
        });

        return 'MEM-' . str_pad($nextValue, 4, '0', STR_PAD_LEFT);
    }
}

