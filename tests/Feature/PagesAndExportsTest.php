<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Concerns\SeedsPlantData;
use Tests\TestCase;

/** Every page renders and every Excel export downloads, with data in the tables. */
class PagesAndExportsTest extends TestCase
{
    use DatabaseTransactions, SeedsPlantData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlantData();
        $this->withoutExceptionHandling();
    }

    public static function pages(): array
    {
        $urls = [
            '/', '/slaughter/dashboard', '/slaughter/weigh', '/slaughter/offals', '/slaughter/receipts', '/slaughter/receipts/today',
            '/slaughter/report', '/slaughter/report/today', '/slaughter/farmers-view', '/slaughter/farmers-view-data', '/slaughter/offals-report',
            '/slaughter/offals-report/today', '/slaughter/weigh-data-ajax?receipt=R1', '/QA/dashboard', '/QA/grading', '/QA/grading/v2',
            '/QA/grading/v2?status=pending', '/QA/settings', '/QA/settings/lamb', '/stock', '/stock/transfers/issue', '/stock/transfers/receive',
            '/stock/settings/kitchen-receivers', '/stock/records', '/stock/idt/report', '/stock/idt/report_summary', '/scale/configs/slaughter',
            '/scale/configs/offals', '/customers', '/butchery/dashboard', '/butchery/scale2', '/butchery/scale3', '/butchery/deboning/report',
            '/butchery/deboning/report/today',
        ];

        return array_combine($urls, array_map(fn ($u) => [$u], $urls));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function testPageRenders(string $url)
    {
        $response = $this->actingAs($this->user)->get($url)->assertOk();

        // Optional: keep the HTML so the pages can be opened in a real browser.
        if ($dir = env('DUMP_PAGES_TO')) {
            file_put_contents($dir . '/' . trim(preg_replace('/[^a-z0-9]+/i', '_', $url), '_') . '.html', $response->getContent());
        }
    }

    public function testTransferPrintPageRenders()
    {
        $this->actingAs($this->user)->get("/stock/transfers/{$this->ids['transfer']}/print")->assertOk()->assertSee('Topside');
    }

    public static function exports(): array
    {
        return [
            'slaughter summary' => ['/slaughter/report/summary', 'Farmer One'],
            'offals' => ['/slaughter/offals-report/export', 'Liver'],
            'offals summary' => ['/slaughter/offals-report/export-summary', 'Acme'],
            'QA grading' => ['/QA/reports/qa-grading', 'Farmer One'],
            'slaughter grading' => ['/QA/reports/slaughter-grading', 'Farmer One'],
            'IDT lines' => ['/stock/idt/report/export', 'Topside'],
            'IDT summary' => ['/stock/idt/report_summary/export', 'Topside'],
            'deboning' => ['/butchery/deboning/report/export', 'Topside'],
            'deboning summary' => ['/butchery/deboning/report/export-summary', 'Topside'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('exports')]
    public function testExportContainsTheData(string $url, string $expected)
    {
        $range = ['from_date' => today()->toDateString(), 'to_date' => today()->toDateString()];
        $response = $this->actingAs($this->user)->post($url, $range)->assertOk();

        $file = $response->baseResponse->getFile()->getPathname();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray();
        unlink($file);
        $this->assertStringContainsString($expected, json_encode($sheet));
    }
}
