# Changelog

All notable changes to `tryiton/tryiton` are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Versions are git tags (`vX.Y.Z`).

## [2.9.0] - 2026-12-16

### Added

- Live `providers` now take `"primary"` and `"backup"`. With them, the connection carries `stream` (what the browser
  joins) and `failover` instead of the older stream keys. Send tryiton-live's `LIVE_PROVIDERS` (0.7+).

### Deprecated

- The connection's `vidu`, `ikawn` and `backup` keys, and the older `providers` codes. They still work: an integration
  that sends no `providers` or the older codes gets the response it was built for.

## [2.8.0] - 2026-12-16

Realtime editing (Aurele): a live camera stream steered by a text prompt.

### Added

- `startLiveSession(['prompt' => ..., 'images' => [...]])`: start a realtime editing session instead of a try-on
  session. The start response carries `edit`, the first prompt as the device applies it.
- `uploadLiveReference(['image' => ...])`: upload a reference image for prompts (`<Image1>`, `<Image2>`).
- `getLiveConfig()['realtimeEditing']`: the switch, price and limits of edit sessions.
- Sessions carry `kind` (`'garment'` | `'edit'`) and `promptCount`.
- PHPStan types `LiveConfig`, `LiveEditConfig`, `LiveReference` and `LiveEditInput` on `Client`.

## [2.7.0] - 2026-12-12

### Added

- `TryItOnException::$errorCode`: the API's optional, stable error code (for example `"OUT_OF_CREDITS"`), or `null`
  when the response has none. Branch on it instead of the message, which the API may translate. The constructor takes
  it as a new last argument, so existing calls are unchanged.

## [2.6.0] - 2026-12-05

Live try-on's new backup stream.

### Added

- Eight new haircut values: ButterflyCut, FrenchBob, LowTaperFade, MiddlePart, ModernMullet, SlickBack, TexturedCrop and WolfCut (42 in all).
- The start response's `connection` can hold `ikawn`: the backup stream's session, for the browser (pass it on as is).

### Changed

- Live try-on gets a new primary stream and a new backup stream. With tryiton-live 0.5+, send
  `startLiveSession(['providers' => ['vidu', 'ikawn']])` (tryiton-live's `LIVE_PROVIDERS`): a session can start on the
  backup stream while the primary stream is down, and fails over to the other stream if one fails to connect.
- The primary stream needs a `garment_id` at start. Without one, only the backup stream can start the session:
  `providers` must include `'ikawn'`, or the start fails with `503 LiveTryonUnavailable`.
- The server ignores codes it no longer serves, so an older `providers` list still starts on the primary stream. A list
  holding only a retired code (the 2.3.0 "no backup" opt-out) now acts like leaving `providers` out: it no longer turns
  the backup stream off.
- `connection.token` is always `null` now. Browsers need tryiton-live 0.4+ to play the primary stream, and 0.5+ for the
  backup stream and failover in both directions.
- `allowed_origin` is still accepted and validated but has no effect: stream credentials are scoped to the session.

## [2.5.2] - 2026-12-04

### Changed

- No code changes. Richer package keywords and description, and README diagrams for the job lifecycle and live try-on.

## [2.5.1] - 2026-12-04

### Changed

- README: a try-on hero image (shopper photo + product image to result) and the live try-on loop. No code changes.

## [2.5.0] - 2026-12-04

### Added

- `Webhook::verify($payload, $headers, $secret, $toleranceSeconds = 300, $now = null)`: checks that a webhook request came from TryItOn and returns the event
  (`tryon.completed`, `tryon.failed`, `webhook.test`). Verifies the Standard Webhooks signature with your
  `whsec_` secret, accepts either secret during a rotation and rejects timestamps more than 5 minutes off.
  Raises `TryItOnException` with `errorName` `"WebhookVerificationFailed"` otherwise. `Webhook::VERIFICATION_FAILED` constant.

## [2.4.0] - 2026-12-04

### Added

- `listLiveSessions(['limit' => ..., 'cursor' => ..., 'status' => ..., 'end_reason' => ..., 'api_key_id' => ..., 'refunded' => true])`:
  your API live sessions, newest first (`GET /live/sessions`). Returns `['sessions' => [...], 'nextCursor' => ...]`;
  pass `nextCursor` as `cursor` for the next page. New `LiveSessionPage` PHPStan type.
- Live sessions gain `apiKeyId` (the key that started the session), `refunded` (the held credit was given back for a
  failed connect, or support refunded the session) and `creditsRefunded` (credits support refunded by hand).
  `creditsCharged` still shows what was charged.

## [2.3.0] - 2026-12-03

### Added

- `startLiveSession(['providers' => [...]])`: what the browser client can play, the primary stream included. Live sessions now
  have a backup stream by default: when the primary stream fails to connect, `tryiton-live` 0.4+ switches the same
  session to the backup (`"vidu"`). Send both streams to also start sessions on the backup while the primary
  stream is down, or the primary stream alone for no backup.
- The start response's `connection` can carry `vidu` (the RTC channel, backup stream only) and `backup` (`'vidu'` when the
  session can switch). `token` is `null` on the backup stream.

## [2.2.0] - 2026-11-27

### Added

- `prepareLiveGarment()` takes optional overrides: `detail_images` (up to 3 extra views that sharpen the description),
  `description` (your item description, used in the generated prompt), `instructions` (your own prompt, used
  verbatim) and `enhance_prompt` (`false` keeps the prompt as-is; default `true`). camelCase keys work too.
- `prepareLiveOutfit()` (`POST /live/outfits`): combine 2 or 3 prepared garments (`garment_ids`, plus optional
  `instructions` and `enhance_prompt`) into one outfit, returned in the garment shape. Its `id` works wherever a
  garment id does.
- The `LiveGarment` shape gains `prompt`, `enhancePrompt` and `items` (an outfit's garment ids top to bottom, `null`
  for a single garment); `category` can now also be `"outfit"`. New `LiveSessionStart` `@phpstan-type` alias for the
  `startLiveSession()` response.

### Changed

- The live methods moved from `Client.php` into the `LiveTryOn` trait that `Client` uses. No API change.

### Deprecated

- The `mode` and `moderation_level` keys of `tryOnFashion()`: the API ignores `mode` and validates `moderation_level` without applying it. Removed in 3.0.

## [2.1.0] - 2026-11-26

### Added

- Live (real-time webcam) try-on endpoints: `getLiveConfig()`, `prepareLiveGarment()`, `startLiveSession()`,
  `getLiveSession()` and `stopLiveSession()`. The live methods accept snake_case or camelCase param keys.
- `Client::VERSION`, sent on every request as `User-Agent: tryiton-php/<version>`.
- Optional `HttpTransport` interface with the default `CurlTransport`, passed as a new optional last constructor
  argument (`new Client($key, $baseUrl, $timeout, $transport)`) for retries, logging, proxies or test stubs. Existing
  constructor calls are unchanged.
- `TryItOnException` takes an optional `$previous` exception. A custom transport's own exception reaches the caller as
  a `NetworkError` with the original as `getPrevious()`.
- Precise PHPDoc array shapes for every response (`@return array{...}`, plus the `LiveSession` and `LiveGarment`
  `@phpstan-type` aliases). Methods still return plain arrays.
- Contract tests against the shared SDK cases, PHPUnit and PHPStan (level 10) setup, and CI on PHP 7.4 to 8.3.

### Fixed

- Standard API errors (`{ "ok": false, "error": { "name", "message" } }`) escaped as a PHP `TypeError` under
  `strict_types` instead of a `TryItOnException`. They now raise `TryItOnException` with `errorName` and the message
  from `error.name` / `error.message`. The older top-level `error` / `message` strings still work.
- A POST with no options set (`startLiveSession()`, `stopLiveSession()`) sends `{}` instead of `[]`: the API expects
  a JSON object.
- `waitForResult()` dropped a failed job's reason and threw "Try-on failed." because `GET /status` sends `error` as a
  plain string. The string is now the exception message, with `errorName` `"ProcessingError"`. `getStatus()` documents
  `error` as that string (or the older `{ name, message }` array).
- A 2xx response without the expected field (e.g. an HTML page from a proxy) raised a PHP `TypeError` or notice. It now
  raises `TryItOnException` with `errorName` `"InvalidResponse"`.
- A param that can't be JSON-encoded (e.g. a string that isn't valid UTF-8) sent an empty body. It now raises
  `TryItOnException` with `errorName` `"InvalidRequest"` before any request is made.
- No more `curl_close()` call, which is deprecated as of PHP 8.5 (the handle is freed when it goes out of scope).

## [2.0.0] - 2026-07-14

### Changed

- **Breaking:** `tryOnClothes()` is renamed to `tryOnFashion()`.

## [1.1.0] - 2026-07-14

### Added

- Documented the tattoo `region` param (a normalized `x`/`y`/`w`/`h` box) for exact placement. Params are passed
  through as-is, so no code change was needed.

## [1.0.0] - 2026-06-24

### Added

- `num_samples` and `output_format` on every try-on.

### Removed

- **Breaking:** the `seed`, `segmentation_free` and `garment_photo_type` params.

## [0.1.0] - 2026-06-22

### Added

- First release: `tryOnClothes()`, `tryOnHairstyle()`, `tryOnTattoo()`, `getStatus()`, `waitForResult()`,
  `getCredits()` and `TryItOnException`.

[Unreleased]: https://github.com/tryiton-now/tryiton-php/compare/v2.8.0...HEAD
[2.8.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.7.0...v2.8.0
[2.7.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.6.0...v2.7.0
[2.6.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.5.2...v2.6.0
[2.5.2]: https://github.com/tryiton-now/tryiton-php/compare/v2.5.1...v2.5.2
[2.5.1]: https://github.com/tryiton-now/tryiton-php/compare/v2.5.0...v2.5.1
[2.5.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.3.0...v2.4.0
[2.3.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/tryiton-now/tryiton-php/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/tryiton-now/tryiton-php/compare/v1.1.0...v2.0.0
[1.1.0]: https://github.com/tryiton-now/tryiton-php/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/tryiton-now/tryiton-php/compare/v0.1.0...v1.0.0
[0.1.0]: https://github.com/tryiton-now/tryiton-php/releases/tag/v0.1.0
