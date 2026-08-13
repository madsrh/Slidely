# Slidely

A small self-hosted digital-signage app with a management dashboard. Point a screen at
`index.php` and manage it from `admin.php`.

- **`admin.php`** — the dashboard (password-protected). Upload files, drag to reorder,
  switch slides on/off, schedule by date **and** time of day, set image duration, name the
  screen, and choose the transition.
- **`index.php`** — the display. Put this fullscreen on the screen/Pi. It plays whatever the
  dashboard has enabled and scheduled, and re-checks the time on its own so time-of-day
  scheduling works without reloading.

No database: `playlist.json` holds order / on-off / schedule / duration, `config.json` holds
playback settings, media files sit in the same folder.

## Requirements
PHP 8+ with a web server (Apache, nginx + PHP-FPM, Caddy, or `php -S` for testing). No
extensions beyond the PHP core are required.

## Install
1. Copy the app files into one folder served by PHP:
   `index.php  admin.php  admin.js  slideshow.js  slideshow.css`
2. Make the folder writable by the web server (uploads + saving):
   `chown -R www-data:www-data .` (or `chmod 775 .` with the right group).
   The dashboard shows a warning if the folder isn't writable.
3. Open `admin.php` to manage, `index.php` on the display.

`config.json` is optional — the app falls back to sensible defaults and writes the file the
first time you change a setting. `config.example.json` shows the defaults.

## Login
Open `admin.php` and enter the password. **Change the default first** — edit the line near
the top of `admin.php`:

    const ADMIN_PASSWORD = 'slidely';

One shared password, plus a "Log ud" button. This is light protection for a LAN; if the
dashboard is reachable from the internet, also put it behind web-server auth or a VPN.

## Using the dashboard
- **Add** — drag files onto the dropzone, or click to pick. New slides start enabled,
  scheduled **today to tomorrow**, with image duration prefilled to the standard value.
- **Reorder** — drag the handle. Saved automatically. (Reordering by drag needs a mouse;
  on touch devices, edit on a laptop.)
- **On / off** — the green toggle. Off slides never play.
- **Schedule** — each slide has *Fra* and *Til*, each with a **date and a time**. Blank time
  = whole day; blank date = no limit. A slide plays only when now is inside its window.
- **Duration** — images only (*Sek*). Video always plays its full length.
- Each row shows the **filename, type and size**, and a status: **Vist nu** (green, playing
  now), **Planlagt**, **Slaaet fra**, **Udloebet**.
- Changes save on their own — the header shows "Gemmer..." then "Alt er gemt".

## Settings (⚙ in the header)
| Setting            | What it does                                                    |
|--------------------|-----------------------------------------------------------------|
| Placering          | A name for this screen (e.g. Reception). Shows in the header and browser tab. |
| Lyst tema          | Light theme (default). Turn off for a dark dashboard. |
| Standard varighed  | Seconds per image unless the slide overrides it (default 5)     |
| Overgang           | Transition length in seconds (default 2)                        |
| Overgangstype      | Fade · Slide (up) · Overeksponering · **Tilfaeldig** · Ingen    |
| Bland raekkefoelge | Play in random order instead of the list order                  |
| Maks. antal slides | Upper limit on how many slides play                             |

*Tilfaeldig* (random) picks a different transition for each change and never uses "none".
The display reloads just after midnight to pick up newly added / removed files.

## Media
- Images: jpg, jpeg, png, gif, webp · Video: mp4, webm, mov, m4v, ogv
- If both `photo.jpg` and `photo.webp` exist, the webp is served automatically to browsers
  that support it (one slide). Deleting the slide removes both.
- Videos play muted (a browser requirement for autoplay) and advance when they finish.
- Big videos? Raise `upload_max_filesize` and `post_max_size` in `php.ini`.

## Hosting on GitHub
The repo is ready to push. Included:
- `.gitignore` — keeps runtime files (`playlist.json`, `config.json`) and your uploaded
  media out of the repo, so the repo stays just the app.
- `config.example.json` — the default settings, for reference.

Before making the repo public:
- The default password lives in `admin.php`. Changing it there is fine for a private repo;
  for a public one, don't commit your real password — set it after cloning, or move it into a
  gitignored `secret.php` you `require`.
- Add a licence if you want others to reuse it (MIT is a common choice).

`index.php?count=NN` still works as a one-off cap.
