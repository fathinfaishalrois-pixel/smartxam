<?php

namespace App\Services\Essay;

use Illuminate\Support\Str;

class EssayScoringService
{
    private const NEGATIONS = ['tidak', 'bukan', 'belum', 'tanpa', 'jangan', 'never', 'not', 'no'];

    /**
     * Score a free-text answer using locally configured rubric criteria.
     * This is deterministic rule-based assessment, not an LLM or full semantic understanding.
     */
    public function evaluate(?string $answer, array $config): array
    {
        $answer = trim((string) $answer);
        if ($answer === '') {
            return [
                'score' => 0.0,
                'status' => 'auto_graded',
                'feedback' => 'Jawaban kosong. Nilai otomatis 0.',
                'details' => [],
                'normalization' => ['typo_corrections' => []],
            ];
        }

        $criteria = $this->validCriteria($config['rubric'] ?? []);
        if ($criteria === []) {
            return [
                'score' => null,
                'status' => 'needs_review',
                'feedback' => 'Rubrik penilaian belum dikonfigurasi. Jawaban perlu diperiksa secara manual.',
                'details' => [],
                'normalization' => ['typo_corrections' => []],
            ];
        }

        $vocabulary = $this->buildVocabulary($config, $criteria);
        $normalized = $this->normalizeText($answer, $vocabulary);
        $answerTokens = $this->tokens($normalized['text']);
        $synonyms = $this->synonymLookup($config['synonyms'] ?? []);

        $details = [];
        $weightedScore = 0.0;
        $totalWeight = array_sum(array_column($criteria, 'weight'));

        foreach ($criteria as $criterion) {
            $terms = array_map(fn ($term) => $this->normalizeText($term, [])['text'], $criterion['keywords']);
            $matched = [];
            foreach ($terms as $term) {
                $termTokens = $this->tokens($term);
                if ($termTokens === []) {
                    continue;
                }

                $variants = [$termTokens];
                $canonical = implode(' ', $termTokens);
                foreach ($synonyms[$canonical] ?? [] as $synonym) {
                    $variants[] = $this->tokens($this->normalizeText($synonym, [])['text']);
                }

                foreach ($variants as $variant) {
                    if ($variant !== [] && $this->containsPhrase($answerTokens, $variant)) {
                        $matched[] = $term;
                        break;
                    }
                }
            }

            $possible = count($terms);
            $ratio = $possible > 0 ? count(array_unique($matched)) / $possible : 0;
            $criterionScore = round($ratio * $criterion['weight'], 2);
            $weightedScore += $criterionScore;

            $details[] = [
                'criterion' => $criterion['name'],
                'weight' => $criterion['weight'],
                'score' => $criterionScore,
                'matched' => array_values(array_unique($matched)),
                'missing' => array_values(array_diff($terms, $matched)),
            ];
        }

        $score = $totalWeight > 0 ? round(($weightedScore / $totalWeight) * 100, 2) : null;
        $corrections = $normalized['corrections'];
        $feedback = $this->feedback($details, $score, $corrections);

        return [
            'score' => $score,
            'status' => 'auto_graded',
            'feedback' => $feedback,
            'details' => $details,
            'normalization' => ['typo_corrections' => $corrections],
        ];
    }

    public function normalizeText(string $text, array $vocabulary): array
    {
        $text = $this->lower($text);
        $text = str_replace(["\u{00A0}", "\u{2007}", "\u{202F}"], ' ', $text);
        $text = preg_replace('/[\p{Z}\s]+/u', ' ', $text) ?? $text;

        // Remove punctuation embedded between letters (e.g. "ja.ntung" -> "jantung").
        $text = preg_replace('/(?<=\p{L})[.](?=\p{L})/u', '', $text) ?? $text;

        // Preserve decimal separators and meaningful digits; other punctuation becomes spacing.
        $text = preg_replace('/(?<!\d)[,](?!\d)|(?<!\d)[.](?!\d)/u', ' ', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N},.]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/[\p{Z}\s]+/u', ' ', trim($text)) ?? trim($text);

        $tokens = $this->tokens($text);
        $corrections = [];
        $safeVocabulary = array_values(array_unique(array_filter(array_map(
            fn ($word) => $this->lower(trim((string) $word)),
            $vocabulary
        ))));

        foreach ($tokens as &$token) {
            if (in_array($token, self::NEGATIONS, true) || preg_match('/\d/', $token)) {
                // Common digit-for-letter typo is only considered if the token has no
                // meaningful numeric/formula structure and a configured word supports it.
                if (!preg_match('/^[a-z]+[013457]$/', $token)) {
                    continue;
                }
                $candidate = strtr($token, ['1' => 'i', '0' => 'o', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't']);
                if (in_array($candidate, $safeVocabulary, true)) {
                    $corrections[] = ['from' => $token, 'to' => $candidate];
                    $token = $candidate;
                }
                continue;
            }

            if (in_array($token, $safeVocabulary, true) || $this->length($token) < 5) {
                continue;
            }

            $best = null;
            $bestDistance = 2;
            foreach ($safeVocabulary as $word) {
                if (preg_match('/\d/', $word) || abs($this->length($word) - $this->length($token)) > 1) {
                    continue;
                }
                $distance = levenshtein($token, $word);
                if ($distance < $bestDistance) {
                    $best = $word;
                    $bestDistance = $distance;
                }
            }
            if ($best !== null) {
                $corrections[] = ['from' => $token, 'to' => $best];
                $token = $best;
            }
        }
        unset($token);

        return ['text' => implode(' ', $tokens), 'corrections' => $corrections];
    }

    private function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function validCriteria(mixed $criteria): array
    {
        if (!is_array($criteria)) {
            return [];
        }

        $valid = [];
        foreach ($criteria as $criterion) {
            if (!is_array($criterion)) {
                continue;
            }
            $name = trim((string) ($criterion['name'] ?? ''));
            $weight = (float) ($criterion['weight'] ?? 0);
            $keywords = array_values(array_filter(array_map(
                fn ($value) => trim((string) $value),
                is_array($criterion['keywords'] ?? null) ? $criterion['keywords'] : []
            )));
            if ($name !== '' && $weight > 0 && $keywords !== []) {
                $valid[] = ['name' => $name, 'weight' => $weight, 'keywords' => $keywords];
            }
        }

        return abs(array_sum(array_column($valid, 'weight')) - 100) < 0.001 ? $valid : [];
    }

    private function buildVocabulary(array $config, array $criteria): array
    {
        $words = [];
        foreach ($criteria as $criterion) {
            foreach ($criterion['keywords'] as $keyword) {
                $words = [...$words, ...$this->tokens($this->normalizeText($keyword, [])['text'])];
            }
        }
        foreach (($config['keywords'] ?? []) as $keyword) {
            $words = [...$words, ...$this->tokens($this->normalizeText((string) $keyword, [])['text'])];
        }
        if (!empty($config['reference_answer'])) {
            $words = [...$words, ...$this->tokens($this->normalizeText((string) $config['reference_answer'], [])['text'])];
        }
        foreach (($config['synonyms'] ?? []) as $canonical => $variants) {
            $words = [...$words, ...$this->tokens((string) $canonical)];
            foreach ((array) $variants as $variant) {
                $words = [...$words, ...$this->tokens((string) $variant)];
            }
        }

        return array_values(array_unique($words));
    }

    private function synonymLookup(mixed $synonyms): array
    {
        if (!is_array($synonyms)) {
            return [];
        }
        $lookup = [];
        foreach ($synonyms as $canonical => $variants) {
            $key = implode(' ', $this->tokens($this->normalizeText((string) $canonical, [])['text']));
            $lookup[$key] = array_values(array_filter((array) $variants, 'is_string'));
        }

        return $lookup;
    }

    private function tokens(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+(?:[,.][\p{N}]+)*/u', $text, $matches);
        return $matches[0] ?? [];
    }

    private function containsPhrase(array $haystack, array $needle): bool
    {
        if (count($needle) > count($haystack)) {
            return false;
        }
        for ($i = 0; $i <= count($haystack) - count($needle); $i++) {
            if (array_slice($haystack, $i, count($needle)) === $needle) {
                return true;
            }
        }

        return false;
    }

    private function feedback(array $details, ?float $score, array $corrections): string
    {
        $matched = [];
        $missing = [];
        foreach ($details as $detail) {
            $matched = [...$matched, ...$detail['matched']];
            $missing = [...$missing, ...$detail['missing']];
        }

        $message = $score >= 99.99
            ? 'Semua unsur rubrik ditemukan dalam jawaban.'
            : ($score >= 60
                ? 'Sebagian besar unsur rubrik sudah terpenuhi. Periksa kembali unsur yang belum tercakup.'
                : 'Jawaban belum mencakup sebagian besar unsur dalam rubrik.');

        if ($missing !== []) {
            $message .= ' Unsur yang belum terdeteksi: ' . implode(', ', array_unique($missing)) . '.';
        }
        if ($corrections !== []) {
            $message .= ' Sistem menoleransi kemungkinan salah ketik: ' . implode(', ', array_map(
                fn ($item) => $item['from'] . ' → ' . $item['to'],
                $corrections
            )) . '.';
        }

        return $message;
    }
}
