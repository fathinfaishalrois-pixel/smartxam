# AI Smart Exam

**A Laravel-based personal question bank and exam practice application.**

[Bahasa Indonesia](README.md) · [Installation guide](docs/en/INSTALLATION.md) · [PDF to JSON](docs/en/PDF-TO-JSON.md) · [Import format](docs/IMPORT_FORMAT_SUPPORT.md)

AI Smart Exam helps users manage question sets, take practice exams, review results, and grade multiple-choice and essay answers. It is designed for personal use and runs in a local Laravel environment.

> Status: open-source project. Read [Limitations and notes](#limitations-and-notes) before relying on automated grading.

## Features

- Personal question bank and question sets.
- Question import from JSON, text-based PDF, DOCX, TXT, and Markdown (subject to local extensions/tools).
- Preview and review questions before saving.
- Multiple-choice questions with A–H options and answer keys.
- Essay questions with reference answers, keywords, synonyms, and rubric configuration.
- Automatic multiple-choice grading.
- Local rule-based hybrid essay grading with manual review when needed.
- Timed practice sessions and result pages.
- Light and dark themes.

## Requirements

- PHP **8.3 or later**.
- Composer 2.
- SQLite and PHP `pdo_sqlite` extension.
- Common Laravel PHP extensions: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `session`, `tokenizer`, and `xml` (`pcntl` is optional on Windows).
- PHP `zip` extension for DOCX reading.
- Node.js and npm to build frontend assets (use compatible Node.js 22 LTS for Vite 8).
- For PDF text extraction, install Poppler (`pdftotext`) and add it to `PATH`, or provide `smalot/pdfparser` through Composer.

## Quick start

See [docs/en/INSTALLATION.md](docs/en/INSTALLATION.md) for Windows/Laragon, Linux, and macOS instructions.

```bash
git clone https://github.com/fathinfaishalrois-pixel/smartxam.git
cd smartxam
composer install
```

Copy `.env.example` to `.env`, then create an empty SQLite database at `database/database.sqlite`. Run:

```bash
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan optimize:clear
php artisan serve
```

Open `http://127.0.0.1:8000`, create a local account, and sign in. The clone command above already points to the official `fathinfaishalrois-pixel/smartxam` repository.

## Convert PDF questions into an import-ready file

AI Smart Exam does not call an external AI service to convert documents. Use an AI chat tool that can read PDFs as a separate preparation step:

1. Upload the PDF to your AI chat tool.
2. Use the prompt in [PDF to JSON guide](docs/en/PDF-TO-JSON.md).
3. Ask it to extract every question, A–H options, answer keys, and explanations that are actually present.
4. Review unreadable questions, missing numbers, and conflicting answer keys.
5. Save the result as a valid `.json` file.
6. In AI Smart Exam, open the import page, upload the JSON, review the preview, and save the question set.

**Do not treat an AI guess as an official answer key.** If the PDF does not contain an answer key, leave it empty or label any proposed answer for human verification. Image-only/scanned PDFs require OCR in an external AI tool; the application's local parser does not provide OCR.

## Import format

The canonical format must match the `QuestionImportService` implementation in this repository. A short example:

```json
{
  "title": "Biology Practice",
  "subject": "Biology",
  "questions": [
    {
      "number": 1,
      "type": "multiple_choice",
      "content": "What is the main function of the heart?",
      "options": [
        {"key": "A", "content": "Digest food"},
        {"key": "B", "content": "Pump blood"},
        {"key": "C", "content": "Produce oxygen"},
        {"key": "D", "content": "Filter food"}
      ],
      "correct_option": "B",
      "explanation": "The heart pumps blood throughout the body."
    },
    {
      "number": 2,
      "type": "essay",
      "content": "Explain the main function of the heart.",
      "explanation": ""
    }
  ]
}
```

Essay grading configuration such as reference answers, keywords, synonyms, and rubrics may be included according to the parser's accepted schema. See [docs/IMPORT_FORMAT_SUPPORT.md](docs/IMPORT_FORMAT_SUPPORT.md) and `app/Services/Import/QuestionImportService.php`. Do not add fields based on unrelated examples without checking the application's actual validation.

## Limitations and notes

- Hybrid essay grading is rule-based matching (text normalization, keywords/synonyms, and rubrics), not human-level or LLM-equivalent semantic understanding.
- Automated results may require manual review. Use clear rubrics and test varied answers.
- Extraction accuracy depends on the source PDF/DOCX/TXT/Markdown layout and quality.
- Scanned/image-only PDFs are not OCR-processed by the application.
- Equations, tables, diagrams, and images may require manual review.
- This is a personal practice application; do not upload sensitive data or materials you do not have rights to use.

## Tests

```bash
php artisan test
```

Tests require the appropriate PHP extensions and SQLite database support. If tests fail because an extension is missing, enable the required extension and run them again.

## Security and privacy

Do not commit `.env`, application keys, local databases, user uploads, logs, sessions, caches, or credentials. The repository `.gitignore` excludes common local files, but review `git status` before every push.

For vulnerabilities, avoid publishing exploit details. Report them responsibly through GitHub Security Advisories or contact the maintainer.

## Contributing

Issues and pull requests are welcome. For major changes, open an issue first to discuss scope and compatibility. Never include personal data, local databases, or secrets in contributions.

## License

Released under the [MIT License](LICENSE).
