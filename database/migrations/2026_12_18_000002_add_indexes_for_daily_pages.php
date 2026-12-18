<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The pages filter by day and match carcasses by receipt and number, but only
 * primary keys were indexed, so each page load read whole tables.
 */
return new class extends Migration
{
    private const INDEXES = [
        'slaughter_data' => [['created_at'], ['receipt_no', 'agg_no']],
        'qa_grading' => [['slaughter_date'], ['receipt_no', 'agg_no', 'slaughter_date']],
        'receipts' => [['slaughter_date', 'receipt_no']],
        'offals' => [['created_at']],
        'transfers' => [['created_at'], ['received_date']],
        'deboning' => [['created_at']],
        'butchery_sides' => [['created_at']],
    ];

    public function up()
    {
        $this->eachIndex(function (string $table, array $columns, string $name, bool $exists) {
            if (! $exists) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        });
    }

    public function down()
    {
        $this->eachIndex(function (string $table, array $columns, string $name, bool $exists) {
            if ($exists) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        });
    }

    private function eachIndex(callable $callback): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $columns) {
                $name = $table . '_' . implode('_', $columns) . '_index';
                $exists = DB::selectOne('SELECT 1 AS found FROM sys.indexes WHERE object_id = OBJECT_ID(?) AND name = ?', [$table, $name]);
                $callback($table, $columns, $name, (bool) $exists);
            }
        }
    }
};
