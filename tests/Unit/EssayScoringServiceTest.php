<?php

namespace Tests\Unit;

use App\Services\Essay\EssayScoringService;
use PHPUnit\Framework\TestCase;

class EssayScoringServiceTest extends TestCase
{
    private function config(): array
    {
        return [
            'reference_answer' => 'Fungsi jantung adalah memompa darah ke seluruh tubuh.',
            'keywords' => ['fungsi jantung', 'memompa darah'],
            'synonyms' => [
                'memompa darah' => ['mengalirkan darah'],
            ],
            'rubric' => [
                ['name' => 'Fungsi organ', 'weight' => 40, 'keywords' => ['fungsi jantung', 'organ pemompa']],
                ['name' => 'Proses', 'weight' => 35, 'keywords' => ['memompa darah', 'mengalirkan darah']],
                ['name' => 'Tujuan', 'weight' => 25, 'keywords' => ['seluruh tubuh', 'peredaran darah']],
            ],
        ];
    }

    public function test_it_normalizes_case_spaces_and_punctuation_and_tolerates_configured_digit_typo(): void
    {
        $service = new EssayScoringService();
        $normalized = $service->normalizeText('fUngs1 ,Ja.ntung   adalah memompa    darah!!!', [
            'fungsi', 'jantung', 'memompa', 'darah',
        ]);

        $this->assertSame('fungsi jantung adalah memompa darah', $normalized['text']);
        $this->assertContains(['from' => 'fungs1', 'to' => 'fungsi'], $normalized['corrections']);
    }

    public function test_it_scores_rubric_and_accepts_configured_synonym(): void
    {
        $service = new EssayScoringService();
        $result = $service->evaluate(
            'Fungsi jantung sebagai organ pemompa, mengalirkan darah ke seluruh tubuh.',
            $this->config()
        );

        $this->assertSame('auto_graded', $result['status']);
        $this->assertGreaterThanOrEqual(80, $result['score']);
        $this->assertCount(3, $result['details']);
    }

    public function test_it_does_not_fuzzy_change_numeric_or_formula_tokens(): void
    {
        $service = new EssayScoringService();
        $normalized = $service->normalizeText('H20 bernilai 2,5 bukan 25', ['H2O', '2,5', '25']);

        $this->assertStringContainsString('h20', $normalized['text']);
        $this->assertStringContainsString('2,5', $normalized['text']);
        $this->assertStringContainsString('25', $normalized['text']);
        $this->assertSame([], $normalized['corrections']);
    }

    public function test_missing_rubric_requires_manual_review(): void
    {
        $result = (new EssayScoringService())->evaluate('Jawaban bebas', ['reference_answer' => 'Acuan']);
        $this->assertSame('needs_review', $result['status']);
        $this->assertNull($result['score']);
    }

    public function test_empty_answer_receives_zero(): void
    {
        $result = (new EssayScoringService())->evaluate('   ', $this->config());
        $this->assertSame(0.0, $result['score']);
        $this->assertSame('auto_graded', $result['status']);
    }
}
