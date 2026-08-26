# laravel-content-cleaner

Strips invisible-Unicode marks and AI provenance metadata from generated text and images, and
verifies the result.

Backed by the [watermarks-remover](https://github.com/guillaumemeyer/watermarks-remover) HTTP
sidecar — Python 3.10+, stdlib only, no pip dependencies.

## What it does, and what it does not

| | Text | Images |
|---|---|---|
| **Removes** | zero-width spaces, word joiners, soft hyphens, bidi controls, variation selectors, private-use characters, exotic spaces | C2PA/JUMBF manifests, XMP, EXIF, generator tags, `digitalSourceType` / `trainedAlgorithmicMedia` |
| **Leaves alone** | em-dashes, curly quotes, sentence rhythm, word choice — **it does not make prose read more human** | the pixels |
| **Cannot do** | remove a statistical/token-sampling watermark | remove a pixel-domain watermark (SynthID and friends) |

Measured on a real 7 752-word article: cleaning moved the stylometry score from `0.4155` to
`0.4106`. That is not a bug — removing marks and humanising prose are different jobs. Use a
humanizer for the second one.

**Never describe metadata stripping as watermark removal.** `GET /capabilities` reports
`pixel_backends.ctrlregen: false` on a stock install, and that is the honest state.

## Install

Two pieces, deployed separately. **This package is only an HTTP client** — with no sidecar running,
every call fails open and content ships uncleaned.

### 1. The sidecar (separate deployment, on the same host)

| | |
|---|---|
| Source | `https://github.com/guillaumemeyer/watermarks-remover.git` (public) |
| What actually matters | `service/scripts/` — ~928 KB, 28 `.py` files |
| Dependencies | **none** — zero third-party imports, stdlib plus sibling modules only |
| Runtime | **Python ≥ 3.10.** 3.9 dies at import with a PEP 604 `TypeError` |
| Install | `git clone` and run. No venv, no pip, no Docker |

```bash
git clone https://github.com/guillaumemeyer/watermarks-remover.git
cd watermarks-remover
git checkout <pinned-commit>          # see "Pin the version" below
python3 --version                     # must be >= 3.10
python3 service/scripts/server.py --host 127.0.0.1 --port 8765
```

Run it the same way you run any other long-lived process on the host. On a Ploi/Forge box that
means a daemon, alongside Horizon and Reverb — there is no container involved:

```
command:   /usr/bin/python3 /home/ploi/watermarks-remover/service/scripts/server.py \
             --host 127.0.0.1 --port 8765
directory: /home/ploi/watermarks-remover
user:      ploi
env:       WATERMARKS_SERVER_API_KEY=<generated>
           WATERMARKS_SERVER_VERSION=<pinned-commit>
```

Verify:

```bash
curl -s -H 'Authorization: Bearer <key>' http://127.0.0.1:8765/health
# {"ok": true, "version": "..."}
```

**Security.** Always set `WATERMARKS_SERVER_API_KEY` and always bind to `127.0.0.1`. The service
only *warns* on a public bind — it does not refuse one. Set `WATERMARKS_SERVER_VERSION` too: it
defaults to `"dev"`, which tells you nothing when you later need to know what is running.

**Optional, not required:** `apt install exiftool qpdf` strengthens PDF and C2PA handling. Text and
image cleaning work fine without them — `GET /capabilities` reports which of the two are present.

### Pin the version

The sidecar is a third-party repo that moves. Pin a commit and deploy that, rather than tracking
`main`, so the behaviour this package was verified against is the behaviour you get.

If you do move to a newer sidecar, re-run the live suite against it before trusting it — those
tests exist precisely to re-check the assumptions:

```bash
CONTENT_CLEANER_LIVE=1 \
CONTENT_CLEANER_LIVE_KEY=<key> \
CONTENT_CLEANER_LIVE_URL=http://127.0.0.1:8765 \
  php artisan test --filter=Live
```

Without `CONTENT_CLEANER_LIVE=1` those tests skip, so CI with no sidecar stays green.

### 2. The package (in the host app)

```bash
composer require core45/laravel-content-cleaner
php artisan vendor:publish --tag=content-cleaner-config
```

```dotenv
CONTENT_CLEANER_ENABLED=true
WATERMARKS_SERVICE_URL=http://127.0.0.1:8765
WATERMARKS_SERVER_API_KEY=...
```

Off by default: cleaning rewrites stored content, so it is an explicit per-environment opt-in.

## Use

```php
use Core45\ContentCleaner\Contracts\ContentCleanerContract;

$result = app(ContentCleanerContract::class)->clean($html, isHtml: true);

$result->content;       // cleaned string, or the original if the sidecar was down
$result->changed();     // did anything actually change
$result->isClean();     // demonstrably free of marks this tool knows about
$result->outcome;       // Cleaned | Unchanged | Skipped | Disabled | Failed
```

Images, before storing the original:

```php
use Core45\ContentCleaner\Services\MediaMarkCleaner;

$generated = $imageGenerator->generate($prompt);          // ['bytes' => ..., 'mime_type' => ...]
$clean = app(MediaMarkCleaner::class)->cleanGenerated($generated);

$model->addMediaFromString($clean->content)->toMediaCollection('photos');
```

Clean the **original**, not a conversion. Nothing else strips the original — Spatie's Jpegoptim
`--strip-all` only runs on conversions that chain `->optimize()`, and several do not.

Verification:

```php
use Core45\ContentCleaner\Services\ContentInspector;

$inspector = app(ContentInspector::class);

$inspector->isStructurallyClean($html);          // true / false / null when unreachable
$inspector->score($plainText, 'en');             // InspectionResult
```

## Four claims, four checks

Verification is not one number. Keep them apart in the UI:

| Claim | Check | Cost |
|---|---|---|
| No invisible marks remain | `ContentInspector::isStructurallyClean()` | free |
| No AI provenance metadata | `CleanResult::$stillHasC2pa` / `$stillHasAiMetadata` | free |
| Reads as human | your existing AI-detection vendor | paid |
| AI cadence markers | `ContentInspector::score()` | free |

## Gotchas worth knowing

- **Entity-encoded carriers.** `&#8203;` is nine ASCII characters to the sidecar but a zero-width
  space to a browser. `ContentMarkCleaner` decodes numeric references for invisible code points
  before the call; `&amp;`, `&lt;` and named entities are untouched. Without this the most likely
  carrier in rich-editor HTML passes straight through.
- **`detect_before` / `detect_after` on `/clean` are a trap.** They run only the vendor detectors
  and come back empty on a stock deployment. Stylometry lives on `/detect`.
- **`U+00A0` is rewritten to a plain space** and the sidecar offers no switch. With
  `preserve_nbsp` (default on), HTML payloads get their non-breaking spaces swapped to `&#160;`
  around the call, so `10 kg` survives.
- **Stylometry is English-only and HTML-naive.** Score plain visible text, and only for locales in
  `content-cleaner.stylometry.locales`. Below 30 words it returns `CLEAN` even with markers present
  — render that as "not enough text", never as a pass.
- **Scores are rescaled to 0–100** at the boundary to match the `ai_detections` contract. The raw
  scorer emits 0.0–1.0. The two numbers are **not** comparable to a vendor detection score.
- **Fail-open by default.** A dead sidecar returns the input unchanged and logs a warning. Monitor
  that warning, or content silently ships uncleaned. `CleanOutcome::Failed` never counts as clean.
- **No backpressure.** The sidecar is a threaded stdlib HTTP server with no concurrency cap, and
  cleaning is a GIL-bound character loop. Size `timeout` against real load.

## Verification is not a certificate

A pass means this tool found no marks. It cannot certify that a vendor detector would fail.
