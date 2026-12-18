<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** One realistic row in every table the pages read. Use with DatabaseTransactions. */
trait SeedsPlantData
{
    protected User $user;

    protected array $ids = [];

    protected function seedPlantData(): void
    {
        config(['grading.settings_users' => ['tester'], 'kitchen.receiver_admin_users' => ['tester']]);

        $this->user = User::create(['username' => 'tester', 'email' => 'tester@example.com']);
        $u = $this->user->id;

        DB::table('items')->insert([
            ['code' => 'BG1051', 'description' => 'Liver', 'category' => 'cm-offals', 'unit_of_measure' => 'KG'],
            ['code' => 'BG1054', 'description' => 'Hides', 'category' => 'cm-offals', 'unit_of_measure' => 'PC'],
            ['code' => 'BG2001', 'description' => 'Topside', 'category' => 'cm-prod', 'unit_of_measure' => 'KG'],
        ]);
        DB::table('carcass_types')->insert(['code' => 'BG1021', 'description' => 'High Grade Steer']);
        DB::table('fat_groups')->insert(['code' => 'FG1']);
        DB::table('transfer_locations')->insert([
            ['name' => 'Slaughter', 'location_code' => 'B1020'],
            ['name' => 'Butchery', 'location_code' => 'B1570'],
        ]);
        DB::table('transfer_vessels')->insert(['name' => 'Crate', 'tare_weight' => '1.8']);
        foreach (['slaughter' => 'Scale 1', 'butchery' => 'Scale 2', 'offals' => 'Red Offals', 'transfers' => 'Scale 4'] as $section => $scale) {
            DB::table('scale_configs')->insert([
                'scale' => $scale, 'comport' => 'COM1', 'baudrate' => '9600', 'tareweight' => 2.4, 'section' => $section, 'user_id' => $u,
            ]);
        }
        $this->ids['customer'] = DB::table('customers')->insertGetId(['name' => 'Acme', 'customer_code' => 'C01', 'phone_number' => '0700000000', 'created_at' => now(), 'updated_at' => now()]);
        $this->ids['customer2'] = DB::table('customers')->insertGetId(['name' => 'Other', 'customer_code' => 'C02', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('offal_prices')->insert(['product_code' => 'BG1051', 'bc_code' => 'BJ1', 'description' => 'Liver', 'unit_price' => 100]);
        DB::table('receipts')->insert([
            'receipt_no' => 'R1', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'receipt_date' => '01/01/2026', 'item_code' => 'BG1006',
            'description' => 'High Grade - Steer', 'received_qty' => 2, 'user_id' => $u, 'slaughter_date' => today(),
        ]);
        $this->ids['slaughter'] = DB::table('slaughter_data')->insertGetId([
            'agg_no' => 1, 'receipt_no' => 'R1', 'item_code' => 'BG1021', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'sideA_weight' => 110,
            'sideB_weight' => 110, 'total_weight' => 220, 'tare_weight' => 4.8, 'total_net' => 215.2, 'settlement_weight' => 209.82,
            'classification_code' => 'PG+200', 'user_id' => $u,
        ]);
        $this->ids['grading'] = DB::table('qa_grading')->insertGetId([
            'receipt_no' => 'R1', 'agg_no' => 1, 'item_code' => 'BG1021', 'slaughter_date' => today(),
        ]);
        $this->ids['offal'] = DB::table('offals')->insertGetId([
            'product_code' => 'BG1051', 'scale_reading' => 12, 'net_weight' => 10, 'user_id' => $u, 'customer_id' => $this->ids['customer'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ids['transfer'] = DB::table('transfers')->insertGetId([
            'item_code' => 'BG2001', 'batch_no' => 'B1', 'scale_reading' => 12, 'net_weight' => 10, 'no_of_pieces' => 3, 'from_location_code' => 'B1020',
            'to_location_code' => 'B1570', 'transfer_type' => 'internal', 'user_id' => $u, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ids['deboning'] = DB::table('deboning')->insertGetId([
            'product_code' => 'BG2001', 'scale_reading' => 20, 'tareweight' => 5.6, 'netweight' => 14.4, 'no_of_pieces' => 4, 'process_code' => 3, 'narration' => 'first', 'user_id' => $u,
        ]);
        DB::table('butchery_sides')->insert(['product_code' => 'BG1021', 'carcass_count' => 2, 'scale_reading' => 100, 'tareweight' => 2, 'netweight' => 98, 'user_id' => $u]);
        DB::table('stocks')->insert(['item_code' => 'BG2001', 'unit_of_measure' => 'KG', 'weight' => 5, 'pieces' => 1, 'location_code' => 'B1570', 'stock_date' => today(), 'user_id' => $u, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('kitchen_receivers')->insert(['name' => 'Cook', 'employee_number' => 'E1', 'identity_hash' => bcrypt('1234'), 'created_at' => now(), 'updated_at' => now()]);
    }
}
