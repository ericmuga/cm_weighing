<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\SeedsPlantData;
use Tests\TestCase;

/**
 * QA feedback, December 2026: a grade can be changed for an hour after the first grading, then
 * only approvers or IT can reopen it (IT reopening emails the approvers); every change is kept
 * and shown under "Graded by"; a condemned carcass says whether the animal died before slaughter.
 */
class GradingLockTest extends TestCase
{
    use DatabaseTransactions, SeedsPlantData;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPlantData();
        config(['grading.edit_minutes' => 60, 'grading.approvers' => ['boss'], 'grading.it_users' => ['itguy']]);
    }

    private function grade(array $change = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->user)->post('/QA/update/grade/v2', $change + [
            'item_id' => $this->ids['grading'], 'agg_no' => 1, 'fat_group' => 2, 'narration' => 'ok',
            'dentition' => 1, 'fat_cover' => 1, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1,
        ], self::AJAX);
    }

    private function row()
    {
        return DB::table('qa_grading')->find($this->ids['grading']);
    }

    private function user(string $username): User
    {
        return User::create(['username' => $username, 'email' => "$username@example.com"]);
    }

    public function testGradeCanBeChangedWithinTheHourThenLocks()
    {
        $this->grade()->assertOk()->assertJson(['graded_by' => 'tester']);
        $first = $this->row()->first_graded_at;
        $this->assertNotNull($first);

        $this->travel(59)->minutes();
        $this->grade(['fat_group' => 3])->assertOk();
        $this->assertEquals(3, $this->row()->qa_classification);
        $this->assertEquals($first, $this->row()->first_graded_at, 'A regrade must not restart the hour.');

        $this->travel(2)->minutes();
        $this->grade(['fat_group' => 1])->assertStatus(423)->assertJsonFragment(['success' => false]);
        $this->assertEquals(3, $this->row()->qa_classification);
    }

    public function testOnlyApproversAndItCanReopen()
    {
        $this->grade()->assertOk();
        $this->travel(61)->minutes();

        $this->actingAs($this->user)->postJson("/QA/grading/{$this->ids['grading']}/reopen")->assertForbidden();

        Mail::fake();
        $this->actingAs($this->user('boss'))->postJson("/QA/grading/{$this->ids['grading']}/reopen")->assertOk();
        Mail::assertNothingOutgoing();

        // anyone in QA can now regrade, for another hour
        $this->grade(['fat_group' => 3])->assertOk();
        $this->travel(61)->minutes();
        $this->grade(['fat_group' => 1])->assertStatus(423);
    }

    public function testItReopeningEmailsTheApprovers()
    {
        $this->user('boss');
        $this->grade()->assertOk();
        $this->travel(61)->minutes();

        Mail::fake();
        $this->actingAs($this->user('itguy'))->postJson("/QA/grading/{$this->ids['grading']}/reopen")->assertOk();

        $this->assertNotNull($this->row()->reopened_until);
        Mail::assertSent(\App\Mail\GradingReopened::class, fn ($mail) => $mail->hasTo('boss@example.com') && str_contains($mail->body, 'itguy (IT) reopened'));
    }

    public function testEveryChangeIsKeptAndShown()
    {
        $this->grade()->assertOk();
        $this->grade(['fat_group' => 3])->assertOk();
        $this->travel(61)->minutes();
        $this->actingAs($this->user('boss'))->postJson("/QA/grading/{$this->ids['grading']}/reopen")->assertOk();

        $actions = DB::table('qa_grading_history')->where('qa_grading_id', $this->ids['grading'])->orderBy('id')->pluck('action')->all();
        $this->assertEquals(['graded', 'regraded', 'reopened'], $actions);

        $this->actingAs($this->user)->get('/QA/grading/v2')->assertOk()
            ->assertSee('Graded By')->assertSee('history-count">3</span> change(s)', false)->assertSee('regraded Commercial')->assertSee('reopened');
    }

    public function testCondemnedAsksIfTheAnimalWasDeadBeforeSlaughter()
    {
        $this->grade(['fat_group' => 10, 'bruising' => 5])->assertStatus(422);

        $this->grade(['fat_group' => 10, 'bruising' => 5, 'dead_before_slaughter' => 1])
            ->assertOk()->assertJson(['dead_before_slaughter' => 1]);
        $this->assertEquals([10, 1], [$this->row()->qa_classification, (int) $this->row()->dead_before_slaughter]);
        $this->actingAs($this->user)->get('/QA/grading/v2')->assertSee('Dead before slaughter');

        // not condemned any more: the note goes
        $this->grade(['fat_group' => 2, 'dead_before_slaughter' => 1])->assertOk();
        $this->assertNull($this->row()->dead_before_slaughter);
    }

    public function testReportShowsWhoGradedAndTheDeadNote()
    {
        $this->grade(['fat_group' => 10, 'bruising' => 5, 'dead_before_slaughter' => 1])->assertOk();

        $response = $this->actingAs($this->user)->post('/QA/reports/qa-grading', ['from_date' => today()->toDateString(), 'to_date' => today()->toDateString()]);
        $response->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertEquals(['Narration', 'Graded By', 'First Graded At'], array_slice($sheet[0], -3));
        $this->assertEquals('Dead before slaughter. ok', $sheet[1][count($sheet[0]) - 3]);
        $this->assertEquals('tester', $sheet[1][count($sheet[0]) - 2]);
    }

    public function testOldGradingPageAlsoLocksAfterAnHour()
    {
        DB::table('slaughter_data')->where('id', $this->ids['slaughter'])->update(['graded_at' => now()->subMinutes(61), 'fat_group' => 'FG1']);

        $this->actingAs($this->user)->from('/QA/grading')->post('/QA/update/grade', ['item_id' => $this->ids['slaughter'], 'agg_no' => 1, 'fat_group' => 'FG2'])
            ->assertRedirect('/QA/grading');
        $this->assertEquals('FG1', DB::table('slaughter_data')->find($this->ids['slaughter'])->fat_group);

        $this->actingAs($this->user('boss'))->post('/QA/update/grade', ['item_id' => $this->ids['slaughter'], 'agg_no' => 1, 'fat_group' => 'FG2']);
        $this->assertEquals('FG2', DB::table('slaughter_data')->find($this->ids['slaughter'])->fat_group);
    }
}
