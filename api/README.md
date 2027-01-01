# Portfolio chatbot backend

GitHub Pages only serves static files, so this folder does nothing there. Until it is hosted,
the chat widget runs in "Basic mode" and answers from `data/knowledge.json` in the browser.

## Going live (any PHP 8.1+ host with MySQL)

1. Upload the whole `portfolio/` folder to the PHP host (or only `api/` and `data/`).
2. In `api/`, run `composer install --no-dev`.
3. Create a MySQL database and import `api/schema.sql`.
4. Copy `api/config.sample.php` to `api/config.php` and fill in:
   - `app.secret`: a long random string
   - `app.allowed_origins`: the site address, e.g. `https://grim33706-eng.github.io`
   - `db`: database host, name, user, password
   - `ai.api_key`: your Anthropic API key
   - `mail`: SMTP settings (a Gmail app password works)
5. Open `https://YOUR-HOST/api/health.php`. It should show `"database":true,"ai":true`.
6. If the page stays on GitHub Pages, edit `index.html` near the end:
   `window.PORTFOLIO_CHAT = { apiBase: 'https://YOUR-HOST/api/', ... }`

`config.php` and `vendor/` are in `.gitignore`. Never commit them.

## What to update yourself

- Project time ranges: `data/knowledge.json` → `estimation.categories`
- Skill levels: `data-level` on each skill card in `index.html` (1–4, empty hides the bar)
- Demo and repo links: `PROJECT_LINKS` in `index.html`
