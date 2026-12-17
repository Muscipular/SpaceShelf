<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceCheck(true);
    }

    public function down(): void
    {
        if (DB::table('item_movements')->where('kind', 'shop')->exists()) {
            throw new RuntimeException('已有商店交易，须保留流水及持仓。');
        }
        $this->replaceCheck(false);
    }

    private function replaceCheck(bool $shop): void
    {
        $db = DB::connection();
        if (!in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $drop = $db->isMaria() ? 'DROP CONSTRAINT' : 'DROP CHECK';
        $condition = "((kind = 'award' AND quantity_delta = 1 AND round_id IS NOT NULL AND request_id IS NULL)
            OR (kind = 'use' AND quantity_delta = -1 AND round_id IS NULL AND request_id IS NOT NULL))
            AND import_offer_id IS NULL
            OR (kind = 'import' AND quantity_delta = 1 AND import_offer_id IS NOT NULL AND round_id IS NULL AND request_id IS NULL)";
        if ($shop) {
            $condition .= " OR (kind = 'shop' AND quantity_delta BETWEEN 1 AND 99 AND import_offer_id IS NULL
                AND round_id IS NULL AND request_id IS NOT NULL AND payload_hash IS NOT NULL AND result IS NOT NULL)";
        }
        DB::statement("ALTER TABLE item_movements $drop item_movement_kind, ADD CONSTRAINT item_movement_kind CHECK ($condition)");
    }
};
