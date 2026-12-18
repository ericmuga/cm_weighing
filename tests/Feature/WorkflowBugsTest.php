<?php

namespace Tests\Feature;

use App\Http\Controllers\SlaughterController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SeedsPlantData;
use Tests\TestCase;

/** One test per bug found during the Laravel upgrade review (December 2026). */
class WorkflowBugsTest extends TestCase
{
    use DatabaseTransactions, SeedsPlantData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlantData();
    }

    public function testErrorsAreWrittenToTheLog()
    {
        Route::middleware('web')->get('/__boom', fn () => throw new \RuntimeException('boom'));
        Log::spy();

        $this->get('/__boom')->assertStatus(500);

        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains($message, 'boom'));
    }

    public function testLogViewerNeedsALogin()
    {
        $this->get('/logs')->assertRedirect('/');
    }

    public function testDeboningEntryCanBeEdited()
    {
        $this->actingAs($this->user)->post('/butchery/scale3/update', [
            'item_id' => $this->ids['deboning'], 'edit_product' => 'BG2001', 'edit_weight' => 25, 'edit_tareweight' => 5.6,
            'edit_no_pieces' => 6, 'edit_narration' => 'fixed',
        ])->assertSessionHasNoErrors();

        $row = DB::table('deboning')->find($this->ids['deboning']);
        $this->assertEquals([25, 5.6, 19.4, 6, 'fixed'], [$row->scale_reading, $row->tareweight, $row->netweight, $row->no_of_pieces, $row->narration]);
    }

    public function testStockTakeAndTransfersDoNotShareACachedProductList()
    {
        Cache::flush();
        $this->actingAs($this->user)->get('/stock/transfers/issue')->assertSee('BG1051');
        $this->actingAs($this->user)->get('/stock/records')->assertDontSee('BG1051');
    }

    public function testExportFileNameUsesTheToLocation()
    {
        $this->actingAs($this->user)->post('/stock/idt/report/export', ['from_location' => 'B1020', 'to_location' => 'B1570'])
            ->assertDownload('IDT Lines Report from location B1020 to location B1570.xlsx');
    }

    public function testUnknownReportFilterIsNotAServerError()
    {
        foreach (['/slaughter/receipts/x', '/slaughter/report/x', '/slaughter/offals-report/x'] as $url) {
            $this->actingAs($this->user)->get($url)->assertNotFound();
        }
    }

    public function testReportDatesCannotCarrySql()
    {
        $this->actingAs($this->user)->from('/QA/grading/v2')->post('/QA/reports/slaughter-grading', [
            'from_date' => "2026-01-01' OR '1'='1", 'to_date' => '2026-01-02',
        ])->assertRedirect('/QA/grading/v2')->assertSessionHasErrors('from_date');
    }

    private function importCsv(string $csv)
    {
        return $this->actingAs($this->user)->post('/slaughter/receipts/import', [
            'file' => UploadedFile::fake()->createWithContent('receipts.csv', $csv),
            'slaughter_date' => today()->format('m/d/Y'),
        ]);
    }

    public function testReceiptFileEndingInANewlineImports()
    {
        $this->importCsv("R9,x,V9,Farmer Nine,12/18/26,BG1006,High Grade - Steer,3\n")->assertRedirect();

        $this->assertEquals(3, DB::table('receipts')->where('receipt_no', 'R9')->value('received_qty'));
        $this->assertEquals(3, DB::table('qa_grading')->where('receipt_no', 'R9')->count());
    }

    public function testAnUnreadableReceiptFileKeepsTheExistingReceipts()
    {
        $this->importCsv('R9,x,V9,Farmer Nine,not-a-date,BG1006,Steer,3')->assertRedirect();

        $this->assertTrue(DB::table('receipts')->where('receipt_no', 'R1')->exists());
    }

    public function testGeneratingClassificationsLeavesEarlierDaysAlone()
    {
        $old = DB::table('qa_grading')->insertGetId([
            'receipt_no' => 'R1', 'agg_no' => 1, 'item_code' => 'BG1021', 'slaughter_date' => today()->subDays(30),
            'qa_classification' => 1, 'classification_code' => 'COMM', 'is_downgraded' => 1,
        ]);

        $this->actingAs($this->user)->post('/QA/run/grading-classes')->assertOk();

        $row = DB::table('qa_grading')->find($old);
        $this->assertSame('COMM', $row->classification_code);
        $this->assertEquals(1, $row->is_downgraded);
        $this->assertNotNull(DB::table('qa_grading')->find($this->ids['grading'])->classification_code);
    }

    public function testATransferCannotBeReceivedTwice()
    {
        $receive = fn ($weight) => $this->actingAs($this->user)->postJson('/stock/transfers/update', ['transfer_id' => $this->ids['transfer'], 'received_weight' => $weight]);

        $receive(9)->assertOk()->assertJson(['success' => true]);
        $receive(1)->assertJson(['success' => false]);

        $this->assertEquals(9, DB::table('transfers')->find($this->ids['transfer'])->received_weight);
    }

    public function testOffalWeightMustBePositive()
    {
        $this->actingAs($this->user)->post('/slaughter/offals/save', [
            'weigh_customer_id' => $this->ids['customer'], 'weigh_product_code' => 'BG1051', 'reading' => 1, 'net_weight' => -1,
        ])->assertSessionHasErrors('net_weight');
    }

    /** Swap the BC write for a recorder so nothing leaves the test. */
    private function fakeBc(?\Throwable $failure = null): object
    {
        $sent = new class { public array $orders = []; };
        $this->app->bind(SlaughterController::class, fn () => new class($sent, $failure) extends SlaughterController {
            public function __construct(private object $sent, private ?\Throwable $failure)
            {
                parent::__construct();
            }

            protected function writeToDb($data)
            {
                if ($this->failure) {
                    throw $this->failure;
                }
                $this->sent->orders[] = $data;
            }
        });

        return $sent;
    }

    private function publish(array $entries)
    {
        return $this->actingAs($this->user)->postJson('/slaughter/offals/publish', ['entries' => $entries]);
    }

    public function testPublishingInvoicesTheStoredWeightNotThePostedOne()
    {
        $bc = $this->fakeBc();

        $this->publish([['id' => $this->ids['offal'], 'product_code' => 'BG1051', 'net_weight' => 999]])->assertJson(['success' => true]);

        $this->assertEquals(10, $bc->orders[0]['weights'][0]['invoice_weight']);
        $this->assertEquals(1, DB::table('offals')->find($this->ids['offal'])->published);
    }

    public function testEntriesOfTwoCustomersAreNotInvoicedToOne()
    {
        $bc = $this->fakeBc();
        $other = DB::table('offals')->insertGetId([
            'product_code' => 'BG1051', 'scale_reading' => 5, 'net_weight' => 5, 'user_id' => $this->user->id, 'customer_id' => $this->ids['customer2'], 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->publish([
            ['id' => $this->ids['offal'], 'product_code' => 'BG1051', 'net_weight' => 10],
            ['id' => $other, 'product_code' => 'BG1051', 'net_weight' => 5],
        ])->assertJson(['success' => false]);

        $this->assertSame([], $bc->orders);
    }

    public function testAFailedBcWriteLeavesTheEntryUnpublished()
    {
        $this->fakeBc(new \RuntimeException('BC is down'));

        $this->publish([['id' => $this->ids['offal'], 'product_code' => 'BG1051', 'net_weight' => 10]])->assertJson(['success' => false]);

        $this->assertEquals(0, DB::table('offals')->find($this->ids['offal'])->published);
    }

    public function testEveryRouteHasAControllerMethod()
    {
        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();
            if (str_starts_with($action, 'App\\') && str_contains($action, '@')) {
                [$class, $method] = explode('@', $action);
                $this->assertTrue(method_exists($class, $method), "{$route->uri()} points at missing {$action}");
            }
        }
    }
}
