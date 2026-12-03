# AI Lesson Planner

Teachers and the principal can open **AI Lesson Planner** from the sidebar, or visit `/ai-lesson-planner` after signing in. Other roles are denied access. Teacher password-change requirements still apply.

The module supports single lessons, project-based learning, custom text/image input, quizzes, copy, Word-compatible document export, and PDF export. It uses its own compiled stylesheet and does not change existing data or require migrations or new packages.

## Configuration

Set `GEMINI_API_KEY` in the deployment's `.env` and optionally set `GEMINI_MODEL` (default `gemini-2.5-flash`) to a model available to that key. Keep the key on the server. Run `php artisan config:clear` and `php artisan route:clear` when deploying, or rebuild your deployment caches normally.

Generation requires outbound HTTPS to Google's Gemini service. PDF export loads html2canvas and jsPDF from jsDelivr and therefore requires browser internet access. Uploaded reference content is sent to Gemini when generating a custom plan.

The last 12 plans are stored only in this browser, under a separate key for each signed-in account. This is convenience history, not a server-side archive or shared principal review library. People with access to the browser profile can inspect browser storage.

## Verification

Run `php artisan test --filter=LessonPlannerTest` with the local PHP runtime. These tests use a separate in-memory SQLite database and mocked Gemini responses. With a configured key, manually verify single/PBL/custom generation, Urdu output, quizzes, history, copy and Word/PDF downloads in the browser.
