<?php

namespace App\Services\Import;

use DOMDocument;
use DOMXPath;
use League\CommonMark\CommonMarkConverter;
use RuntimeException;
use ZipArchive;

class QuestionImportService
{
    public function parse(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        $text = match ($extension) {
            'pdf' => $this->pdfText($path),
            'docx' => $this->docxText($path),
            'txt' => $this->readText($path),
            'md', 'markdown' => $this->markdownToText($this->readText($path)),
            'json' => null,
            default => throw new RuntimeException('Format file tidak didukung.'),
        };

        if ($extension === 'json') {
            try {
                $data = json_decode($this->readText($path), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new RuntimeException('JSON tidak valid: ' . $e->getMessage(), 0, $e);
            }
            return $this->validateCanonical($data);
        }

        return $this->parsePlainText($text, $extension);
    }

    private function readText(string $path): string
    {
        $text = file_get_contents($path);
        if ($text === false || trim($text) === '') {
            throw new RuntimeException('Dokumen kosong atau tidak dapat dibaca.');
        }
        if (str_starts_with($text, "\xFF\xFE")) {
            $converted = @iconv('UTF-16LE', 'UTF-8//IGNORE', substr($text, 2));
            if ($converted === false) throw new RuntimeException('Encoding UTF-16LE tidak dapat dibaca.');
            $text = $converted;
        } elseif (str_starts_with($text, "\xFE\xFF")) {
            $converted = @iconv('UTF-16BE', 'UTF-8//IGNORE', substr($text, 2));
            if ($converted === false) throw new RuntimeException('Encoding UTF-16BE tidak dapat dibaca.');
            $text = $converted;
        } elseif (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        } elseif (preg_match('//u', $text) !== 1) {
            // Text exports from older Windows applications are commonly Windows-1252.
            $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $text);
            if ($converted === false) {
                throw new RuntimeException('Encoding teks tidak dikenali. Simpan ulang dokumen sebagai UTF-8.');
            }
            $text = $converted;
        }
        if (preg_match('//u', $text) !== 1) {
            throw new RuntimeException('Encoding teks tidak valid. Simpan ulang dokumen sebagai UTF-8.');
        }
        return $text;
    }

    private function pdfText(string $path): string
    {
        try {
            if (class_exists(\Smalot\PdfParser\Parser::class)) {
                $parser = new \Smalot\PdfParser\Parser();
                $text = trim($parser->parseFile($path)->getText());
            } elseif (function_exists('proc_open')) {
                // Poppler is an optional local fallback; command arguments are passed as an array,
                // so the uploaded path is never interpolated into a shell command.
                $process = @proc_open(['pdftotext', '-layout', $path, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) {
                    throw new RuntimeException('Pembaca PDF belum tersedia. Pasang smalot/pdfparser melalui Composer atau instal Poppler (pdftotext) dan tambahkan ke PATH.');
                }
                $text = stream_get_contents($pipes[1]);
                $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $exitCode = proc_close($process);
                if ($exitCode !== 0) {
                    throw new RuntimeException('PDF gagal diekstrak. Pastikan file tidak rusak/terenkripsi dan Poppler terpasang. ' . trim((string) $error));
                }
                $text = trim((string) $text);
            } else {
                throw new RuntimeException('Pembaca PDF belum tersedia. Pasang smalot/pdfparser atau Poppler (pdftotext).');
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new RuntimeException('PDF gagal dibaca. Pastikan file tidak rusak atau terenkripsi.', 0, $e);
        }
        if ($text === '') {
            throw new RuntimeException('PDF tidak memiliki teks yang bisa diekstrak. PDF hasil scan/gambar belum didukung karena memerlukan OCR.');
        }
        return $text;
    }

    private function docxText(string $path): string
    {
        if (!class_exists(ZipArchive::class) || !class_exists(DOMDocument::class)) {
            throw new RuntimeException('Pembacaan DOCX memerlukan ekstensi PHP zip dan dom. Aktifkan keduanya di php.ini, lalu restart PHP.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('File DOCX tidak valid atau rusak.');
        }
        try {
            if ($zip->numFiles > 5000) {
                throw new RuntimeException('Struktur DOCX terlalu kompleks untuk diproses dengan aman.');
            }
            $documentStat = $zip->statName('word/document.xml');
            if (!$documentStat || ($documentStat['size'] ?? 0) > 10000000) {
                throw new RuntimeException('Ukuran teks utama DOCX tidak valid atau melebihi batas 10 MB.');
            }
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false) {
                throw new RuntimeException('Struktur DOCX tidak lengkap: word/document.xml tidak ditemukan.');
            }
            if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
                throw new RuntimeException('DOCX mengandung deklarasi XML yang tidak diizinkan.');
            }
            $dom = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if (!$loaded) {
                throw new RuntimeException('Isi DOCX tidak dapat dibaca sebagai dokumen Word yang valid.');
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $paragraphs = [];
            foreach ($xpath->query('//w:body/w:p | //w:body/w:tbl//w:p') as $paragraph) {
                $parts = [];
                foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) {
                    $parts[] = match ($node->localName) {
                        'tab' => "\t",
                        'br' => "\n",
                        default => $node->textContent,
                    };
                }
                $line = trim(implode('', $parts));
                if ($line !== '') $paragraphs[] = $line;
            }
            $text = implode("\n", $paragraphs);
            if (trim($text) === '') {
                throw new RuntimeException('DOCX tidak memiliki teks yang dapat dibaca. Dokumen berisi gambar saja mungkin memerlukan OCR.');
            }
            return $text;
        } finally {
            $zip->close();
        }
    }

    private function markdownToText(string $markdown): string
    {
        $markdown = preg_replace('/\A---\s*\R.*?\R---\s*/s', '', $markdown) ?? $markdown;
        $markdown = preg_replace(
            '/^\s{0,3}#{1,6}\s*(?:SOAL(?:\s+NOMOR)?|QUESTION(?:\s+NO\.?)?)\s*[:#-]?\s*(\d{1,4})\s*#*\s*$/mi',
            "\n@@QUESTION:$1@@\n",
            $markdown
        ) ?? $markdown;
        $markdown = preg_replace('/^\s*type\s*:\s*(multiple_choice|essay)\s*$/mi', '', $markdown) ?? $markdown;
        // Preserve numbered questions and answer-key entries before CommonMark turns them into lists.
        $inAnswerKeySection = false;
        $markdown = preg_replace_callback('/^.*$/mu', static function ($match) use (&$inAnswerKeySection) {
            $line = $match[0];
            $trimmed = trim($line);
            $normalized = preg_replace('/^#{1,6}\s*/', '', $trimmed) ?? $trimmed;
            if (preg_match('/^(?:KUNCI(?:\s+JAWABAN)?|JAWABAN|ANSWER\s+KEY)\s*:?$/iu', $normalized)) {
                $inAnswerKeySection = true;
                return $line;
            }
            if ($inAnswerKeySection && preg_match('/^(\d{1,4})\s*[.):\-]?\s*([A-H])$/iu', $trimmed, $answerMatch)) {
                return '@@ANSWER:' . $answerMatch[1] . ':' . strtoupper($answerMatch[2]) . '@@';
            }
            if ($inAnswerKeySection && preg_match('/^(\d{1,4})[.)]\s+(.+)$/u', $trimmed, $essayMatch)) {
                return '@@ESSAYANSWER:' . $essayMatch[1] . "@@\n" . $essayMatch[2];
            }
            if ($inAnswerKeySection && (preg_match('/^(?:SOAL|QUESTION)\b/iu', $trimmed) || preg_match('/^@@QUESTION:\d+@@$/', $trimmed))) $inAnswerKeySection = false;
            if ($inAnswerKeySection && preg_match('/^\d{1,4}[.)]\s+.+$/u', $trimmed)) $inAnswerKeySection = false;
            if (!$inAnswerKeySection && preg_match('/^(\d{1,4})[.)]\s+(.+)$/u', $trimmed, $questionMatch)) {
                return "@@QUESTION:" . $questionMatch[1] . "@@\n" . $questionMatch[2];
            }
            return $line;
        }, $markdown) ?? $markdown;
        $converter = new CommonMarkConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $html = (string) $converter->convert($markdown);
        $html = preg_replace('/<\/(p|h[1-6]|li|blockquote|tr)>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/@@QUESTION:(\d+)@@/', "\n@@QUESTION:$1@@\n", $text) ?? $text;
        $text = preg_replace('/@@ANSWER:(\d+):([A-H])@@/i', "\n$1. $2\n", $text) ?? $text;
        return preg_replace('/@@ESSAYANSWER:(\d+)@@/', "\n@@ESSAYANSWER:$1@@\n", $text) ?? $text;
    }

    private function parsePlainText(string $text, string $sourceFormat): array
    {
        $text = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n"], $text);
        $lines = array_map(static fn ($line) => rtrim($line), explode("\n", $text));
        $answerKeyMap = [];
        $essayAnswerKeyMap = [];
        $filteredLines = [];
        $inAnswerKeySection = false;
        $activeEssayKey = null;
        foreach ($lines as $line) {
            $trimmed = trim($line);
            $normalized = preg_replace('/^#{1,6}\s*/', '', $trimmed) ?? $trimmed;
            if (preg_match('/^(?:KUNCI(?:\s+JAWABAN)?|JAWABAN|ANSWER\s+KEY)\s*:?$/iu', $normalized)) {
                $inAnswerKeySection = true;
                $activeEssayKey = null;
                continue;
            }
            if ($inAnswerKeySection) {
                if (preg_match('/^@@ESSAYANSWER:(\d+)@@$/', $trimmed, $essayMarker)) {
                    $activeEssayKey = (int) $essayMarker[1];
                    $essayAnswerKeyMap[$activeEssayKey] = '';
                    continue;
                }
                if (preg_match('/^(\d{1,4})\s*[.):\-]?\s*([A-H])$/iu', $trimmed, $answerMatch)) {
                    $answerKeyMap[(int) $answerMatch[1]] = strtoupper($answerMatch[2]);
                    $activeEssayKey = null;
                    continue;
                }
                if (preg_match('/^(\d{1,4})[.)\-:]\s*(.+)$/u', $trimmed, $essayMatch)) {
                    $essayAnswerKeyMap[(int) $essayMatch[1]] = trim($essayMatch[2]);
                    $activeEssayKey = (int) $essayMatch[1];
                    continue;
                }
                if ($trimmed === '') continue;
                if ($activeEssayKey !== null) {
                    $essayAnswerKeyMap[$activeEssayKey] .= "\n" . $trimmed;
                    continue;
                }
                // Baris lain dalam bagian kunci tidak diimpor sebagai soal baru.
                continue;
            }
            $filteredLines[] = $line;
        }
        $lines = $filteredLines;
        $blocks = [];
        $current = null;
        $lastWasBlank = true;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                $lastWasBlank = true;
                if ($current !== null) $current['lines'][] = '';
                continue;
            }

            $isExplicit = preg_match('/^(?:#{1,6}\s*)?(?:SOAL(?:\s+NOMOR)?|QUESTION(?:\s+NO\.?)?)\s*[:#-]?\s*(\d{1,4})\s*#*$/iu', $line, $m)
                || preg_match('/^@@QUESTION:(\d+)@@$/', $line, $m);
            $isNumbered = preg_match('/^(\d{1,4})[.)]\s+(.+)$/u', $line, $numbered);

            // Bare numbered lines only start a new question at a paragraph boundary.
            // This avoids splitting numbered lists embedded inside a question body.
            $startsQuestion = $isExplicit || ($isNumbered && ($current === null || $lastWasBlank || $this->currentHasOptions($current['lines'])));
            if ($startsQuestion) {
                if ($current !== null) $blocks[] = $current;
                $number = $isExplicit ? (int) $m[1] : (int) $numbered[1];
                $firstLine = $isNumbered && !$isExplicit ? trim($numbered[2]) : '';
                $current = ['number' => $number, 'lines' => $firstLine === '' ? [] : [$firstLine]];
                $lastWasBlank = false;
                continue;
            }

            if ($current === null) {
                // Permit harmless document headings before the first numbered question,
                // but do not silently import arbitrary prose as question content.
                continue;
            }
            $current['lines'][] = $line;
            $lastWasBlank = false;
        }
        if ($current !== null) $blocks[] = $current;

        if (!$blocks) {
            throw new RuntimeException('Batas soal tidak ditemukan. Gunakan nomor seperti "1. Pertanyaan" atau heading "SOAL 1" / "QUESTION 1".');
        }

        $questions = [];
        foreach ($blocks as $block) {
            $contentLines = [];
            $options = [];
            $activeOption = null;
            $correctOption = '';
            $explanationLines = [];
            $referenceLines = [];
            $keywordLines = [];
            $synonymLines = [];
            $rubricLines = [];
            $section = null;

            foreach ($block['lines'] as $line) {
                $line = trim($line);
                if ($line === '') {
                    if ($activeOption !== null && $section === null) $options[$activeOption]['content'] = rtrim($options[$activeOption]['content']) . "\n";
                    elseif ($section === 'reference') $referenceLines[] = '';
                    elseif ($section === 'explanation') $explanationLines[] = '';
                    elseif ($section === null && $contentLines) $contentLines[] = '';
                    continue;
                }

                if (preg_match('/^(?:KUNCI(?:\\s+JAWABAN)?\\s+ESSAY|JAWABAN\\s+REFERENSI|REFERENCE\\s+ANSWER|CONTOH\\s+JAWABAN)\\s*[:：]?\\s*(.*)$/iu', $line, $match)) {
                    $section = 'reference';
                    $activeOption = null;
                    if (trim($match[1]) !== '') $referenceLines[] = trim($match[1]);
                    continue;
                }
                if (preg_match('/^(?:KATA\\s+KUNCI|KEYWORDS?)\\s*[:：]?\\s*(.*)$/iu', $line, $match)) {
                    $section = 'keywords'; $activeOption = null;
                    if (trim($match[1]) !== '') $keywordLines[] = trim($match[1]);
                    continue;
                }
                if (preg_match('/^(?:SINONIM|SYNONYMS?)\\s*[:：]?\\s*(.*)$/iu', $line, $match)) {
                    $section = 'synonyms'; $activeOption = null;
                    if (trim($match[1]) !== '') $synonymLines[] = trim($match[1]);
                    continue;
                }
                if (preg_match('/^(?:RUBRIK|RUBRIC|PEDOMAN\\s+PENILAIAN)\\s*[:：]?\\s*(.*)$/iu', $line, $match)) {
                    $section = 'rubric'; $activeOption = null;
                    if (trim($match[1]) !== '') $rubricLines[] = trim($match[1]);
                    continue;
                }
                if (preg_match('/^(?:PEMBAHASAN|EXPLANATION)\\s*[:：]?\\s*(.*)$/iu', $line, $match)) {
                    $section = 'explanation'; $activeOption = null;
                    if (trim($match[1]) !== '') $explanationLines[] = trim($match[1]);
                    continue;
                }

                if ($section === 'reference') { $referenceLines[] = $line; continue; }
                if ($section === 'keywords') { $keywordLines[] = $line; continue; }
                if ($section === 'synonyms') { $synonymLines[] = $line; continue; }
                if ($section === 'rubric') { $rubricLines[] = $line; continue; }
                if ($section === 'explanation') { $explanationLines[] = $line; continue; }

                if (preg_match('/^(?:KUNCI(?:\\s+JAWABAN)?|JAWABAN|ANSWER(?:\\s+KEY)?)\\s*[:：]\\s*(.*)$/iu', $line, $keyMatch)) {
                    $candidate = trim($keyMatch[1]);
                    if (count($options) >= 2 && preg_match('/^[A-H]$/iu', $candidate)) {
                        $correctOption = strtoupper($candidate);
                    } elseif ($candidate !== '') {
                        $referenceLines[] = $candidate;
                        $section = 'reference';
                    }
                    $activeOption = null;
                    continue;
                }
                if (preg_match('/^([A-H])[.)]\\s*(.*)$/iu', $line, $optionMatch)) {
                    $section = null;
                    $key = strtoupper($optionMatch[1]);
                    $options[] = ['key' => $key, 'content' => trim($optionMatch[2])];
                    $activeOption = array_key_last($options);
                    continue;
                }
                if ($activeOption !== null) {
                    $options[$activeOption]['content'] = trim($options[$activeOption]['content'] . "\n" . $line);
                } else {
                    $contentLines[] = $line;
                }
            }

            $content = trim(implode("\n", $contentLines));
            foreach ($options as &$parsedOption) $parsedOption['content'] = trim($parsedOption['content']);
            unset($parsedOption);
            $keys = array_column($options, 'key');
            $isChoice = count($options) >= 2;
            $issues = [];
            if ($content === '') $issues[] = 'Isi pertanyaan kosong atau tidak terbaca.';
            if ($isChoice && count($keys) !== count(array_unique($keys))) $issues[] = 'Huruf opsi duplikat.';
            if ($isChoice && $keys !== range('A', chr(64 + count($keys)))) $issues[] = 'Urutan opsi tidak berurutan; periksa apakah ada pilihan yang hilang atau tertukar.';
            if (count($options) === 1) $issues[] = 'Hanya satu opsi terdeteksi; periksa apakah pilihan lain gagal terbaca.';
            foreach ($options as $option) {
                if ($option['content'] === '') $issues[] = 'Ada pilihan jawaban yang kosong.';
            }
            if ($correctOption === '' && isset($answerKeyMap[(int) $block['number']])) $correctOption = $answerKeyMap[(int) $block['number']];
            if ($correctOption !== '' && !in_array($correctOption, $keys, true)) {
                $issues[] = 'Kunci jawaban tidak cocok dengan pilihan yang terdeteksi.';
                $correctOption = '';
            }
            if ($isChoice && $correctOption === '') $issues[] = 'Kunci jawaban belum ditemukan; tentukan manual saat preview.';
            $essayConfig = null;
            if (!$isChoice) {
                $essayConfig = $this->buildEssayConfigFromExtracted(
                    trim(implode("\n", $referenceLines)) ?: trim((string) ($essayAnswerKeyMap[(int) $block['number']] ?? '')),
                    $keywordLines,
                    $synonymLines,
                    $rubricLines
                );
                if (empty($essayConfig['reference_answer'])) $issues[] = 'Kunci jawaban essay belum ditemukan; lengkapi pada preview jika ingin koreksi otomatis.';
                if (!empty($essayConfig['rubric_suggested'])) $issues[] = 'Rubrik belum tersedia di dokumen; sistem membuat saran otomatis yang wajib ditinjau pada preview.';
                elseif (empty($essayConfig['rubric'])) $issues[] = 'Rubrik essay belum lengkap; periksa atau lengkapi pada preview.';
                $rubricWeight = array_sum(array_column($essayConfig['rubric'], 'weight'));
                if (!empty($essayConfig['rubric']) && abs($rubricWeight - 100) > 0.001) $issues[] = 'Total bobot rubrik essay harus tepat 100; periksa pada preview.';
            }
            $questions[] = [
                'number' => (int) $block['number'],
                'type' => $isChoice ? 'multiple_choice' : 'essay',
                'content' => $content,
                'options' => $options,
                'correct_option' => $correctOption,
                'explanation' => trim(implode("\n", $explanationLines)),
                'essay_config' => $essayConfig,
                'issues' => array_values(array_unique($issues)),
            ];
        }

        $seen = [];
        foreach ($questions as &$question) {
            if (isset($seen[$question['number']])) $question['issues'][] = 'Nomor soal duplikat.';
            $seen[$question['number']] = true;
        }
        unset($question);

        $numbers = array_column($questions, 'number');
        $expected = range(1, count($numbers));
        $warnings = [
            'Parser membaca teks saja. Gambar, diagram, dan tata letak kompleks tidak dapat dijamin terbaca; cocokkan dengan dokumen asli.',
            'Nomor soal harus diperiksa. Baris bernomor di dalam paragraf tidak dianggap soal baru kecuali berada pada batas paragraf.',
            'Rumus matematika dalam teks dipertahankan, tetapi gambar rumus dan tata letak matematika kompleks perlu dicocokkan dengan sumber.',
        ];
        if ($numbers !== $expected) $warnings[] = 'Nomor soal tidak berurutan mulai dari 1. Periksa urutan dan kemungkinan soal yang terlewat/tergabung.';
        if (in_array($sourceFormat, ['pdf', 'docx'], true)) $warnings[] = 'Tabel, kolom, header/footer, rumus kompleks, dan gambar dari dokumen sumber dapat berubah saat ekstraksi.';

        return [
            'title' => 'Impor ' . now()->format('d-m-Y H:i'),
            'subject' => null,
            'questions' => $questions,
            'warnings' => $warnings,
        ];
    }

    private function buildEssayConfigFromExtracted(string $reference, array $keywordLines, array $synonymLines, array $rubricLines): array
    {
        $keywords = [];
        foreach ($keywordLines as $line) {
            foreach (preg_split('/[,;|]+/u', $line) ?: [] as $keyword) {
                $keyword = trim($keyword);
                if ($keyword !== '') $keywords[] = $keyword;
            }
        }

        $synonyms = [];
        foreach ($synonymLines as $line) {
            if (!str_contains($line, '=')) continue;
            [$canonical, $variants] = array_map('trim', explode('=', $line, 2));
            $values = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/u', $variants) ?: [])));
            if ($canonical !== '' && $values !== []) $synonyms[$canonical] = $values;
        }

        $rubric = [];
        foreach ($rubricLines as $line) {
            $parts = array_map('trim', explode('|', $line, 3));
            if (count($parts) !== 3 || $parts[0] === '' || !is_numeric($parts[1])) continue;
            $criteriaKeywords = array_values(array_filter(array_map('trim', preg_split('/[,;]+/u', $parts[2]) ?: [])));
            $weight = (float) $parts[1];
            if ($weight > 0 && $weight <= 100 && $criteriaKeywords !== []) {
                $rubric[] = ['name' => $parts[0], 'weight' => $weight, 'keywords' => $criteriaKeywords];
            }
        }

        // Buat saran kata kunci deterministik dari jawaban referensi. Ini hanya draft
        // untuk ditinjau, bukan klaim bahwa sistem memahami makna jawaban.
        if ($keywords === [] && $reference !== '') {
            $stopwords = ['yang','dan','atau','di','ke','dari','pada','untuk','dengan','adalah','ialah','merupakan','sebagai','dalam','oleh','agar','karena','pada','sebuah','suatu','the','is','are','of','to','and'];
            preg_match_all('/[\\p{L}\\p{N}]{3,}(?:[,.][\\p{N}]+)*/u', (function_exists('mb_strtolower') ? mb_strtolower($reference, 'UTF-8') : strtolower($reference)), $matches);
            $keywords = array_values(array_unique(array_filter($matches[0] ?? [], fn ($word) => !in_array($word, $stopwords, true))));
        }

        // Jika belum ada rubrik eksplisit, siapkan rubrik satu kriteria dari kata kunci
        // yang ditemukan. Status soal tetap perlu ditinjau pada preview.
        if ($rubric === [] && $keywords !== []) {
            $rubric = [['name' => 'Kesesuaian unsur jawaban (saran otomatis)', 'weight' => 100, 'keywords' => $keywords]];
        }

        $weightTotal = array_sum(array_column($rubric, 'weight'));
        $rubricSuggested = $rubricLines === [] && $rubric !== [];

        return [
            'reference_answer' => $reference,
            'keywords' => array_values(array_unique($keywords)),
            'synonyms' => $synonyms,
            'rubric' => $rubric,
            'rubric_suggested' => $rubricSuggested,
            'needs_review' => $reference === '' || $rubric === [] || $rubricSuggested || abs($weightTotal - 100) > 0.001,
        ];
    }

    private function currentHasOptions(array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match('/^[A-H][.)]\s*/iu', trim($line))) return true;
        }
        return false;
    }

    private function validateCanonical(mixed $data): array
    {
        if (!is_array($data) || !isset($data['title']) || !is_string($data['title']) || trim($data['title']) === '' || strlen($data['title']) > 190 || !isset($data['questions']) || !is_array($data['questions']) || $data['questions'] === [] || !array_is_list($data['questions']) || count($data['questions']) > 500) {
            throw new RuntimeException('JSON harus memiliki title berupa teks dan questions berupa array yang tidak kosong.');
        }

        $seenNumbers = [];
        foreach ($data['questions'] as $index => &$q) {
            if (!is_array($q) || !isset($q['number'], $q['type'], $q['content']) || !is_numeric($q['number']) || (int) $q['number'] < 1 || !is_string($q['content']) || trim($q['content']) === '' || strlen($q['content']) > 30000) {
                throw new RuntimeException('Soal ke-' . ($index + 1) . ' wajib memiliki number positif, type, dan content berupa teks yang tidak kosong.');
            }
            $validatedNumber = filter_var($q['number'], FILTER_VALIDATE_INT);
            if ($validatedNumber === false || $validatedNumber < 1 || $validatedNumber > 2147483647) throw new RuntimeException('Nomor soal harus bilangan bulat positif yang valid.');
            $q['number'] = $validatedNumber;
            $q['issues'] = [];
            if (isset($seenNumbers[$q['number']])) $q['issues'][] = 'Nomor soal duplikat.';
            $seenNumbers[$q['number']] = true;
            $q['options'] = $q['options'] ?? [];
            if (!is_array($q['options']) || !array_is_list($q['options']) || count($q['options']) > 8) throw new RuntimeException('options pada soal ' . $q['number'] . ' harus berupa array berurutan dengan maksimal delapan opsi.');
            if (!is_string($q['type']) || !in_array($q['type'], ['multiple_choice', 'essay'], true)) $q['issues'][] = 'Jenis soal tidak dikenal.';

            $q['correct_option'] = is_string($q['correct_option'] ?? null) ? strtoupper(trim($q['correct_option'])) : '';
            $q['explanation'] = is_string($q['explanation'] ?? null) ? $q['explanation'] : '';
            if (strlen($q['explanation']) > 30000) throw new RuntimeException('Pembahasan pada soal ' . $q['number'] . ' terlalu panjang (maksimal 30.000 karakter).');

            $keys = [];
            foreach ($q['options'] as $option) {
                if (!is_array($option) || !isset($option['key'], $option['content']) || !is_string($option['key']) || !is_string($option['content']) || trim($option['content']) === '' || strlen($option['content']) > 30000) {
                    throw new RuntimeException('Setiap opsi pada soal ' . $q['number'] . ' wajib memiliki key dan content berupa teks yang tidak kosong.');
                }
                $optionKey = strtoupper(trim($option['key']));
                if (!preg_match('/^[A-H]$/', $optionKey)) throw new RuntimeException('Label opsi harus berupa huruf A sampai H.');
                $keys[] = $optionKey;
            }
            if (count($keys) !== count(array_unique($keys))) $q['issues'][] = 'Huruf opsi duplikat.';
            if ($q['type'] === 'multiple_choice' && count($keys) < 2) $q['issues'][] = 'Pilihan ganda minimal memiliki dua opsi.';
            if ($q['type'] === 'multiple_choice' && $q['correct_option'] === '') $q['issues'][] = 'Kunci jawaban belum ditemukan; tentukan manual saat preview.';
            if ($q['type'] === 'multiple_choice' && $keys !== range('A', chr(64 + count($keys)))) $q['issues'][] = 'Urutan opsi tidak berurutan; periksa manual.';

            if ($q['type'] === 'multiple_choice' && $q['correct_option'] !== '' && !in_array($q['correct_option'], $keys, true)) {
                $q['issues'][] = 'Kunci jawaban tidak cocok dengan opsi; pilih ulang saat preview.';
                $q['correct_option'] = '';
            }
            if ($q['type'] === 'essay') {
                $q['correct_option'] = '';
                $config = is_array($q['essay_config'] ?? null) ? $q['essay_config'] : [];
                $reference = $q['reference_answer'] ?? $q['expected_answer'] ?? $config['reference_answer'] ?? '';
                $keywords = $q['keywords'] ?? $config['keywords'] ?? [];
                $synonyms = $q['synonyms'] ?? $config['synonyms'] ?? [];
                $rubric = $q['rubric'] ?? $config['rubric'] ?? [];
                if (!is_string($reference) || strlen($reference) > 10000) throw new RuntimeException('Kunci jawaban essay pada soal ' . $q['number'] . ' harus berupa teks maksimal 10.000 karakter.');
                if (!is_array($keywords) || count($keywords) > 100) throw new RuntimeException('Kata kunci essay pada soal ' . $q['number'] . ' harus berupa array maksimal 100 item.');
                $keywords = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $keywords)));
                if (!is_array($synonyms)) throw new RuntimeException('Sinonim essay pada soal ' . $q['number'] . ' harus berupa objek.');
                if (!is_array($rubric) || count($rubric) > 20) throw new RuntimeException('Rubrik essay pada soal ' . $q['number'] . ' tidak valid.');
                foreach ($rubric as $criterion) {
                    if (!is_array($criterion) || !is_string($criterion['name'] ?? null) || trim($criterion['name']) === '' || !is_numeric($criterion['weight'] ?? null) || (float) $criterion['weight'] <= 0 || (float) $criterion['weight'] > 100 || !is_array($criterion['keywords'] ?? null) || $criterion['keywords'] === []) {
                        throw new RuntimeException('Format kriteria rubrik essay pada soal ' . $q['number'] . ' tidak valid.');
                    }
                    foreach ($criterion['keywords'] as $term) {
                        if (!is_string($term) || trim($term) === '') throw new RuntimeException('Kata kunci rubrik essay pada soal ' . $q['number'] . ' harus berupa teks yang tidak kosong.');
                    }
                }
                foreach ($synonyms as $canonical => $variants) {
                    if (!is_string($canonical) || trim($canonical) === '' || !is_array($variants)) throw new RuntimeException('Format sinonim essay pada soal ' . $q['number'] . ' tidak valid.');
                    foreach ($variants as $variant) {
                        if (!is_string($variant) || trim($variant) === '') throw new RuntimeException('Setiap sinonim essay pada soal ' . $q['number'] . ' harus berupa teks.');
                    }
                }

                $keywordLines = $keywords;
                $synonymLines = [];
                foreach ($synonyms as $canonical => $variants) {
                    if (is_string($canonical) && is_array($variants)) $synonymLines[] = $canonical . '=' . implode(',', $variants);
                }
                $rubricLines = [];
                foreach ($rubric as $criterion) {
                    $rubricLines[] = ($criterion['name'] ?? '') . '|' . ($criterion['weight'] ?? '') . '|' . implode(',', $criterion['keywords'] ?? []);
                }
                $essayConfig = $this->buildEssayConfigFromExtracted($reference, $keywordLines, $synonymLines, $rubricLines);
                $weightTotal = array_sum(array_map(fn ($criterion) => (float) ($criterion['weight'] ?? 0), $essayConfig['rubric']));
                if ($essayConfig['rubric'] !== [] && abs($weightTotal - 100) > 0.001) $q['issues'][] = 'Total bobot rubrik essay harus 100; periksa pada preview.';
                if ($reference === '') $q['issues'][] = 'Kunci jawaban essay belum ditemukan; lengkapi pada preview jika ingin koreksi otomatis.';
                if ($essayConfig['rubric'] === []) $q['issues'][] = 'Rubrik essay belum ditemukan; lengkapi pada preview.';
                $essayConfig['needs_review'] = $reference === '' || $essayConfig['rubric'] === [] || abs($weightTotal - 100) > 0.001 || (bool) $essayConfig['rubric_suggested'] || (bool) ($config['needs_review'] ?? false);
                if (!empty($essayConfig['rubric_suggested'])) $q['issues'][] = 'Rubrik belum tersedia di dokumen; sistem membuat saran otomatis yang wajib ditinjau pada preview.';
                $q['essay_config'] = $essayConfig;
            }
        }
        unset($q);

        $data['subject'] = is_string($data['subject'] ?? null) ? $data['subject'] : null;
        $data['warnings'] = ['JSON lolos validasi struktur. Tetap cocokkan setiap pertanyaan, pilihan, dan kunci dengan dokumen sumber.'];
        return $data;
    }
}
