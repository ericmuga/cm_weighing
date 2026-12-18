<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Some columns were changed by hand in the databases, so they no longer match
 * the migrations. This brings a new database and a hand-edited one to the same
 * definition. Columns are only ever widened, so no data is cut, and running it
 * on a database that already matches changes nothing.
 */
return new class extends Migration
{
    public function up()
    {
        // NVARCHAR lengths; international numbers (+254 7xx xxx xxx) need more than 12.
        $this->widen('customers', 'phone_number', 20);
        $this->widen('transfers', 'vehicle_no', 20);
        $this->widen('slaughter_data', 'fat_group', 50);
        $this->widen('offal_prices', 'description', 255);
        $this->widen('deboning', 'narration', -1); // was TEXT in places, which SQL Server has deprecated

        // A NULL here made "deleted != 1" silently hide the carcass from every report.
        DB::statement('UPDATE slaughter_data SET deleted = 0 WHERE deleted IS NULL');
        if ($this->column('slaughter_data', 'deleted')->is_nullable) {
            DB::statement('ALTER TABLE slaughter_data ALTER COLUMN deleted TINYINT NOT NULL');
        }

        $this->addSlaughterUserForeignKey();
    }

    public function down()
    {
        // Nothing to undo: the columns are only wider than before.
    }

    /** Make a column a nullable NVARCHAR of at least $length characters (-1 = MAX). */
    private function widen(string $table, string $column, int $length): void
    {
        $current = $this->column($table, $column);
        $chars = (int) $current->max_length; // bytes; NVARCHAR uses two per character
        if ($current->type === 'nvarchar' && $chars > 0) {
            $chars = intdiv($chars, 2);
        }

        $isMax = in_array($current->type, ['text', 'ntext'], true) || $chars === -1;
        $target = ($isMax || $length === -1) ? -1 : max($length, $chars);

        if ($current->type === 'nvarchar' && $chars === $target && $current->is_nullable) {
            return;
        }

        $size = $target === -1 ? 'MAX' : $target;
        DB::statement("ALTER TABLE [{$table}] ALTER COLUMN [{$column}] NVARCHAR({$size}) NULL");
    }

    private function column(string $table, string $column): object
    {
        return DB::selectOne(
            'SELECT ty.name AS type, c.max_length, c.is_nullable FROM sys.columns c
             JOIN sys.types ty ON ty.user_type_id = c.user_type_id
             WHERE c.object_id = OBJECT_ID(?) AND c.name = ?',
            [$table, $column]
        ) ?? throw new RuntimeException("Column {$table}.{$column} is missing: run the earlier migrations first.");
    }

    private function addSlaughterUserForeignKey(): void
    {
        $exists = DB::selectOne(
            "SELECT 1 AS found FROM sys.foreign_keys WHERE parent_object_id = OBJECT_ID('slaughter_data') AND referenced_object_id = OBJECT_ID('users')"
        );
        if ($exists) {
            return;
        }

        $orphans = DB::table('slaughter_data')->whereNotIn('user_id', DB::table('users')->select('id'))->count();
        if ($orphans > 0) {
            // Don't block the deployment or touch history over this.
            Log::warning("slaughter_data.user_id foreign key not added: {$orphans} row(s) point at users that no longer exist.");
            return;
        }

        Schema::table('slaughter_data', fn ($table) => $table->foreign('user_id')->references('id')->on('users'));
    }
};
