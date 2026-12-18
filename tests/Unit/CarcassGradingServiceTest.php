<?php

namespace Tests\Unit;

use App\Models\CarcassGradingService as G;
use Tests\TestCase;

/**
 * Verifies app/Models/CarcassGradingService.php against the worked examples in
 * "Grading template formulation (2).xlsx" (BEST CASE / WORST CASE tabs).
 */
class CarcassGradingServiceTest extends TestCase
{
    public function testPremiumBestCaseScoresEighteenAndGradesPremiumWhenHeavy()
    {
        $r = G::compute(['dentition' => 3, 'fat_cover' => 4, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1], 250);

        $this->assertSame(18, $r['verdict1']);
        $this->assertSame(G::PREMIUM, $r['classification']);
        $this->assertFalse($r['is_indeterminate']);
    }

    public function testScoreSeventeenTiesPremiumAndHighgradeAndWeightBreaksTheTie()
    {
        $attrs = ['dentition' => 3, 'fat_cover' => 1, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1];

        $heavy = G::compute($attrs, 250); // tier 5 -> fully supports Premium
        $this->assertSame(17, $heavy['verdict1']);
        $this->assertSame([G::PREMIUM, G::HIGHGRADE], $heavy['candidates']);
        $this->assertSame(G::PREMIUM, $heavy['classification']);
        $this->assertFalse($heavy['is_indeterminate']);

        $mid = G::compute($attrs, 190); // tier 4 -> weight caps it down to High Grade
        $this->assertSame(G::HIGHGRADE, $mid['classification']);
        $this->assertFalse($mid['is_indeterminate']);

        $light = G::compute($attrs, 130); // tier 2 -> below both tied grades, so weight decides the grade
        $this->assertSame(G::STANDARD, $light['classification']);
        $this->assertFalse($light['is_indeterminate']);
    }

    public function testPremiumWeightFloorIs200kgNotTheOld220kg()
    {
        // Verdict1=17 ties Premium and High Grade (see the test above), so
        // weight alone decides which one wins — the sharpest place to pin
        // down exactly where the Premium floor sits.
        $attrs = ['dentition' => 3, 'fat_cover' => 1, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1];

        $this->assertSame(G::HIGHGRADE, G::compute($attrs, 199)['classification']); // just under the floor -> tier 4
        $this->assertSame(G::PREMIUM, G::compute($attrs, 200)['classification']); // at the floor -> tier 5
        $this->assertSame(G::PREMIUM, G::compute($attrs, 205)['classification']); // would've been High Grade under the old 220kg floor
    }

    public function testMildBruisingIsCommercialWhateverTheScoreOrWeight()
    {
        $attrs = ['dentition' => 1, 'fat_cover' => 2, 'fat_color' => 3, 'meat_color' => 2, 'bruising' => 1, 'muscle' => 2];

        foreach ([90, 140, 160, 250, null] as $weight) {
            $r = G::compute($attrs, $weight);
            $this->assertSame(10, $r['verdict1']);
            $this->assertSame(G::COMMERCIAL, $r['classification']);
            $this->assertFalse($r['awaiting_weight']);
        }
    }

    public function testSevereBruisingIsPoorCAndBeatsTheCommercialRules()
    {
        // Inadequate fat cover and deep yellow fat alone would give Commercial.
        $attrs = ['dentition' => 1, 'fat_cover' => 3, 'fat_color' => 2, 'meat_color' => 2, 'bruising' => 3, 'muscle' => 1];

        $r = G::compute($attrs, 100);
        $this->assertSame(8, $r['verdict1']);
        $this->assertSame(G::POOR_C, $r['classification']);
        $this->assertFalse($r['is_indeterminate']);
    }

    public function testDetainedCarcassIsPoorCRegardlessOfWeight()
    {
        $attrs = ['dentition' => 2, 'fat_cover' => 3, 'fat_color' => 2, 'meat_color' => 2, 'bruising' => 4, 'muscle' => 3];

        $r = G::compute($attrs, 300);
        $this->assertSame(7, $r['verdict1']);
        $this->assertSame(G::POOR_C, $r['classification']);
        $this->assertFalse($r['is_indeterminate']);
    }

    public function testMissingAttributeYieldsNoVerdictOrClassification()
    {
        $r = G::compute(['dentition' => 1, 'fat_cover' => 1, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0], 150);

        $this->assertNull($r['verdict1']);
        $this->assertNull($r['classification']);
    }

    public function testUnambiguousVerdictGradesWithoutNeedingWeightAtAll()
    {
        // Score 18 only ever falls in Premium's band (17-18) — nothing to tie
        // against, so weight isn't needed to resolve it.
        $attrs = ['dentition' => 3, 'fat_cover' => 4, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1];

        $r = G::compute($attrs, null);
        $this->assertSame(18, $r['verdict1']);
        $this->assertSame([G::PREMIUM], $r['candidates']);
        $this->assertSame(G::PREMIUM, $r['classification']);
        $this->assertNull($r['verdict2']); // weight unknown, so it's never computed
        $this->assertFalse($r['is_indeterminate']);
    }

    public function testMissingWeightGivesTheBestTiedGradeAsProvisional()
    {
        $r = G::compute(['dentition' => 3, 'fat_cover' => 1, 'fat_color' => 1, 'meat_color' => 1, 'bruising' => 0, 'muscle' => 1], null);

        $this->assertSame(17, $r['verdict1']);
        $this->assertSame([G::PREMIUM, G::HIGHGRADE], $r['candidates']);
        $this->assertSame(G::PREMIUM, $r['classification']);
        $this->assertTrue($r['awaiting_weight']); // not final until the weigh-in
        $this->assertNull($r['verdict2']);
    }

    public function testAppliesToOnlyMatchesBeef()
    {
        $this->assertTrue(G::appliesTo('BG1021'));
        $this->assertFalse(G::appliesTo('BG1900')); // lamb
        $this->assertFalse(G::appliesTo('BG1202')); // goat
        $this->assertFalse(G::appliesTo(null));
    }
}
