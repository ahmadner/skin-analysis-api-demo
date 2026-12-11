# Skin Analysis REST API (demo)

**Live demo:** [https://skinapi.ahmadner.top/](https://skinapi.ahmadner.top/)

Demo of the backend I built for a mobile skin-analysis app: a bilingual (Arabic/English) REST API that turns a face photo into structured skin insights. The production version used Laravel 10 with Passport, Socialite and the OpenAI API; this demo swaps the AI call for a local GD colour-statistics engine so it runs free.

![Skin Analysis REST API (demo) screenshot](docs/skinapi.png)

## Features

- `POST /api/v1/auth/register|login|logout`, `GET /api/v1/me`
- `POST /api/v1/analyses` (multipart `image`) and `GET /api/v1/analyses[/{id}]`
- Bearer tokens stored only as SHA-256 hashes; passwords with `password_hash`
- Laravel-style validation errors (422), IP rate limit (429 + Retry-After)
- Responses localised by `Accept-Language` or `?lang=ar|en`
- Photos are analysed in memory and never written to disk
- Interactive console in the browser plus curl examples (demo user `demo@example.com` / `demo1234`)

## Tech stack

PHP 8, SQLite, GD, REST, Bearer tokens. No framework and no build step, so it runs on plain shared hosting.

## Run it locally

Requires PHP 8.1+ with the `pdo_sqlite` extension and `gd`.

```bash
git clone https://github.com/ahmadner/skin-analysis-api-demo.git
cd skin-analysis-api-demo
php -S localhost:8000
# open http://localhost:8000
```

The SQLite database is created and seeded automatically on the first request. In production it lives outside the web root (`~/demo-data/`) and is rebuilt every 24 hours, so visitors can click around freely.

The built-in PHP server ignores `.htaccess`, so locally call `api.php?route=auth/login` instead of `/api/v1/auth/login`.

## About the data

Everything shown (names, people, numbers, books, bookings) is fictional seed data. No real client data is included.

## Author

Built by **Ahmad Nueirat**, Full Stack Developer & DevOps Engineer.
[Portfolio](https://ahmadner.github.io/) · [Services](https://services.ahmadner.top/) · [LinkedIn](https://www.linkedin.com/in/ahmadner/) · [Upwork](https://www.upwork.com/freelancers/~01c0e5e3dfc3cd498b)

Need your app deployed, Dockerized or wired into CI/CD? See the [fixed-price packages](https://services.ahmadner.top/#packages).

## License

MIT
