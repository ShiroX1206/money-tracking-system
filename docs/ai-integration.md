# AI Integration Notes

The app calls `POST https://api.openai.com/v1/responses` from PHP using cURL.
The API key is read from `OPENAI_API_KEY`, which can be set in the optional
gitignored `.env` file at the project root or in the server environment (real
environment variables take precedence over `.env`).
The model is configurable using `OPENAI_MODEL` (default `gpt-4o-mini`).
`OPENAI_BASE_URL` optionally points at an OpenAI-compatible router (for example
`http://localhost:3001/v1` for FreeLLMAPI, with `OPENAI_MODEL=auto`); the default
is `https://api.openai.com/v1`. Set `OPENAI_API_STYLE=chat` for providers that
only expose `/chat/completions` (for example Google AI Studio with the base URL
`https://generativelanguage.googleapis.com/v1beta/openai`); the default
`responses` uses `/responses`.

- AI assistant: receives the user's current-month aggregate summary and the question.
- Generative report: receives the selected month's aggregate totals and expense categories.
- AI does not query the database directly and cannot modify records.
- The application calculates the numeric totals; the model writes the explanatory narrative.
- AI output must be checked and is not financial advice.

Official references:
- https://developers.openai.com/api/docs/quickstart
- https://developers.openai.com/api/reference/resources/responses/methods/create
- https://developers.openai.com/api/reference/overview
