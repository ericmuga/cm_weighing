<?php

namespace Tests\Feature;

use App\Models\GradingSetting;
use App\Models\KitchenReceiver;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\FakesExternalServices;
use Tests\Concerns\SeedsPlantData;
use Tests\TestCase;

/**
 * Every action that saves something or calls another service: posts the fields
 * the page really sends, then checks what reached the database.
 */
class SaveActionsTest extends TestCase
{
    use DatabaseTransactions, FakesExternalServices, SeedsPlantData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlantData();
    }

    private function send(string $url, array $data, string $method = 'post')
    {
        return $this->actingAs($this->user)->from('/customers')->$method($url, $data);
    }

    /** Compares only the expected columns, so a failure names the wrong one. */
    private function assertRow(array $expected, $row): void
    {
        $this->assertNotNull($row, 'Nothing was saved.');
        $actual = array_intersect_key((array) $row, $expected);
        ksort($expected);
        ksort($actual);
        $this->assertEquals($expected, $actual);
    }

    private function latest(string $table)
    {
        return DB::table($table)->orderByDesc('id')->first();
    }

    /* ---------------------------------- Login ---------------------------------- */

    public function testFirstLoginCreatesTheUserAndSignsIn()
    {
        $this->useFakeServices();

        $this->post('/', ['username' => 'jdoe', 'password' => 'right'])->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertRow(['username' => 'jdoe', 'email' => 'jdoe@farmerschoice.com'], $this->latest('users'));
        $this->get('/slaughter/dashboard')->assertOk();
    }

    public function testExistingUserLogsInWithoutBeingDuplicated()
    {
        $this->useFakeServices();
        $user = User::create(['username' => 'jdoe', 'email' => 'jdoe@farmerschoice.com']);
        DB::table('users')->where('id', $user->id)->update(['session' => 'an-older-session-id']);

        $this->post('/', ['username' => 'jdoe', 'password' => 'right'])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, DB::table('users')->where('username', 'jdoe')->count());
    }

    public function testFailedLoginsStaySignedOut()
    {
        $this->useFakeServices();
        foreach (['wrong', 'garbage', ''] as $password) {
            $this->from('/')->post('/', ['username' => 'jdoe', 'password' => $password])->assertRedirect('/');
            $this->assertGuest();
        }

        config(['app.login_api_url' => 'http://127.0.0.1:1/login']); // service is down
        $this->from('/')->post('/', ['username' => 'jdoe', 'password' => 'right'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertSame(0, DB::table('users')->where('username', 'jdoe')->count());
    }

    public function testLogout()
    {
        $this->actingAs($this->user)->get('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/slaughter/dashboard')->assertRedirect('/');
    }

    public function testSavingNeedsALogin()
    {
        $before = DB::table('slaughter_data')->count();
        $this->post('/slaughter/weigh-save', ['receipt_no' => 'R1'])->assertRedirect('/');
        $this->assertSame($before, DB::table('slaughter_data')->count());
        $this->getJson('/api/user')->assertUnauthorized();
    }

    /* ---------------------------------- Scales and SMS ---------------------------------- */

    public function testScaleReadingAndPortListReachThePage()
    {
        $this->useFakeServices();
        $this->actingAs($this->user);

        // The reply is JSON inside a JSON string; the pages parse it themselves.
        $reading = json_decode(json_decode($this->get('/scale/read?comport=COM1')->assertOk()->getContent()), true);
        $this->assertSame('125.40', $reading['response']);

        $ports = json_decode(json_decode($this->get('/scale/comport-list')->assertOk()->getContent()), true);
        $this->assertSame(['COM1', 'COM3'], $ports['response']);
    }

    public function testScaleServiceDownIsNotAServerError()
    {
        config(['app.read_scale_api_url' => ':1/scale', 'app.list_comport_api_url' => ':1/ports']);
        $this->actingAs($this->user)->get('/scale/read?comport=COM1')->assertOk();
        $this->get('/scale/comport-list')->assertOk();
    }

    public function testSmsCredentialsAreAddedByTheServer()
    {
        $this->useFakeServices();
        config(['app.sms_sender_id' => 'CM', 'app.sms_api_key' => 'secret-key', 'app.sms_client_id' => 'client-1']);
        $message = [['Number' => '254700000000', 'Text' => 'Qty: 5 & "ok"']];

        // Credentials sent by a browser are ignored.
        $reply = json_decode($this->actingAs($this->user)->postJson('/slaughter/send-sms', ['MessageParameters' => $message, 'ApiKey' => 'other'])->assertOk()->getContent(), true);

        $this->assertSame(
            ['SenderId' => 'CM', 'MessageParameters' => $message, 'ApiKey' => 'secret-key', 'ClientId' => 'client-1'],
            $reply['received']
        );
        $this->assertSame(0, $reply['ErrorCode']);

        $this->postJson('/slaughter/send-sms', ['MessageParameters' => [['Number' => 'abc', 'Text' => 'x']]])->assertStatus(422);
    }

    public function testScaleSettingsSaveAndRefreshTheWeighPage()
    {
        $this->actingAs($this->user)->get('/slaughter/weigh')->assertOk(); // caches the old settings
        $id = DB::table('scale_configs')->where('section', 'slaughter')->value('id');

        $this->send('/scale/update', [
            'item_id' => $id, 'item_name' => 'Scale 1', 'edit_comport' => 'COM7', 'edit_baud' => '4800', 'edit_tareweight' => 3.5,
        ])->assertRedirect('/customers');

        $this->assertRow(['comport' => 'COM7', 'baudrate' => '4800', 'tareweight' => 3.5], DB::table('scale_configs')->find($id));
        $this->assertFalse(Cache::has('weigh_configs'));
        $this->get('/slaughter/weigh')->assertSee('COM7');
    }

    /* ---------------------------------- Slaughter ---------------------------------- */

    public function testBeefWeightIsSavedWithItsCarcassCode()
    {
        $this->send('/slaughter/weigh-save', [
            'agg_no' => 2, 'receipt_no' => 'R1', 'item_code' => 'BG1006', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'reading' => 100,
            'side_A' => 100.5, 'side_B' => 99.5, 'total_weight' => 200, 'tare_weight' => 4.8, 'total_net' => 195.2, 'settlement_weight' => 190.32,
            'classification_code' => 'HG+170',
        ])->assertRedirect('/customers');

        $this->assertRow([
            'agg_no' => 2, 'receipt_no' => 'R1', 'item_code' => 'BG1021', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'sideA_weight' => 100.5,
            'sideB_weight' => 99.5, 'total_weight' => 200, 'tare_weight' => 4.8, 'total_net' => 195.2, 'settlement_weight' => 190.32,
            'classification_code' => 'HG+170', 'user_id' => $this->user->id, 'deleted' => 0,
        ], $this->latest('slaughter_data'));
    }

    public function testLambWeightIsSavedFromTheSingleWeightField()
    {
        $this->send('/slaughter/weigh-save', [
            'agg_no' => 3, 'receipt_no' => 'R1', 'item_code' => 'BG1101', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'total_weight' => null,
            'total_weight2' => 18.2, 'tare_weight' => 0.2, 'total_net' => 18, 'settlement_weight' => 17.55, 'classification_code' => 'LAMB',
        ])->assertRedirect('/customers');

        $this->assertRow(
            ['agg_no' => 3, 'item_code' => 'BG1900', 'total_weight' => 18.2, 'sideA_weight' => 0, 'settlement_weight' => 17.55],
            $this->latest('slaughter_data')
        );
    }

    public function testWholeCarcassIsSplitEquallyBetweenTheSides()
    {
        // one hook: 200.25 kg less one 2.2 kg tare = 198.05 net, settlement 97.5% = 193.09
        $this->send('/slaughter/weigh-save', [
            'agg_no' => 4, 'receipt_no' => 'R1', 'item_code' => 'BG1006', 'vendor_no' => 'V1', 'vendor_name' => 'Farmer One', 'reading' => 200.25,
            'weigh_mode' => 'whole', 'side_A' => 0, 'side_B' => 0, 'total_weight' => 200.25, 'tare_weight' => 2.2, 'total_net' => 198.05,
            'settlement_weight' => 193.09, 'classification_code' => 'HG+170',
        ])->assertRedirect('/customers');

        $this->assertRow([
            'agg_no' => 4, 'item_code' => 'BG1021', 'sideA_weight' => 100.13, 'sideB_weight' => 100.12, 'total_weight' => 200.25,
            'tare_weight' => 2.2, 'total_net' => 198.05, 'settlement_weight' => 193.09, 'classification_code' => 'HG+170',
        ], $this->latest('slaughter_data'));
    }

    public function testWholeCarcassEditKeepsTheSidesEqual()
    {
        $this->send('/slaughter/edit', [
            'item_id' => $this->ids['slaughter'], 'edit_item_name' => 'High Grade', 'edit_weigh_mode' => 'whole', 'edit_tareweight' => 2,
            'edit_A' => 150, 'edit_B' => 1, 'edit_total' => 181, 'edit_net' => 179, 'edit_settlement' => 174.52, 'edit_classification_code' => 'HG+170',
        ])->assertRedirect('/customers')->assertSessionHasNoErrors();

        $this->assertRow([
            'tare_weight' => 2, 'sideA_weight' => 90.5, 'sideB_weight' => 90.5, 'total_weight' => 181, 'total_net' => 179, 'settlement_weight' => 174.52,
        ], DB::table('slaughter_data')->find($this->ids['slaughter']));
    }

    public function testWeighPageOffersWholeCarcass()
    {
        $this->actingAs($this->user)->get('/slaughter/weigh')->assertOk()
            ->assertSee('name="weigh_mode"', false)->assertSee('Whole carcass (split equally, one tare)')->assertSee('name="edit_weigh_mode"', false);
    }

    public function testWeighPageOffersEveryTareWeightInBothLists()
    {
        $tares = ['1.5', '1.8', '1.9', '2.0', '2.2', '3.0', '4.4'];
        $xpath = fn ($html) => new \DOMXPath(tap(new \DOMDocument(), fn ($d) => @$d->loadHTML($html)));
        $values = fn ($x, $name) => array_map(fn ($o) => $o->getAttribute('value'), iterator_to_array($x->query("//select[@name='$name']/option")));

        $x = $xpath($this->actingAs($this->user)->get('/slaughter/weigh')->assertOk()->getContent());
        $this->assertSame($tares, $values($x, 'tare_weight'));
        $this->assertSame($tares, $values($x, 'edit_tareweight'));
        $this->assertSame('1.5', $x->query("//select[@name='tare_weight']/option[@selected]")->item(0)->getAttribute('value'));

        // after a failed save the tare that was picked stays selected
        $x = $xpath($this->withSession(['_old_input' => ['tare_weight' => '4.4']])->get('/slaughter/weigh')->getContent());
        $this->assertSame('4.4', $x->query("//select[@name='tare_weight']/option[@selected]")->item(0)->getAttribute('value'));
    }

    public function testWeighEntryCanBeCorrectedAndTheOldValuesAreLogged()
    {
        $this->send('/slaughter/edit', [
            'item_id' => $this->ids['slaughter'], 'edit_item_name' => 'High Grade', 'edit_tareweight' => 5, 'edit_A' => 100, 'edit_B' => 101,
            'edit_total' => 201, 'edit_net' => 196, 'edit_settlement' => 191.1, 'edit_classification_code' => 'HG+170',
        ])->assertRedirect('/customers')->assertSessionHasNoErrors();

        $this->assertRow([
            'tare_weight' => 5, 'sideA_weight' => 100, 'sideB_weight' => 101, 'total_weight' => 201, 'total_net' => 196,
            'settlement_weight' => 191.1, 'classification_code' => 'HG+170',
        ], DB::table('slaughter_data')->find($this->ids['slaughter']));
        $log = $this->latest('change_logs');
        $this->assertRow(['table_name' => 'slaughter_data', 'item_id' => $this->ids['slaughter'], 'user_id' => $this->user->id], $log);
        $this->assertEquals(209.82, json_decode($log->description)->settlement_weight);
    }

    public function testOffalCustomerCanBeChangedUntilPublished()
    {
        $change = ['id' => $this->ids['offal'], 'customer_id' => $this->ids['customer2']];
        $offal = fn () => DB::table('offals')->find($this->ids['offal']);

        $this->send('/slaughter/offals/update', $change)->assertRedirect('/customers');
        $this->assertRow(['customer_id' => $this->ids['customer2'], 'updated_by' => $this->user->id, 'net_weight' => 10], $offal());

        DB::table('offals')->where('id', $this->ids['offal'])->update(['published' => 1]);
        $this->send('/slaughter/offals/update', ['customer_id' => $this->ids['customer']] + $change);
        $this->assertRow(['customer_id' => $this->ids['customer2']], $offal());
    }

    public function testOffalCanBeArchivedUntilPublished()
    {
        foreach ([1, 0] as $published) {
            DB::table('offals')->where('id', $this->ids['offal'])->update(['published' => $published]);
            $this->send('/slaughter/offals/archive', ['id' => $this->ids['offal']])->assertRedirect('/customers');
            $this->assertEquals($published ? 0 : 1, DB::table('offals')->find($this->ids['offal'])->archived);
        }
    }

    /* ---------------------------------- eTIMS (Business Central tables) ---------------------------------- */

    /** Temporary copies of the BC tables, on the test connection and rolled back with it. */
    private function fakeBusinessCentral(): void
    {
        $main = DB::connection('main');
        $main->setPdo(DB::connection()->getPdo())->setReadPdo(DB::connection()->getPdo());
        $main->unprepared("
            CREATE TABLE [CM\$Purch_ Inv_ Header] ([No_] nvarchar(20), [Buy-from Vendor No_] nvarchar(20), [Buy-from Vendor Name] nvarchar(50),
                [Pay-to Vendor No_] nvarchar(20), [Your Reference] nvarchar(35), [Vendor Posting Group] nvarchar(20), [Buy-from County] nvarchar(30),
                [Posting Date] datetime, [Uncommitted] tinyint);
            CREATE TABLE [CM\$Purch_ Inv_ Line] ([Document No_] nvarchar(20), [Type] int, [Quantity] decimal(38,20), [Amount] decimal(38,20));
            CREATE TABLE [CM\$Vendor] ([No_] nvarchar(20), [Phone No_] nvarchar(30));
            CREATE TABLE [CM\$Purch_ Cr_ Memo Hdr_] ([No_] nvarchar(20), [Vendor Cr_ Memo No_] nvarchar(35), [Your Reference] nvarchar(35));
            CREATE TABLE [CM\$Purch_ Cr_ Memo Line] ([Document No_] nvarchar(20), [Amount] decimal(38,20));
            INSERT INTO [CM\$Purch_ Inv_ Header] VALUES ('PI1', 'V1', 'Farmer One', 'V1', 'SET-77', 'COWFARMERS', '', '20261201', 0);
            INSERT INTO [CM\$Purch_ Inv_ Line] VALUES ('PI1', 2, 200, 90000);
            INSERT INTO [CM\$Vendor] VALUES ('V1', '0711222333');
        ");
    }

    public function testEtimsInvoiceNumberAndSmsStatusAreSaved()
    {
        $this->fakeBusinessCentral();
        $header = fn () => DB::connection('main')->table('CM$Purch_ Inv_ Header')->where('No_', 'PI1')->first();

        config(['app.sms_api_key' => 'secret-key', 'app.sms_client_id' => 'client-1']);
        $this->actingAs($this->user)->get('/slaughter/pending-etims')->assertOk()->assertSee('SET-77')->assertSee('0711222333')
            ->assertDontSee('secret-key')->assertDontSee('client-1');

        $this->postJson('/slaughter/update-sms-sent-status', ['settlement_no' => 'SET-77'])->assertJson(['success' => true]);
        $this->assertEquals(1, $header()->Uncommitted);

        $this->send('/slaughter/update-pending-etims', ['item_name' => 'SET-77', 'cu_inv_no' => 'KRA123'])->assertRedirect('/customers');
        $this->assertSame('KRA123', $header()->{'Buy-from County'});
        $this->assertRow(['settlement_no' => 'SET-77', 'cu_inv_no' => 'KRA123', 'user_id' => $this->user->id], $this->latest('settlement_purchase_invoices'));

        $this->get('/slaughter/pending-etims')->assertOk()->assertDontSee('0711222333');
    }

    /* ---------------------------------- QA ---------------------------------- */

    public function testFirstVersionGradingIsSaved()
    {
        $this->send('/QA/update/grade', ['item_id' => $this->ids['slaughter'], 'agg_no' => 1, 'fat_group' => 'FG1', 'narration' => 'ok'])
            ->assertRedirect('/customers');

        $row = DB::table('slaughter_data')->find($this->ids['slaughter']);
        $this->assertRow(['fat_group' => 'FG1', 'narration' => 'ok', 'grading_user' => $this->user->id], $row);
        $this->assertNotNull($row->graded_at);
        $this->assertRow(['table_name' => 'slaughter_data', 'item_id' => $this->ids['slaughter']], $this->latest('change_logs'));
    }

    public function testScorecardGradingIsSavedAndAnswered()
    {
        $form = ['item_id' => $this->ids['grading'], 'agg_no' => 1, 'fat_group' => 1, 'narration' => 'good'];
        $columns = [
            'dentition' => 'dentition', 'fat_cover' => 'fat_cover', 'fat_color' => 'fat_color', 'meat_color' => 'meat_color',
            'bruising' => 'bruising', 'muscle' => 'muscle_conformation',
        ];

        // Use the first value the page really offers for each parameter.
        $dom = new \DOMDocument();
        @$dom->loadHTML($this->actingAs($this->user)->get('/QA/grading/v2')->assertOk()->getContent());
        $xpath = new \DOMXPath($dom);
        foreach (array_keys($columns) as $field) {
            $choice = $xpath->query("(//select[@name='$field']//option[@value!=''] | //input[@name='$field'][@type='radio'][@value!=''])[1]")->item(0);
            $this->assertNotNull($choice, "The page offers no choices for $field.");
            $form[$field] = $choice->getAttribute('value');
        }

        $this->post('/QA/update/grade/v2', $form, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['success' => true, 'waiting_for' => [], 'awaiting_weight' => false]);

        $row = DB::table('qa_grading')->find($this->ids['grading']);
        $expected = ['qa_classification' => 1, 'narration' => 'good', 'graded_by' => $this->user->id];
        foreach ($columns as $field => $column) {
            $expected[$column] = $form[$field];
        }
        $this->assertRow($expected, $row);
        $this->assertNotNull($row->auto_classification);
        $this->assertNotNull($row->classification_code);

        // The same form without JavaScript redirects back.
        $this->send('/QA/update/grade/v2', $form)->assertRedirect('/customers');
    }

    public function testGradingSettingsSaveForEditorsOnly()
    {
        $values = fn () => array_intersect_key(GradingSetting::all(), array_flip(GradingSetting::keysFor('beef')));
        $new = ['beef_premium_min_weight' => 205] + $values();

        config(['grading.settings_users' => ['someone-else']]);
        $this->send('/QA/settings/beef', $new)->assertForbidden();
        $this->assertEquals(200, $values()['beef_premium_min_weight']);

        config(['grading.settings_users' => ['tester']]);
        $this->send('/QA/settings/beef', $new)->assertRedirect('/QA/settings/beef')->assertSessionHasNoErrors();
        $this->assertEquals(205, $values()['beef_premium_min_weight']);
        $this->assertRow(
            ['key' => 'beef_premium_min_weight', 'new_value' => 205, 'changed_by_username' => 'tester'],
            $this->latest('grading_setting_changes')
        );

        // High Grade may not start above Premium.
        $this->send('/QA/settings/beef', ['beef_highgrade_min_weight' => 250] + $new)->assertSessionHasErrors();
        $this->assertEquals(170, $values()['beef_highgrade_min_weight']);
    }

    /* ---------------------------------- Stock ---------------------------------- */

    private function transfer(array $changes = []): array
    {
        return $changes + [
            'item_code' => 'BG2001', 'description' => 'Topside', 'batch_no' => 'B7', 'crate_tareweight' => ['1.8'], 'total_crates' => 2,
            'black_crates' => 0, 'narration' => 'for sale', 'reading' => 30.6, 'tare_weight' => 3.6, 'net_weight' => 27, 'from_location_code' => 'B1020',
            'to_location_code' => 'B1570', 'vehicle_no' => 'KAA 111A',
        ];
    }

    public function testInternalTransferWaitsToBeReceived()
    {
        $this->send('/stock/transfer/save', $this->transfer(['manual_weight' => 'on']))->assertRedirect('/customers')->assertSessionHasNoErrors();

        $this->assertRow([
            'item_code' => 'BG2001', 'batch_no' => 'B7', 'scale_reading' => 30.6, 'net_weight' => 27, 'from_location_code' => 'B1020',
            'to_location_code' => 'B1570', 'transfer_type' => 'internal', 'narration' => 'for sale', 'manual_weight' => 1, 'vehicle_no' => 'KAA 111A',
            'user_id' => $this->user->id, 'received_date' => null,
        ], $this->latest('transfers'));
    }

    public function testTransferToFclIsExternal()
    {
        $this->send('/stock/transfer/save', $this->transfer(['to_location_code' => 'FCL']))->assertSessionHasNoErrors();
        $this->assertRow(['to_location_code' => 'FCL', 'transfer_type' => 'external', 'manual_weight' => 0], $this->latest('transfers'));
    }

    public function testKitchenTransferNeedsAVerifiedReceiver()
    {
        $receiver = KitchenReceiver::where('name', 'Cook')->value('id');
        $transfer = $this->transfer(['to_location_code' => 'B4400', 'kitchen_receiver_id' => $receiver]);
        $verify = fn ($number) => $this->postJson('/stock/transfers/kitchen-receiver/verify', ['kitchen_receiver_id' => $receiver, 'kitchen_receiver_identity' => $number]);
        $count = DB::table('transfers')->count();

        $this->send('/stock/transfer/save', $transfer)->assertSessionHasErrors('kitchen_receiver_id');
        $verify('9999')->assertStatus(422);
        $this->assertSame($count, DB::table('transfers')->count());

        $verify(' 12 34 ')->assertOk()->assertJson(['success' => true, 'receiver' => 'Cook']);
        $this->send('/stock/transfer/save', $transfer)->assertSessionHasNoErrors();
        $row = $this->latest('transfers');
        $this->assertRow(['to_location_code' => 'B4400', 'vehicle_no' => '--', 'received_weight' => 27, 'kitchen_receiver_id' => $receiver], $row);
        $this->assertNotNull($row->received_date);

        // One verification covers one transfer.
        $this->send('/stock/transfer/save', $transfer)->assertSessionHasErrors('kitchen_receiver_id');
    }

    public function testStockTakeEntryIsSaved()
    {
        $entry = ['item_code' => 'BG2001', 'unit_of_measure' => 'KG', 'weight' => 12.5, 'pieces' => 4, 'location_code' => 'B1570', 'stock_date' => today()->toDateString()];

        $this->actingAs($this->user)->postJson('/stock/records/save', $entry)->assertOk()->assertJson(['status' => 'success']);
        $this->assertRow(['item_code' => 'BG2001', 'weight' => 12.5, 'pieces' => 4, 'location_code' => 'B1570', 'user_id' => $this->user->id], $this->latest('stocks'));

        $this->postJson('/stock/records/save', ['stock_date' => today()->addDay()->toDateString()] + $entry)->assertStatus(422);
    }

    public function testKitchenReceiversCanBeManaged()
    {
        $list = '/stock/settings/kitchen-receivers';
        $new = ['_method' => 'POST', 'name' => 'New Cook', 'employee_number' => 'E2', 'identity_number' => 'ab 5678', 'active' => 1];

        $this->send($list, $new)->assertRedirect($list)->assertSessionHasNoErrors();
        $receiver = KitchenReceiver::where('employee_number', 'E2')->firstOrFail();
        $this->assertTrue($receiver->active);
        $this->assertTrue(Hash::check('AB5678', $receiver->identity_hash));

        // An unticked "active" is not sent; an empty ID number keeps the old one.
        $this->send("$list/{$receiver->id}", ['_method' => 'PUT', 'name' => 'Renamed', 'employee_number' => 'E2', 'identity_number' => ''])
            ->assertRedirect($list)->assertSessionHasNoErrors();
        $receiver->refresh();
        $this->assertSame(['Renamed', false], [$receiver->name, $receiver->active]);
        $this->assertTrue(Hash::check('AB5678', $receiver->identity_hash));

        $this->send("$list/{$receiver->id}", ['_method' => 'DELETE'])->assertRedirect($list);
        $this->assertNull(KitchenReceiver::find($receiver->id));

        config(['kitchen.receiver_admin_users' => []]);
        $this->send($list, $new)->assertForbidden();
    }

    public function testKitchenReceiverWithTransfersIsDeactivatedNotDeleted()
    {
        $id = KitchenReceiver::where('name', 'Cook')->value('id');
        DB::table('transfers')->where('id', $this->ids['transfer'])->update(['kitchen_receiver_id' => $id]);

        $this->send("/stock/settings/kitchen-receivers/$id", [], 'delete');

        $this->assertFalse(KitchenReceiver::findOrFail($id)->active);
    }

    /* ---------------------------------- Customers and butchery ---------------------------------- */

    public function testCustomerIsCreatedAndUpdated()
    {
        $customer = ['name' => "O'Neil & Sons", 'phone_number' => '0722000000', 'location' => 'Nairobi', 'kra_pin' => 'P000000000A'];
        $this->send('/customers/create', $customer)->assertRedirect('/customers')->assertSessionHasNoErrors();
        $row = $this->latest('customers');
        $this->assertRow($customer, $row);

        $this->send("/customers/update/{$row->id}", ['location' => 'Thika'] + $customer)->assertSessionHasNoErrors();
        $this->assertRow(['location' => 'Thika'] + $customer, DB::table('customers')->find($row->id));

        $this->send('/customers/create', ['name' => ''])->assertSessionHasErrors(['name', 'phone_number']);
        $this->send('/customers/update/99999999', $customer)->assertNotFound();
    }

    public function testButcherySidesAreSaved()
    {
        $this->send('/butchery/scale2/save', ['side_count' => 2, 'reading' => 210.5, 'manual_weight' => 'on', 'tare_weight' => 10.5, 'net_weight' => 200])
            ->assertRedirect('/customers')->assertSessionHasNoErrors();

        $this->assertRow([
            'product_code' => 'BG1021', 'carcass_count' => 2, 'scale_reading' => 210.5, 'tareweight' => 10.5, 'netweight' => 200,
            'is_manual' => 1, 'user_id' => $this->user->id,
        ], $this->latest('butchery_sides'));
    }

    public function testDeboningWeightIsSaved()
    {
        $this->send('/butchery/scale3/save', [
            'product' => 'BG2001', 'production_process_code' => 3, 'reading' => 25, 'tareweight' => 3.6, 'net' => 21.4, 'no_of_crates' => 2,
            'no_of_pieces' => 7, 'batch_no' => 'B1', 'desc' => 'trimmed',
        ])->assertRedirect('/customers')->assertSessionHasNoErrors();

        $this->assertRow([
            'product_code' => 'BG2001', 'process_code' => 3, 'scale_reading' => 25, 'tareweight' => 3.6, 'netweight' => 21.4,
            'no_of_pieces' => 7, 'is_manual' => 0, 'narration' => 'trimmed',
        ], $this->latest('deboning'));
    }
}
