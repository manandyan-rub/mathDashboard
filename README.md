# RSS to Instagram

A standalone Laravel 13 + Vue 3 (Inertia) app that reads RSS/Atom feeds from any website and turns new articles into Instagram posts. It is based on the cmsfly `cmsfly-rss-reader` and `cmsfly-postable` packages, without the CMS.

**How it works:** a **feed** gets a new item → a **rule** draws the image with a **layout** and writes the caption → the post waits for approval (or publishes automatically) → it is published to an **Instagram account** through the Graph API.

## Features

- **Feeds:** RSS 2.0, RSS 1.0 and Atom. Optional CSS selectors scrape the full article text and main photo from the page; without them the app uses the feed image or the page's `og:image`. Feeds are checked every 10 minutes. The first check only records existing items, so adding a feed doesn't flood Instagram.
- **Layouts:** HTML slide templates in the cmsfly-postable format (`:title`, `:body`, `:brand`, `src=":image"`, `{{image}}`, `{{no-image}}`, `{{body}}`, `{{overlay}}`, `{{no-overlay}}`). Headless Chrome renders them at 468×585 and saves a 1080×1350 JPEG. The 14 sport layouts from cmsfly-playground are included ("Import sport layouts", or `php artisan db:seed --class=SportLayoutSeeder`). Fonts are bundled (Noto Sans and Noto Sans Armenian, mapped to `Google Sans`).
- **Rules:** feed → layout → account, with a caption template (`{title}`, `{summary}`, `{url}`, `{feed}`, `{hashtags}`), hashtags, and auto-publish on or off.
- **Posts:** approve, edit the caption and the text on the image, redraw with another layout, retry failures, and see the Instagram link once published.
- **Accounts:** test the connection, see token expiry, extend tokens (needs the Facebook app ID and secret).

## Requirements

- PHP 8.3+ with GD, Composer, Node 20+
- Google Chrome or Chromium (for drawing images); set `CHROME_PATH` if it isn't on the PATH
- An Instagram **Business or Creator** account linked to a Facebook Page, and a Meta app with `instagram_basic`, `instagram_content_publish` and `pages_show_list`

## Setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed        # creates test@example.com / password and the sport layouts
php artisan storage:link
npm run build
```

Run the app, the queue worker and the scheduler (`composer run dev` starts the server, queue and Vite together):

```bash
php artisan serve
php artisan queue:work
php artisan schedule:work         # in production: cron `* * * * * php artisan schedule:run`
```

Useful commands: `php artisan feeds:fetch [feed-id]` and `php artisan instagram:refresh-tokens`.

## Going live

Instagram downloads each image from its URL, so `APP_URL` must be a public **https** domain (or use a public S3 disk via `INSTAGRAM_IMAGE_DISK`). Publishing from `localhost` fails with an image download error.

Limits: about 100 API posts per account per 24 hours (the app stops at `INSTAGRAM_DAILY_LIMIT` and retries hourly), captions up to 2,200 characters, up to 30 hashtags. Links in captions are not clickable.
