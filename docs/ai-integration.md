# AI Integration Notes

The app calls `POST https://api.openai.com/v1/responses` from PHP using cURL.
The API key is read only from the server environment variable `OPENAI_API_KEY`.
The model is configurable using `OPENAI_MODEL`.

- AI assistant: receives the user's current-month aggregate summary and the question.
- Generative report: receives the selected month's aggregate totals and expense categories.
- AI does not query the database directly and cannot modify records.
- The application calculates the numeric totals; the model writes the explanatory narrative.
- AI output must be checked and is not financial advice.

Official references:
- https://developers.openai.com/api/docs/quickstart
- https://developers.openai.com/api/reference/resources/responses/methods/create
- https://developers.openai.com/api/reference/overview
