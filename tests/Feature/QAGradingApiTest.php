<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QAGradingApiTest extends TestCase
{
    private string $url = '/api/qa/grading';

    protected function setUp(): void
    {
        parent::setUp();

        $database = config('database.connections.' . config('database.default') . '.database');
        if (! is_string($database) || ! preg_match('/[-_]test$/i', $database)) {
            throw new \RuntimeException('QA API tests require a dedicated database ending in -test or _test.');
        }

        DB::beginTransaction();
        config(['services.bc_api.key' => 'secret']);

        $userId = DB::table('users')->insertGetId(['username' => 'qa-api-test', 'email' => 'qa-api-test@example.com']);
        DB::table('carcass_types')->insert(['code' => 'QAAPI', 'description' => 'High Grade Steer']);
        DB::table('receipts')->insert([
            'receipt_no' => 'R1', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One',
            'item_code' => 'QAAPI', 'description' => 'Steer', 'received_qty' => 1,
            'user_id' => $userId, 'slaughter_date' => today(),
        ]);
        DB::table('slaughter_data')->insert([
            'agg_no' => 1, 'receipt_no' => 'R1', 'item_code' => 'QAAPI', 'vendor_no' => 'V1',
            'vendor_name' => 'Farmer One', 'total_weight' => 220, 'tare_weight' => 4.8,
            'total_net' => 215.2, 'settlement_weight' => 209.82, 'classification_code' => 'PG+200',
            'user_id' => $userId,
        ]);
        DB::table('qa_grading')->insert([
            'receipt_no' => 'R1', 'agg_no' => 1, 'item_code' => 'QAAPI', 'slaughter_date' => today(),
            'dentition' => 1, 'fat_cover' => 3, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0,
            'muscle_conformation' => 2, 'qa_classification' => 3, 'graded_by' => $userId,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function fetch(array $body)
    {
        return $this->postJson($this->url, $body, ['X-API-Key' => 'secret']);
    }

    public function testRejectsMissingOrWrongKey()
    {
        $this->postJson($this->url, ['from_date' => today()->toDateString()])->assertStatus(401);
        $this->postJson($this->url, ['from_date' => today()->toDateString()], ['X-API-Key' => 'nope'])->assertStatus(401);
    }

    public function testRejectsEveryCallWhenNoKeyIsConfigured()
    {
        config(['services.bc_api.key' => '']);
        $this->postJson($this->url, ['from_date' => today()->toDateString()], ['X-API-Key' => ''])->assertStatus(401);
    }

    public function testRequiresFromDate()
    {
        $this->fetch([])->assertStatus(422);
    }

    public function testGetIsNotSupported()
    {
        $this->getJson($this->url, ['X-API-Key' => 'secret'])->assertStatus(405);
    }

    public function testPageCanBeSelectedInTheRequestBody()
    {
        DB::table('qa_grading')->insert([
            'receipt_no' => 'R1', 'agg_no' => 2, 'item_code' => 'QAAPI', 'slaughter_date' => today(),
        ]);

        $response = $this->fetch(['from_date' => today()->toDateString(), 'per_page' => 1, 'page' => 2])
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2);
        $this->assertEquals(2, $response->json('data.0.agg_no'));
    }

    public function testReturnsGradingWithDescriptionsAndJoins()
    {
        $today = today()->toDateString();

        $this->fetch(['from_date' => $today, 'to_date' => $today])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.receipt_no', 'R1')
            ->assertJsonPath('data.0.vendor_no', 'V1')
            ->assertJsonPath('data.0.vendor_name', 'Farmer One')
            ->assertJsonPath('data.0.item_description', 'High Grade Steer')
            ->assertJsonPath('data.0.dentition_description', 'Full mouth')
            ->assertJsonPath('data.0.fat_cover_description', 'Inadequate')
            ->assertJsonPath('data.0.muscle_conformation_description', 'Fairly conformed')
            ->assertJsonPath('data.0.qa_classification_name', 'Commercial')
            ->assertJsonPath('data.0.weigh_classification_code', 'PG+200')
            ->assertJsonPath('data.0.graded_by_name', 'qa-api-test')
            ->assertJsonPath('data.0.first_graded_at', null)
            ->assertJsonPath('data.0.is_graded', true);
    }

    public function testFiltersByDateRangeReceiptAndVendor()
    {
        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();

        $this->fetch(['from_date' => $yesterday, 'to_date' => $yesterday])->assertOk()->assertJsonPath('meta.total', 0);
        $this->fetch(['from_date' => $yesterday, 'to_date' => $today])->assertOk()->assertJsonPath('meta.total', 1);
        $this->fetch(['from_date' => $today, 'receipt_no' => 'R1, R9'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->fetch(['from_date' => $today, 'receipt_no' => 'R9'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->fetch(['from_date' => $today, 'vendor_no' => 'V1'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->fetch(['from_date' => $today, 'vendor_no' => 'V2'])->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function testOlderGradingRowsWithoutLockFieldsRemainReadable()
    {
        $row = DB::table('qa_grading')->where('receipt_no', 'R1')->first();
        $row->vendor_no = 'V1';
        $row->vendor_name = 'Farmer One';
        $row->item_description = 'High Grade Steer';
        $row->settlement_weight = 209.82;
        $row->weigh_classification_code = 'PG+200';
        $row->graded_by_name = 'qa-api-test';
        unset($row->first_graded_at, $row->dead_before_slaughter);

        $present = new \ReflectionMethod(\App\Http\Controllers\Api\QAGradingApiController::class, 'present');
        $present->setAccessible(true);
        $result = $present->invoke(new \App\Http\Controllers\Api\QAGradingApiController(), $row);

        $this->assertNull($result['first_graded_at']);
        $this->assertNull($result['dead_before_slaughter']);
    }
}
