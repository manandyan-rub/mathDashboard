# ArmSport — RSS to Instagram & TikTok

**ArmSport turns news into social posts.** It watches the RSS feeds of any websites you choose, and every new article becomes a branded Instagram or TikTok post: the image (or a whole carousel), the caption and the hashtags are made for you. Posts can go out automatically or wait in a queue for one click of approval.

It can also take any video link (YouTube, TikTok, Instagram, X, Vimeo…), download it, make it vertical and post it as an **Instagram Reel** or a **TikTok video**.

Built with **Laravel 13**, **Vue 3 + Inertia**, Tailwind CSS, headless **Chrome** (for drawing images), **yt-dlp + ffmpeg** (for videos) and the **OpenAI API** (optional, for AI-designed posts). It is a standalone version of the `cmsfly-rss-reader` and `cmsfly-postable` packages from cmsfly, without the CMS around them; its slide layouts use the same template format.

---

## Contents

1. [What it does](#what-it-does)
2. [How it works](#how-it-works)
3. [A tour of the app](#a-tour-of-the-app)
4. [Requirements](#requirements)
5. [Installation](#installation)
6. [Running it](#running-it)
7. [Making it reachable from the internet](#making-it-reachable-from-the-internet)
8. [Connecting Instagram](#connecting-instagram)
9. [Connecting TikTok](#connecting-tiktok)
   - [Facebook, Threads, Telegram, Bluesky and X](#facebook-threads-telegram-bluesky-and-x)
10. [Turning on AI](#turning-on-ai)
11. [Your first automatic post, step by step](#your-first-automatic-post-step-by-step)
12. [Layouts: designing the post images](#layouts-designing-the-post-images)
13. [Custom video posts (Reels and TikTok videos)](#custom-video-posts-reels-and-tiktok-videos)
14. [Settings reference (`.env`)](#settings-reference-env)
15. [Commands and background jobs](#commands-and-background-jobs)
16. [Project structure](#project-structure)
17. [Limits to know about](#limits-to-know-about)
18. [Troubleshooting](#troubleshooting)
19. [Security and responsible use](#security-and-responsible-use)

---

## What it does

| | |
|---|---|
| **Telegram channels** | Any public Telegram channel works as a source (paste `@name`, a `t.me` link or a Telegram Web link). Posts come in with their text and all their photos; posts with a video can become a Reel or TikTok video. No bot or API key needed. |
| **Reads any feed** | RSS 2.0, RSS 1.0 and Atom. Optional CSS selectors pull the full article text and main photo from the article page when a feed only has a short summary. Feeds are checked every 10 minutes. |
| **Finds the best photo** | Feeds often carry tiny thumbnails (BBC: 240 px). The app opens the article page and uses its large share image (`og:image`), and upgrades known thumbnail URLs (BBC, WordPress) to the full-size, unbranded version. |
| **Draws the images** | HTML/CSS slide templates are rendered by headless Chrome into crisp 1080×1350 JPEGs on the server — no browser tab needs to be open. 14 sport layouts are included. Armenian and Latin text render correctly (fonts are bundled). |
| **Single photo or carousel** | A post is a list of 1–10 slides. Each slide has its own layout, title, text and photo. You can edit, reorder, add and remove slides, and redraw with any layout. |
| **AI design (optional)** | OpenAI reads the article and decides: one photo or a carousel, which layout fits each slide, what each slide says, and the caption and hashtags — in the article's language. |
| **Rules** | "New article from *this feed* → draw with *this layout* (or let AI design it) → post to *this account*", with a caption template and hashtags, and automatic publishing or approval first. |
| **Approval queue** | Every post can be reviewed, edited and published by hand; failed posts show why and can be retried. |
| **Instagram** | Official Graph API: single photos, carousels and Reels. Token checks and 60-day token extension. Optional delete from Instagram. |
| **TikTok** | Official Content Posting API: photo posts (single or carousel) and videos. Sign-in with TikTok, automatic token refresh, privacy settings. |
| **Custom video posts** | Paste a video link → downloaded with yt-dlp → converted with ffmpeg to vertical 1080×1920 → posted as a Reel and/or TikTok video → the file is deleted afterwards. |
| **Safe by default** | Never posts the same article twice to an account, respects a daily limit per account, encrypts access tokens, and the first check of a new feed never floods your account with old articles. |

---

## How it works

```mermaid
flowchart LR
    A[RSS / Atom feed<br/>or Telegram channel] -->|every 10 min| B[Feed items]
    B --> C{Rule for this feed?}
    C -->|layout| D[Slides]
    C -->|AI on| E[OpenAI designs<br/>single or carousel] --> D
    D -->|headless Chrome| F[1080×1350 JPEGs]
    F --> G{Auto-publish?}
    G -->|no| H[Post Queue<br/>edit · approve]
    G -->|yes| I[Publish job]
    H -->|Publish| I
    I --> J[Instagram<br/>photo · carousel]
    I --> K[TikTok<br/>photo post]

    V[Video link] -->|yt-dlp + ffmpeg| W[Vertical MP4] --> H2[Post Queue] --> I2[Publish job]
    I2 --> R[Instagram Reel]
    I2 --> T[TikTok video]
    I2 -->|after posting| X[Delete video file]
```

**Important:** Instagram and TikTok don't receive the files from the app — they **download** each image and video from its URL. So the app must be reachable from the internet over **https** (a real domain, or a tunnel like ngrok while developing). See [Making it reachable from the internet](#making-it-reachable-from-the-internet).

---

## A tour of the app

After signing in you get a sidebar with these pages:

- **Overview** — numbers that matter: posts waiting for approval, published in the last 30 days, new articles in the last 24 hours, failed posts. Your feeds (items, new today, active rules, last check or error), your accounts (with a warning when a login is about to expire), and the posts waiting for approval.
- **Post Queue** — every post as a card that shows the image exactly as it will be posted. Carousels have arrows and dots; videos play right on the card. Filters: *Needs approval · Queued · Published · Failed · All*. Per post:
  - **Publish** / **Retry**
  - **Open studio** — the full-page **Post Studio** (see below). For videos: **Edit** changes the caption.
  - **Layout · change** — redraw every slide with another layout.
  - **Ask AI** — let OpenAI redesign the post (single or carousel).
  - **Delete** — with an option to also delete it from Instagram.
  - **View on Instagram / TikTok** once published.
- **Post Studio** — the editor for photo and carousel posts, in the spirit of cmsfly-postable:
  - a **filmstrip** of slides: drag to reorder, duplicate, delete, **Add** (up to 10);
  - a **large live slide**: click the **title**, the **second text** or the **brand** to edit them right on the slide; click the **photo** to pick another (article photos, upload, or a web address); **drag** the photo to move it;
  - a **toolbar** per slide: Photo, B&W, show/hide Title and Text, title and text size, photo zoom, reset;
  - a **layout gallery** that draws every layout with *this slide's* content, so you choose by seeing the result;
  - the **caption** with hashtag chips and the source article for reference;
  - a live **phone preview** for Instagram or TikTok;
  - **Generate with AI**, **Save**, **Save & publish**. Unsaved changes are flagged and you're warned before leaving.
  Everything you see is drawn by the same engine (`resources/js/lib/slide-engine.js`) that headless Chrome uses for the final image, so the posted image matches the studio exactly.
- **Custom Post** — paste a video link, pick accounts, write the caption → Reel and/or TikTok video.
- **Feed Items** — everything read from your feeds, searchable and filterable. The **⋯** menu on each item offers **Create with AI** (AI decides photo or carousel) and **Create post** (one photo with the rule's layout), for each account that has a rule for that feed.
- **RSS Feeds** — add RSS/Atom feeds or Telegram channels, **Test feed** (shows the first items exactly as the app reads them, with the photos it found), set CSS selectors, **Check now**.
- **Rules** — connect a feed to an account and a layout; caption template, hashtags, "Let AI design each post", "Publish automatically".
- **Layouts** — gallery of slide templates with previews; design them in the visual editor (drag, resize, snap, layers) or edit the HTML with a live preview; duplicate; import the sport layouts.
- **Accounts** — Instagram and TikTok accounts: test the connection, extend/refresh logins, set the brand name shown on images, TikTok privacy settings, and the TikTok setup checklist.

The app's name comes from `APP_NAME` in `.env` (default "ArmSport").

---

## Requirements

| What | Why | Check |
|---|---|---|
| **PHP 8.3+** with `gd`, `mbstring`, `dom`, `simplexml`, `pdo_sqlite` or `pdo_mysql` | the app | `php -v`, `php -m` |
| **Composer 2** | PHP packages | `composer -V` |
| **Node.js 20+** and npm | building the frontend | `node -v` |
| **Google Chrome or Chromium** | drawing post images from the HTML layouts | `google-chrome --version` |
| **yt-dlp** | downloading videos for custom video posts | `yt-dlp --version` |
| **ffmpeg** (with `ffprobe`, and an H.264 encoder: `libx264` or `libopenh264`) | converting videos | `ffmpeg -version` |
| A **database** | SQLite (default, zero setup) or MySQL/MariaDB/PostgreSQL | |
| A **public https address** | Instagram and TikTok download the media from it | a domain, or ngrok / Cloudflare Tunnel |

yt-dlp and ffmpeg are only needed for custom video posts; Chrome is needed for every image post.

Accounts you will need on the outside:

- **Instagram**: a **Business or Creator** Instagram account linked to a **Facebook Page**, and a Meta developer app.
- **TikTok** (optional): a TikTok developer app with Login Kit and the Content Posting API.
- **OpenAI** (optional): an API key.

---

## Installation

```bash
git clone git@github.com:manandyan-rub/mathDashboard.git armsport
cd armsport
git checkout rss-to-instagram

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Choose a database in `.env`. SQLite needs nothing more:

```env
DB_CONNECTION=sqlite
```

or MySQL:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=armsport
DB_USERNAME=root
DB_PASSWORD=secret
```

Then create the tables, a first user and the sport layouts, link the public storage folder and build the frontend:

```bash
php artisan migrate --seed
php artisan storage:link
npm run build
```

`--seed` creates the user **test@example.com** with the password **password** and imports the 14 sport layouts. Change that password (Profile page) or register your own user and delete it before going live.

---

## Running it

The app needs **three processes** (four while developing the frontend):

```bash
php artisan serve --port=8000      # the web app
php artisan queue:work             # publishes posts, draws thumbnails, downloads videos
php artisan schedule:work          # checks feeds every 10 minutes, refreshes tokens daily
npm run dev                        # only while editing the Vue/CSS code
```

In production, run `queue:work` under a process manager (Supervisor, systemd) and add one cron entry instead of `schedule:work`:

```cron
* * * * * cd /path/to/armsport && php artisan schedule:run >> /dev/null 2>&1
```

> **Restart `queue:work` after every code or `.env` change.** A running worker keeps the old code and settings in memory.

Laravel's own dev runner (`composer run dev`) can also start the development processes for you.

---

## Making it reachable from the internet

Instagram and TikTok download every image and video from its public URL, which is built from `APP_URL`. While developing on your own computer, use a tunnel:

```bash
ngrok http 8000
```

Put the https address ngrok prints into `.env` and restart the server and the queue worker:

```env
APP_URL=https://your-name.ngrok-free.dev
```

Good to know:

- Free ngrok accounts get one fixed address, so you usually set this once.
- ngrok's free plan shows browsers a warning page. The app avoids this by showing its own images through relative links, so you can keep using `http://127.0.0.1:8000` to work in the app; Instagram and TikTok download through the ngrok address.
- A Cloudflare quick tunnel works too: `cloudflared tunnel --url http://127.0.0.1:8000` (its address changes every time).
- In production, use your real domain, or store media on a public S3-compatible bucket with `INSTAGRAM_IMAGE_DISK`.

---

## Connecting Instagram

1. Switch the Instagram account to **Business** or **Creator** (Instagram app → Settings → Account type) and link it to a **Facebook Page**.
2. Create an app at **developers.facebook.com** and add the Instagram Graph API.
3. In the **Graph API Explorer**, generate a user token with the permissions `instagram_basic`, `instagram_content_publish` and `pages_show_list`.
4. Find the Instagram account ID: query `me/accounts?fields=instagram_business_account` in the Explorer. The number under `instagram_business_account.id` (like `17841400000000000`) is what you need — not the @username.
5. In the app: **Accounts → Add Instagram**, paste the ID and the token, save. The app checks them right away and shows the @username when they work.

Explorer tokens last about an hour. To get a 60-day token, put your app's ID and secret in `.env` and press **Extend token** (the daily scheduled job also extends tokens that are close to expiring):

```env
FACEBOOK_APP_ID=...
FACEBOOK_APP_SECRET=...
```

---

## Connecting TikTok

TikTok has no "paste a token" option; accounts connect through TikTok's own sign-in page.

1. Create an app at **developers.tiktok.com**. Add **Login Kit** and the **Content Posting API**, and turn on **Direct Post**.
2. Request the scopes `user.info.basic` and `video.publish`.
3. Add the **redirect URI**: `{APP_URL}/accounts/tiktok/callback` (the Accounts page shows your exact one).
4. Under **URL properties** (and **Verify domains** in the Content Posting API product), verify the site root `{APP_URL}/` as a URL prefix. TikTok only pulls photos and videos from verified URLs, and the Terms (`{APP_URL}/terms`) and Privacy (`{APP_URL}/privacy`) URLs must be verified too. TikTok gives you a small verification file — put it in `public/`.
5. Put the app keys in `.env` and restart the server and queue worker:
   ```env
   TIKTOK_CLIENT_KEY=...
   TIKTOK_CLIENT_SECRET=...
   ```
6. In the app: **Accounts → Connect TikTok**, sign in and allow access. You land on the account's settings: choose **who can see the posts** (only the options TikTok allows for that account), automatic music for photo posts, and comments.

TikTok's rules that the app can't change:

- **Until TikTok audits and approves your app, posts can only be private ("Only me")**, and only the app's test users can connect.
- TikTok doesn't let apps delete posts — delete them in the TikTok app.
- The sign-in renews itself every day and lasts a year; use **Reconnect TikTok** if it stops working.

How posts map to TikTok: image posts become **photo posts** (the same slides, as a swipeable carousel when there are several; the first slide's title is the TikTok title, max 90 characters; the caption is the description). Video posts become **TikTok videos** (the caption is the TikTok caption, max 2,200 characters).

---

### Facebook, Threads, Telegram, Bluesky and X

*Accounts → Add an account* lists every network. Each account gets its own rules, like Instagram: one feed → one account. The same slides are posted everywhere, fitted to what each network allows:

| Network | How you connect | Photo posts | Video posts | Text | Needs a public address |
|---|---|---|---|---|---|
| **Facebook Page** | Page ID + Page access token (`pages_manage_posts`) | All slides in one post | Page video | Full caption | Yes |
| **Threads** | Long-lived token from your Meta app's Threads use case | Carousel, up to 20 | Yes | 500 characters, 1 hashtag | Yes |
| **Telegram** | Bot token from @BotFather + channel @name or ID; the bot must be a channel admin | Album, up to 10 | Yes (up to 50 MB) | 1024 characters | No |
| **Bluesky** | Handle + app password | First 4 slides | Not yet | 300 characters | No |
| **X** | “X” button (OAuth 2.0); set `X_CLIENT_ID` / `X_CLIENT_SECRET` | First 4 slides | Yes | 280 characters | No |

- **Shortening:** captions that are too long are cut at a word boundary with “…”, and hashtags that don't fit are dropped. The post then shows a yellow note that says what was changed.
- **X costs money:** X bills your developer account for every post (pay-per-use credits), and a post with a link costs much more. Links are left out of X posts by default; turn that off on the account if you want them.
- **Tokens:** Threads tokens last 60 days. The daily `instagram:refresh-tokens` job extends them, and so does *Extend token*. X renews its login when it posts. Telegram bot tokens and Bluesky app passwords don't expire.
- **Deleting:** posts can be deleted from every network except TikTok (*Delete → Also delete it from …*).

## Turning on AI

```env
OPENAI_API_KEY=sk-...
OPENAI_MODEL=gpt-4.1-mini
```

Restart the server and the queue worker. You can use any OpenAI chat model that supports structured outputs (JSON schema); `gpt-4.1-mini` is only the default.

Where AI shows up:

- **Feed Items → ⋯ → Create with AI** — make a post from any article.
- **Post Queue → Ask AI** — redesign an existing post.
- **Rules → "Let AI design each post"** — every new article from that feed is designed by AI automatically. If AI fails, the rule's normal layout is used and the post waits for approval, with the reason shown.

What the AI gets: the article title, summary and text (up to about 9,000 characters), the photos found in the article, the account's brand name, and **all your active layouts with their "When to use it" descriptions**. Good layout descriptions are what make the AI choose well — the sport layouts say things like "Use only for the first carousel slide" or "Put only the score in the title".

What the AI decides (as strict JSON, checked by the app before use):

- **single** (one main fact) or **carousel** (2–10 slides: several facts, numbers, quotes or steps);
- the layout of each slide, its title (short) and body text, and which photo it uses;
- a caption (placed where `{summary}` is in the rule's caption template) and 3–8 hashtags (added to the rule's own).

It writes in the feed's language (Armenian, English or Russian; anything else: the article's language) and is told to use only facts from the article. Unknown layouts, missing photos and over-long texts are corrected automatically. Always skim AI posts before publishing them.

### Written for Instagram's originality rules

Since April 2026 Instagram stops recommending accounts whose posts are mostly reposts — photos and carousels included — judged over a rolling 30 days. Followers still see them, but Explore and suggestions don't. So the AI is told to make each post the account's own work:

- **Its own words and headline.** No sentence is copied from a source (quotes excepted). The AI also writes its own **headline**, which replaces `{title}` in the caption.
- **An angle.** Every post has to add something beyond the source: a "why it matters" slide, numbers put in perspective, context, or a closing question. The AI states the angle in one sentence; it is saved on the post and shown when you hover the **AI** badge in the Post Queue.
- **Few publisher photos.** Photos are optional per slide, and the **cover is text-only** by default (the layout's `{{no-image}}` version), because a publisher's photo on the cover is the easiest duplicate for Instagram to detect. Set `AI_COVER_PHOTO=true` to allow one.

### Combining sources on the same story

Rule option **"Combine sources on the same story"** (needs AI):

1. Every new article, from **every** feed, is turned into an embedding (OpenAI `text-embedding-3-small`, works across Armenian, Russian and English) and joins the **story** of the most similar article from the last 18 hours — or starts a new story.
2. The rule doesn't post right away. After **45 minutes** (time for other outlets to report the same event) the scheduler makes **one post per story**: the rule's own article is the main source, plus up to 4 articles from other feeds.
3. The AI combines them: what the sources agree on, what only one of them reports ("according to …"), and where they differ.

Each story is posted once per account, even if several rules see it. Feeds without rules still count as sources, so you can add feeds just for that. Videos (Telegram) still become Reels right away. Tune it with the `STORY_*` settings; raise `STORY_MATCH_THRESHOLD` if unrelated news gets grouped. An embedding costs a tiny fraction of a cent per article.

---

## Your first automatic post, step by step

1. **Accounts** → connect Instagram (and/or TikTok).
2. **Layouts** → *Import sport layouts* (or design your own).
3. **RSS Feeds** → *Add feed*: name, feed URL, language. Press **Test feed** to see the first items and photos. Save, then **Check now**.
   The first check only records the articles that are already in the feed — it never posts them. Only articles published **after** that become posts.
4. **Rules** → *New rule*: this feed → this layout → this account. Write the caption template, add hashtags, decide on **AI** and **Publish automatically**.
5. Wait for the next article (feeds are checked every 10 minutes), or make one right away from **Feed Items → ⋯**.
6. **Post Queue** → look at the post, edit if needed, press **Publish**. The card shows *Queued → Publishing… → Published* and a link to the post.

### Caption templates

Placeholders you can use in a rule's caption template:

| Placeholder | Becomes |
|---|---|
| `{title}` | article title |
| `{summary}` | article summary — or the AI-written caption when AI is used |
| `{url}` | article link (Instagram doesn't make links in captions clickable) |
| `{feed}` | the feed's name |
| `{hashtags}` | the rule's hashtags (+ AI hashtags), up to 30, each with `#` |

Default: `{title}` / `{summary}` / `{hashtags}`, each on its own paragraph (add `{url}` yourself if you want the link). Empty placeholders don't leave gaps. Captions are cut at Instagram's 2,200 characters.

### Telegram channels as a source

**RSS Feeds → Add feed or channel → Telegram channel.** Enter the channel as `@name`, `t.me/name`, `https://t.me/s/name`, a post link, or a Telegram Web link like `https://web.telegram.org/k/#@name`.

- The app reads the channel's public web preview (`https://t.me/s/<name>`) every 10 minutes — no bot, API key or Telegram login. It sees the latest ~20 posts.
- Each post becomes a feed item: the first line with words is the title, the whole text is the summary, and **all photos** of the post are kept (albums give the AI photos for a carousel). Telegram serves photos at about 800 px wide.
- Posts with a **video** are marked "video". With the rule option **"Videos become Reels / TikTok videos"** (on by default) they are downloaded from the post link with yt-dlp and posted as a Reel or TikTok video. From **Feed Items → ⋯** you can choose per post: *Create Reel / TikTok video* or *Create photo post*.
- Only **public** channels with the web preview turned on can be read. Private channels and invite links (`t.me/+…`) can't.

### CSS selectors for feeds

Many feeds include only a short summary. Give the feed a **body selector** (e.g. `.article-content`) and the app opens each article page and reads the full text from it. An **image selector** (e.g. `.article-header img`) picks the main photo from the page; without it the app uses the page's share image (`og:image`), then the feed's own image. Use **Test feed** to check the result before saving.

---

## Layouts: designing the post images

A layout is an HTML snippet with inline styles, designed for a **468×585** box (4:5) — written by hand or made in the visual editor. The server renders it with headless Chrome at 2.3× and saves a **1080×1350** JPEG. The format is the same as cmsfly-postable's, so layouts can be copied between the two.

### The visual editor

*Layouts → New layout* opens a Canva-style editor. Pick a starting point (photo with headline, text-only cover, photo on top, highlighted headline, quote card or blank), then:

- **Add** the post's title, text, brand and slide number, fixed text, the post photo, rectangles, circles, lines, a dark **shade** (gradient) for readable text over photos, and uploaded logos or pictures.
- **Drag, resize and rotate** on the slide. Layers snap to the slide's edges and center and to each other, with distance guides. `Shift` keeps proportions, arrows nudge (1px, `Shift` 10px), `Ctrl+D` duplicates, `Del` removes, `Ctrl+Z` / `Ctrl+Shift+Z` undo and redo, `[` `]` change the order.
- **Style** each layer on the right: font size, weight, line height, letter spacing, uppercase, alignment, where long text grows from (top, middle or bottom), text color, a highlight bar behind the lines, a box background, shadows, gradients, borders, corners, opacity, and the photo's focus point.
- **Show a layer only with or without a photo**, so one layout works for both (for example a text-only cover when the article has no photo — see *Written for Instagram's originality rules*).
- **Guides** mark a 24px safe margin and the strips Instagram cuts off in the profile grid (it shows posts at 3:4).

Preview it with the sample photo on or off, in black and white, and with your own sample texts. The editor builds a normal HTML template from the layers, so the Studio, the AI and the server draw it exactly like any other layout; the design itself is saved too, so the layout opens in the editor again. The *HTML* tab shows the generated code; editing it by hand turns the layout into an HTML-only one.

Uploaded images go to `public/layout-assets/uploads/` (PNG, JPG or WebP, up to 5 MB). Keep that folder when you redeploy.

Layouts written in HTML (like the included sets) keep opening in the *HTML* tab; the visual editor can't read arbitrary HTML.

### Included layout sets

- **Sport** (14): the cmsfly-playground sport layouts — *Layouts → Import sport layouts*.
- **Chess** (10): clean off-white slides with big navy headlines, teal accents, the slide number and black-and-white chess photos (king, queen, knights, board) — *Layouts → Import chess layouts*. The photos are CC0 from Wikimedia Commons; sources are in `public/layout-assets/chess/CREDITS.md`.

The AI chooses from all **active** layouts. Turn off a set you don't want mixed into a carousel (layout → *Active*).

### Placeholders and blocks

| Syntax | Meaning |
|---|---|
| `:title` | slide title (escaped; in uppercase titles Armenian `և` is written `եվ`) |
| `:body` | slide second text |
| `:brand` | brand name of the account (Accounts → "Brand on images"), or the feed name |
| `src=":image"` | the slide's photo |
| `{{image}}…{{/image}}` | only when the slide has a photo |
| `{{no-image}}…{{/no-image}}` | only when it has no photo (e.g. a gradient background) |
| `{{body}}…{{/body}}` | only when the slide has body text |
| `:number` | the slide's position in the carousel: `01`, `02`, … |
| `src="asset:chess/king.jpg"` | a fixed image of the layout, from `public/layout-assets/` |
| `{{overlay}}…{{/overlay}}` | photo version used when "Black-and-white photo" is on |
| `{{no-overlay}}…{{/no-overlay}}` | photo version used when it is off |

A layout "has a body" when its template contains `:body`; this decides whether the slide editor and the AI offer a second text.

Fonts: use `font-family:'Google Sans',…`. It is mapped to the bundled **Noto Sans** and **Noto Sans Armenian** (both under the SIL Open Font License, see `resources/fonts/`), so text renders identically on every server.

Minimal example:

```html
<div style="position:relative;width:100%;height:100%;background:#111;color:#fff;font-family:'Google Sans',sans-serif">
  {{image}}<img src=":image" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">{{/image}}
  <div style="position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,.9),transparent 60%)"></div>
  <div style="position:absolute;left:24px;top:20px;font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase">:brand</div>
  <div style="position:absolute;left:24px;right:24px;bottom:28px">
    <h2 style="margin:0;font-size:26px;font-weight:700;line-height:1.15">:title</h2>
    {{body}}<p style="margin:10px 0 0;font-size:14px;line-height:1.5;opacity:.85">:body</p>{{/body}}
  </div>
</div>
```

The layout editor shows a live preview, drawn in the browser as you type the HTML. Click the sample title, text or brand on it to try your own words; switch the photo, B&W, title and text on and off. Write a clear **"When to use it"** description — the AI relies on it.

---

## Voice-over reels (talking presenter)

In the **Post Studio**, the **Voice-over Reel** panel turns a photo or carousel post into a vertical video (1080×1920), like the voiceover reels in cmsfly-postable:

1. **What the presenter says** — press *Write with AI* (Gemini writes 40–70 words from your slides and the article, in the feed's language) or write it yourself.
2. **Voice** — one of 13 Gemini voices.
3. **Talking presenter** — Gemini draws a character twice (mouth closed and open); its mouth moves with the loudness of the voice. Leave the description empty for a new presenter each time, or describe one ("a football commentator in a red scarf") to keep the same face on every reel.
4. **Make reel** — runs in the background (about a minute): your **layout slides** play in order with crossfades, the presenter sits at the bottom, and word-by-word subtitles highlight the spoken word.
5. **Download MP4** to your computer, or **Add to the post queue** as an Instagram Reel / TikTok video.

Needs `GEMINI_API_KEY` (see `.env.example`) and ffmpeg with libass. Save slide changes before making the reel — it uses the saved slides. Gemini's voices speak many languages; check how they sound in yours before posting.

## Custom video posts (Reels and TikTok videos)

**Custom Post** in the sidebar:

1. Paste the link to a video page (YouTube, YouTube Shorts, TikTok, Instagram, X, Facebook, Vimeo, and the many other sites yt-dlp supports).
2. Pick one or more accounts. Instagram accounts get a **Reel** (also shown in the profile grid); TikTok accounts get a **TikTok video** with the account's privacy setting.
3. Write the caption (shared by all picked accounts).
4. Choose **Post as soon as it's ready**, or leave it off to review the video in the Post Queue first.
5. Confirm you own the video or have permission to repost it.

In the background (job `PrepareVideo`):

- **yt-dlp** downloads the video once (single video, max 500 MB, H.264/AAC preferred).
- **ffmpeg** converts it to a vertical **1080×1920, 30 fps, H.264/AAC MP4**: the video fitted in the middle over a blurred, zoomed copy of itself. Videos must be 3 seconds to 15 minutes long (TikTok may allow less for some accounts — the app checks before posting).
- A cover frame is saved for previews; the video is stored under `storage/app/public/posts/videos/…` (inside the TikTok-verified prefix).
- While this runs, the post shows **Downloading…**. Failures show the reason (e.g. the site refused the download); **Retry** downloads again.
- After publishing, the video file is **deleted** as soon as every account that shares it has published it. The post record stays.

Video jobs can run for several minutes, so set `DB_QUEUE_RETRY_AFTER=2000` (see below).

---

## Settings reference (`.env`)

All settings the app reads, beyond Laravel's standard ones (`.env.example` lists them with comments):

| Setting | Default | What it does |
|---|---|---|
| `APP_URL` | | **Public https address** of the app. Media URLs, the TikTok redirect URI and the TikTok URL prefix are built from it. |
| `APP_NAME` | `ArmSport` | Name shown in the app, emails and the Terms / Privacy pages. |
| `INSTAGRAM_IMAGE_DISK` | `public` | Filesystem disk for rendered images and videos. Use an S3 disk in production. |
| `CHROME_PATH` | *(auto)* | Path to Chrome/Chromium; empty = find `google-chrome` / `chromium` on the PATH. |
| `YT_DLP_PATH` | *(auto)* | Path to yt-dlp. |
| `FFMPEG_PATH` / `FFPROBE_PATH` | *(auto)* | Paths to ffmpeg / ffprobe. |
| `DB_QUEUE_RETRY_AFTER` | `90` (Laravel) | Set to `2000`: longer than the longest job, or a second worker may run the same job again. |
| `INSTAGRAM_GRAPH_URL` | `https://graph.facebook.com/v25.0` | Graph API base URL / version. |
| `INSTAGRAM_DAILY_LIMIT` | `50` | Max posts per account per 24 hours; extra posts wait and retry hourly. Applies to TikTok accounts too. |
| `FACEBOOK_APP_ID` / `FACEBOOK_APP_SECRET` | | Needed only to extend Instagram tokens to 60 days. |
| `TIKTOK_CLIENT_KEY` / `TIKTOK_CLIENT_SECRET` | | TikTok app keys; enable "Connect TikTok". |
| `TIKTOK_API_URL` | `https://open.tiktokapis.com/v2` | TikTok API base URL. |
| `OPENAI_API_KEY` | | Enables AI post design (single/carousel). |
| `GEMINI_API_KEY` | | Enables voice-over reels: script, voice, talking presenter. |
| `GEMINI_MODEL` / `GEMINI_TTS_MODEL` / `GEMINI_IMAGE_MODEL` | `gemini-flash-latest` / `gemini-3.8-flash-lite-tts` / `gemini-3.1-flash-image` | Gemini models for script, voice and presenter. |
| `OPENAI_MODEL` | `gpt-4.1-mini` | Any chat model with structured outputs. |
| `AI_COVER_PHOTO` | `false` | Allow a source photo on the AI post's cover slide. |
| `OPENAI_EMBEDDING_MODEL` | `text-embedding-3-small` | Embedding model for story grouping. |
| `STORY_MATCH_THRESHOLD` | `0.6` | Similarity (0–1) at which two articles are the same story. |
| `STORY_WINDOW_HOURS` | `18` | Only articles from the last N hours are compared. |
| `STORY_HOLD_MINUTES` | `45` | How long a story waits for other sources before its post is made. |
| `STORY_MAX_SOURCES` | `5` | Most articles combined into one post. |
| `OPENAI_BASE_URL` | `https://api.openai.com/v1` | Change only for an OpenAI-compatible proxy. |

---

## Commands and background jobs

| Command | When | What it does |
|---|---|---|
| `php artisan feeds:fetch [feed-id]` | every 10 min (scheduler) | Reads active feeds, stores new items, groups them into stories, creates posts through the rules, and makes the posts of stories that have waited long enough. |
| `php artisan instagram:refresh-tokens` | daily (scheduler) | Extends Instagram tokens that expire within 10 days (needs the Facebook app ID/secret). |
| `php artisan db:seed --class=SportLayoutSeeder` | once | Imports/updates the 14 sport layouts. |

| Job (queue) | What it does |
|---|---|
| `PublishPost` | Publishes one post (photo, carousel, Reel, TikTok photo or video) and waits for the platform to finish processing. Never retried automatically after the platform may have accepted it, so nothing is posted twice. One post per account at a time. |
| `PrepareVideo` | Downloads and converts a video for one or more posts. |
| `WarmLayoutThumbnail` | Draws a layout's gallery preview ahead of time. |

---

## Project structure

```
app/
  Console/Commands/      FetchFeeds, RefreshInstagramTokens
  Enums/PostStatus.php   preparing · pending · queued · publishing · published · failed
  Http/Controllers/      Dashboard, Feed, FeedItem, Rule, Layout, Post, CustomPost, InstagramAccount (Instagram + TikTok)
  Jobs/                  PublishPost, PrepareVideo, WarmLayoutThumbnail
  Models/                Feed, FeedItem, Rule, Layout, Post, InstagramAccount (holds every platform)
  Services/
    FeedReader           RSS 2.0 / RSS 1.0 / Atom parsing
    TelegramChannelReader  public Telegram channels from t.me/s/<name>
    ArticleScraper       full text + photo from article pages (CSS selectors, og:image)
    ImageUrlUpgrader     thumbnail URL → full-size URL (BBC, WordPress)
    FeedImporter         new items → posts, through the rules
    SlideRenderer        HTML layout → 1080×1350 JPEG with headless Chrome
    PostFactory          builds slides, renders them, queues publishing
    CaptionBuilder       caption templates and hashtags
    AiPostDesigner       OpenAI: single or carousel, layouts, texts, headline, caption, angle — from one or several sources
    Embeddings           OpenAI embeddings + cosine similarity
    StoryGrouper         new items → stories (same event, any feed, any language)
    StoryPoster          one combined post per story for "group stories" rules
    InstagramPublisher   Graph API: photo, carousel, Reel, delete, tokens
    TikTokPublisher      OAuth, token refresh, creator info, photo posts, videos
    VideoDownloader      yt-dlp + ffmpeg
    VideoStorage         deletes shared video files once no post needs them
config/  instagram.php · tiktok.php · video.php · services.php (openai)
database/seeders/SportLayoutSeeder.php   the 14 cmsfly sport layouts
resources/fonts/   Noto Sans + Noto Sans Armenian (OFL)
resources/js/Pages/   Dashboard, Posts (Index, Custom), Items, Feeds, Rules, Layouts, Accounts, Welcome (landing)
resources/js/Components/   PostEditor, LayoutPicker, ConfirmDialog, PlatformIcon, …
```

The accounts table is still called `instagram_accounts` for historical reasons; its `platform` column says `instagram` or `tiktok` (for TikTok, `ig_user_id` holds the TikTok open_id).

---

## Limits to know about

**Instagram (Graph API)**
- Business or Creator account linked to a Facebook Page only.
- About **100 API posts per 24 hours** per account (the app stops at `INSTAGRAM_DAILY_LIMIT`).
- Captions up to **2,200** characters, up to **30** hashtags; links in captions are not clickable.
- Carousels: **2–10** items. Images must be JPEG (the app always makes JPEGs). Reels: up to 15 minutes via the API.

**TikTok (Content Posting API)**
- Unaudited apps: **private posts only** and only test users.
- Photo posts: up to 35 images (the app uses up to 10); title up to 90 characters, description up to 4,000.
- Videos: the maximum length depends on the account (often 10 minutes); caption up to 2,200 characters.
- Media must come from a **verified URL prefix**. Apps can't delete posts.

**OpenAI**
- Each AI design is one API call (billed by OpenAI per token). Expect 10–30 seconds.

---

## Troubleshooting

| Symptom | Cause and fix |
|---|---|
| Posts stay **Queued** forever | No queue worker for *this* app is running (a worker started in another project uses another database). Start `php artisan queue:work` in this folder. |
| *"The media could not be fetched from this URI: http://127.0.0.1…"* | `APP_URL` is a local address. Set it to your public https address (ngrok/domain) and **restart the server and the worker**. |
| *"Invalid OAuth access token – Cannot parse access token"* | The account's token is wrong or not an Instagram/Facebook token (e.g. a placeholder). Paste a Graph API Explorer token in the account. |
| Post images are broken **in the app** when opened through ngrok | ngrok's free warning page; open the app at `http://127.0.0.1:8000` instead (Instagram and TikTok are not affected). |
| Blurry photos | The feed gives a small thumbnail and the page has no larger image. Set an **image selector** on the feed, or press **Layout · change** to redraw (it re-checks the page for a better photo). |
| *"Image rendering failed: … Chrome …"* | Chrome/Chromium isn't installed or not found; install it or set `CHROME_PATH`. |
| Layout gallery is slow the first time | Thumbnails are drawn once and cached; with `php artisan serve` they are drawn one after another. The queue worker pre-draws them after import/save. |
| TikTok: *url_ownership_unverified* | Verify `{APP_URL}/` under "URL properties" in the TikTok developer portal (verification file in `public/`). |
| Login or "Connect TikTok" does nothing through ngrok | Open the app at `APP_URL` (not 127.0.0.1) and sign in there; each address has its own login. |
| TikTok: only "Only me" can be chosen | Your TikTok app hasn't passed TikTok's audit yet. |
| Video: *"Could not download the video"* | The site refused the download, the video is private/age-restricted, or yt-dlp is outdated (`yt-dlp -U`). |
| Video job runs twice / stops after 90 s | Set `DB_QUEUE_RETRY_AFTER=2000` and restart the worker. |
| Changed `.env` but nothing changed | Restart `php artisan serve` and `php artisan queue:work` (and run `php artisan config:clear` if you cached config). |
| Telegram channel: *"no public web preview"* | The channel is private or its owner turned the preview off; only public channels can be read. |
| "Create with AI" is greyed out | `OPENAI_API_KEY` isn't set (or the server wasn't restarted after setting it). |

Logs: `storage/logs/laravel.log`. Every failed post also shows its error on its card in the Post Queue.

---

## Security and responsible use

- Access tokens and refresh tokens are **encrypted** in the database (with `APP_KEY` — keep it secret and don't change it, or stored tokens become unreadable).
- All pages require sign-in. Rendered images and videos under `/storage/posts/` are public by design (the platforms must be able to download them).
- Feed text is escaped before it is placed into layouts; photos are downloaded and checked by the server before Chrome renders them, so Chrome never fetches arbitrary URLs.
- Only post content you have the right to post. Reposting other people's articles, photos or videos without permission can break copyright and get accounts restricted — the Custom Post form asks you to confirm this every time.
- The seeded user `test@example.com` / `password` is for local use only.
