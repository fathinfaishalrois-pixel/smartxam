# PDF to import-ready JSON guide — English

This workflow uses an external AI chat tool for conversion. AI Smart Exam itself does not require an AI API for this process.

## Quick workflow

1. Upload the PDF to an AI chat tool that can read documents.
2. Copy the prompt below.
3. Ask the AI to inspect every page, not just an excerpt.
4. Review the extraction report and flagged questions.
5. Save the JSON as a `.json` file.
6. Upload it through AI Smart Exam's import page, review the preview, and save.

## Copy-ready prompt

```text
Task: convert the uploaded question document into JSON compatible with AI Smart Exam.

REQUIRED RULES:
1. Read every page of the document first.
2. Extract every question in its original order and numbering.
3. Separate question text from answer options A through H.
4. Identify the question type: multiple_choice or essay.
5. Include an answer key only if it is actually present in the document.
6. Include explanations only when provided by the document.
7. For essays, extract reference answers, keywords, synonyms, and rubrics only when available.
8. Do not invent questions, options, answer keys, reference answers, explanations, or rubric content.
9. If any part is unreadable, truncated, ambiguous, or conflicting, preserve what can be read and flag the question number for review.
10. Preserve equations, symbols, units, terminology, language, and original meaning as far as readable.
11. Do not silently omit questions because their formatting is inconsistent.
12. Do not put Markdown or comments inside the JSON.

FORMAT:
{
  "title": "Question set title",
  "subject": null,
  "questions": [
    {
      "number": 1,
      "type": "multiple_choice",
      "content": "Question text",
      "options": [
        {"key": "A", "content": "Option A"},
        {"key": "B", "content": "Option B"}
      ],
      "correct_option": "B",
      "explanation": ""
    },
    {
      "number": 2,
      "type": "essay",
      "content": "Essay question text",
      "explanation": ""
    }
  ]
}

Match the actual format accepted by QuestionImportService in the AI Smart Exam repository. Do not invent additional fields. Include essay grading configuration only when it follows the parser's accepted schema.

BEFORE PROVIDING THE FILE:
- Validate that the JSON parses.
- Ensure every question has a unique number, type, and content.
- Ensure each multiple-choice question has at least two options.
- Ensure correct_option matches an option key, or is null/empty when no key is present.
- Ensure all detected questions are included.
- Provide a separate report with total questions, multiple-choice count, essay count, found answer keys, and question numbers requiring review.
- Create a downloadable .json file.
```

## Human review is still required

- Compare the number of questions in the PDF and JSON.
- Check options that may have been truncated or wrapped onto another line.
- Check answer-key tables at the end of the document.
- Do not use an AI guess as an official answer key without verification.
- Scanned/image-only PDFs require OCR support from the AI chat tool. OCR output must still be checked.
- Review tables, diagrams, images, and mathematical equations against the original document.

## Import into AI Smart Exam

1. Sign in to AI Smart Exam.
2. Open the question import page.
3. Select the converted JSON file.
4. Review every question and answer key in the preview.
5. Fix incorrect or incomplete content.
6. Save the question set.
