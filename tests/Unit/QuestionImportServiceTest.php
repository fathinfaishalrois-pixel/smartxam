<?php

namespace Tests\Unit;

use App\Services\Import\QuestionImportService;
use RuntimeException;
use Tests\TestCase;

class QuestionImportServiceTest extends TestCase
{
    private function withTempFile(string $contents, callable $callback): mixed
    {
        $path = tempnam(sys_get_temp_dir(), 'aise-import-');
        file_put_contents($path, $contents);
        try {
            return $callback($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_txt_parser_keeps_options_continuations_keys_and_explanations_attached_to_the_correct_question(): void
    {
        $source = <<<'TXT'
1. Apa fungsi utama organ berikut?
A. Mengatur sistem tubuh dan menjaga
   keseimbangan internal
B. Menghasilkan energi
C. Mengedarkan darah
Kunci Jawaban: B
Pembahasan: Organ tersebut berperan dalam proses energi.

2. Berapakah hasil 2 + 3?
A. 4
B. 5
C. 6
Kunci Jawaban: B
TXT;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'txt'));

        $this->assertCount(2, $result['questions']);
        $this->assertSame([1, 2], array_column($result['questions'], 'number'));
        $this->assertSame("Mengatur sistem tubuh dan menjaga\nkeseimbangan internal", $result['questions'][0]['options'][0]['content']);
        $this->assertSame('B', $result['questions'][0]['correct_option']);
        $this->assertSame('Organ tersebut berperan dalam proses energi.', $result['questions'][0]['explanation']);
        $this->assertSame('B', $result['questions'][1]['correct_option']);
    }

    public function test_numbered_steps_inside_question_do_not_split_question_when_not_at_paragraph_boundary(): void
    {
        $source = <<<'TXT'
1. Perhatikan urutan kegiatan berikut:
1) Siapkan alat.
2) Amati hasilnya.
Apa kesimpulan yang tepat?
A. Kesimpulan A
B. Kesimpulan B

2. Soal berikutnya?
A. Pilihan A
B. Pilihan B
TXT;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'txt'));

        $this->assertCount(2, $result['questions']);
        $this->assertStringContainsString('1) Siapkan alat.', $result['questions'][0]['content']);
        $this->assertStringContainsString('2) Amati hasilnya.', $result['questions'][0]['content']);
        $this->assertSame(2, $result['questions'][1]['number']);
    }

    public function test_trailing_answer_key_section_is_not_imported_as_extra_questions(): void
    {
        $source = <<<'TXT'
1. Pilih jawaban benar.
A. Salah
B. Benar

2. Pilih jawaban lainnya.
A. Benar
B. Salah

KUNCI JAWABAN
1. B
2. A
TXT;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'txt'));

        $this->assertCount(2, $result['questions']);
        $this->assertSame(['B', 'A'], array_column($result['questions'], 'correct_option'));
    }

    public function test_json_parser_rejects_non_array_questions_and_malformed_option_records(): void
    {
        $service = new QuestionImportService();
        $this->withTempFile('{"title":"Test","questions":{}}', function ($path) use ($service) {
            try {
                $service->parse($path, 'json');
                $this->fail('Expected malformed JSON structure to be rejected.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('questions berupa array', $exception->getMessage());
            }
        });

        $this->withTempFile(json_encode([
            'title' => 'Test',
            'questions' => [[
                'number' => 1,
                'type' => 'multiple_choice',
                'content' => 'Pertanyaan',
                'options' => [['key' => 'A']],
            ]],
        ]), function ($path) use ($service) {
            try {
                $service->parse($path, 'json');
                $this->fail('Expected malformed option record to be rejected.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Setiap opsi', $exception->getMessage());
            }
        });
    }
    public function test_markdown_numbered_answer_key_section_does_not_become_extra_questions(): void
    {
        $source = <<<'MD'
# Latihan

1. Pertanyaan pertama?
A. Salah
B. Benar

2. Pertanyaan kedua?
A. Benar
B. Salah

## KUNCI JAWABAN
1. B
2. A
MD;
        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'md'));

        $this->assertCount(2, $result['questions']);
        $this->assertSame(['B', 'A'], array_column($result['questions'], 'correct_option'));
    }

    public function test_math_notation_is_preserved_during_json_import(): void
    {
        $payload = [
            'title' => 'Matematika',
            'questions' => [[
                'number' => 1,
                'type' => 'multiple_choice',
                'content' => 'Hitung $\\frac{1}{2} + \sqrt{4}$.',
                'options' => [
                    ['key' => 'A', 'content' => '$2$'],
                    ['key' => 'B', 'content' => '$\\frac{5}{2}$'],
                ],
                'correct_option' => 'B',
            ]],
        ];
        $result = $this->withTempFile(json_encode($payload, JSON_UNESCAPED_UNICODE), fn ($path) => (new QuestionImportService())->parse($path, 'json'));

        $this->assertSame('Hitung $\\frac{1}{2} + \sqrt{4}$.', $result['questions'][0]['content']);
        $this->assertSame('$\\frac{5}{2}$', $result['questions'][0]['options'][1]['content']);
    }

    public function test_docx_extracts_paragraph_text_when_required_php_extensions_are_available(): void
    {
        if (!class_exists(\ZipArchive::class) || !class_exists(\DOMDocument::class)) {
            $this->markTestSkipped('DOCX parser requires PHP zip and dom extensions.');
        }

        $path = tempnam(sys_get_temp_dir(), 'aise-docx-');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body><w:p><w:r><w:t>1. Pertanyaan DOCX?</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>A. Pilihan satu</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>B. Pilihan dua</w:t></w:r></w:p></w:body></w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        try {
            $result = (new QuestionImportService())->parse($path, 'docx');
            $this->assertCount(1, $result['questions']);
            $this->assertSame('Pertanyaan DOCX?', $result['questions'][0]['content']);
            $this->assertSame('Pilihan dua', $result['questions'][0]['options'][1]['content']);
        } finally {
            @unlink($path);
        }
    }


    public function test_text_import_extracts_essay_reference_answer_keywords_and_rubric(): void
    {
        $source = <<<'TXT'
1. Jelaskan fungsi jantung pada manusia!
Kunci Jawaban Essay:
Jantung berfungsi memompa darah ke seluruh tubuh.
Kata Kunci: jantung, memompa darah, seluruh tubuh
Sinonim: memompa darah=mengalirkan darah
Rubrik:
Fungsi organ|40|jantung, fungsi organ
Proses|35|memompa darah
Tujuan|25|seluruh tubuh
Pembahasan:
Jantung merupakan organ pemompa darah.
TXT;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'txt'));
        $question = $result['questions'][0];

        $this->assertSame('essay', $question['type']);
        $this->assertSame('Jantung berfungsi memompa darah ke seluruh tubuh.', $question['essay_config']['reference_answer']);
        $this->assertContains('memompa darah', $question['essay_config']['keywords']);
        $this->assertSame(['mengalirkan darah'], $question['essay_config']['synonyms']['memompa darah']);
        $this->assertCount(3, $question['essay_config']['rubric']);
        $this->assertSame('Jantung merupakan organ pemompa darah.', $question['explanation']);
    }

    public function test_json_import_extracts_essay_config_and_suggests_rubric_for_review_when_missing(): void
    {
        $payload = [
            'title' => 'Paket Essay',
            'questions' => [[
                'number' => 1,
                'type' => 'essay',
                'content' => 'Jelaskan fungsi jantung.',
                'reference_answer' => 'Jantung memompa darah ke seluruh tubuh.',
            ]],
        ];

        $result = $this->withTempFile(json_encode($payload, JSON_UNESCAPED_UNICODE), fn ($path) => (new QuestionImportService())->parse($path, 'json'));
        $question = $result['questions'][0];

        $this->assertSame('Jantung memompa darah ke seluruh tubuh.', $question['essay_config']['reference_answer']);
        $this->assertNotEmpty($question['essay_config']['keywords']);
        $this->assertNotEmpty($question['essay_config']['rubric']);
        $this->assertTrue($question['essay_config']['rubric_suggested']);
        $this->assertTrue($question['essay_config']['needs_review']);
    }


    public function test_trailing_answer_key_section_can_contain_essay_reference_answers(): void
    {
        $source = <<<'TXT'
1. Jelaskan fungsi jantung.

2. Jelaskan fungsi paru-paru.

KUNCI JAWABAN
1. Jantung memompa darah ke seluruh tubuh.
2. Paru-paru membantu pertukaran oksigen dan karbon dioksida.
TXT;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'txt'));

        $this->assertCount(2, $result['questions']);
        $this->assertSame('Jantung memompa darah ke seluruh tubuh.', $result['questions'][0]['essay_config']['reference_answer']);
        $this->assertSame('Paru-paru membantu pertukaran oksigen dan karbon dioksida.', $result['questions'][1]['essay_config']['reference_answer']);
        $this->assertTrue($result['questions'][0]['essay_config']['rubric_suggested']);
    }


    public function test_markdown_trailing_answer_key_section_extracts_essay_reference(): void
    {
        $source = <<<'MD'
# Paket Essay

1. Jelaskan fungsi jantung.

## KUNCI JAWABAN

1. Jantung memompa darah ke seluruh tubuh.
MD;

        $result = $this->withTempFile($source, fn ($path) => (new QuestionImportService())->parse($path, 'md'));

        $this->assertCount(1, $result['questions']);
        $this->assertSame('Jantung memompa darah ke seluruh tubuh.', $result['questions'][0]['essay_config']['reference_answer']);
    }


    public function test_essay_without_reference_answer_is_flagged_and_not_fabricated(): void
    {
        $payload = [
            'title' => 'Essay tanpa kunci',
            'questions' => [[
                'number' => 1,
                'type' => 'essay',
                'content' => 'Jelaskan fungsi jantung.',
            ]],
        ];

        $result = $this->withTempFile(json_encode($payload, JSON_UNESCAPED_UNICODE), fn ($path) => (new QuestionImportService())->parse($path, 'json'));
        $question = $result['questions'][0];

        $this->assertSame('', $question['essay_config']['reference_answer']);
        $this->assertSame([], $question['essay_config']['rubric']);
        $this->assertTrue($question['essay_config']['needs_review']);
        $this->assertNotEmpty($question['issues']);
    }

}
