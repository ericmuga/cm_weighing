<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsPlantData;
use Tests\TestCase;

class QAGradingApiTest extends TestCase
{
    use DatabaseTransactions, SeedsPlantData;

    private string $url = '/api/qa/grading';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlantData();
        config(['services.bc_api.key' => 'secret']);
        DB::table('qa_grading')->where('id', $this->ids['grading'])->update([
            'dentition' => 1, 'fat_cover' => 3, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0,
            'muscle_conformation' => 2, 'qa_classification' => 3, 'graded_by' => $this->user->id,
        ]);
    }

    private function fetch(array $query)
    {
        return $this->getJson($this->url . '?' . http_build_query($query), ['X-API-Key' => 'secret']);
    }

    public function testRejectsMissingOrWrongKey()
    {
        $this->getJson($this->url . '?from_date=' . today()->toDateString())->assertStatus(401);
        $this->getJson($this->url . '?from_date=' . today()->toDateString(), ['X-API-Key' => 'nope'])->assertStatus(401);
    }

    public function testRejectsEveryCallWhenNoKeyIsConfigured()
    {
        config(['services.bc_api.key' => '']);
        $this->getJson($this->url . '?from_date=' . today()->toDateString(), ['X-API-Key' => ''])->assertStatus(401);
    }

    public function testRequiresFromDate()
    {
        $this->fetch([])->assertStatus(422);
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
            ->assertJsonPath('data.0.graded_by_name', 'tester')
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
}
