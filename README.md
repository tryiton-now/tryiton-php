# TryItOn PHP SDK — AI Virtual Try-On API

Official PHP client for the [TryItOn](https://tryiton.now) virtual try-on API. Add photoreal AI virtual try-on for clothing, accessories, hairstyles, and tattoos to your PHP or Laravel application with a few lines of code.

[![Virtual try-on API: a shopper photo plus a product image returns a photo of the shopper wearing the product](https://raw.githubusercontent.com/tryiton-now/tryiton-php/main/.github/assets/try-on-hero.webp)](https://tryiton.now)

- Virtual clothing try-on and accessory try-on (eyewear, footwear, headwear, jewelry)
- Hairstyle and tattoo try-on
- PSR-4 autoloading, no third-party dependencies (uses cURL), with a built-in job polling helper

Full API reference: [docs.tryiton.now](https://docs.tryiton.now) · Get an API key: [tryiton.now/app/developer](https://tryiton.now/app/developer)

## Installation

```bash
composer require tryiton/tryiton
```

Requires PHP 7.4 or later with the `curl` and `json` extensions.

## Quickstart: run a virtual try-on

Submit a garment and a model photo, then wait for the generated result image.

```php
<?php
require 'vendor/autoload.php';

use TryItOn\Client;

$client = new Client(getenv('TRYITON_API_KEY'));

// Submit a clothing try-on
$jobId = $client->tryOnFashion([
    'model_image'   => 'https://example.com/model.jpg',
    'garment_image' => 'https://example.com/tshirt.jpg',
    'category'      => 'clothing',
    'subcategory'   => 'tops',
]);

// Poll until the job completes and return the output image URL(s)
$urls = $client->waitForResult($jobId);
echo $urls[0]; // CDN URL, available for 72 hours
```

Image inputs accept a public URL or a base64 data URL (`data:image/png;base64,...`).

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/tryiton-now/tryiton-php/main/.github/assets/job-lifecycle-dark.png">
  <img width="760" alt="Photo job lifecycle. POST /tryon/* returns 201 with a job id, and the job's credits are held. The job is then processing: poll GET /status/{id} every 2 seconds; most jobs finish within a minute. It ends as completed, with the result image URLs in output and the credits charged, or as failed, with the reason in error and the held credits released." src="https://raw.githubusercontent.com/tryiton-now/tryiton-php/main/.github/assets/job-lifecycle-light.png">
</picture>

A job is processing until it ends as completed or failed. Only completed jobs are charged.

## Core parameters

`tryOnFashion` covers clothing and accessory try-on. The most important parameters:

| Parameter | Type | Required | Description |
| --------- | ---- | -------- | ----------- |
| `model_image` | string | Yes | URL or base64 data URL of the person. |
| `garment_image` | string | Yes | URL or base64 data URL of the garment or accessory. |
| `category` | string | No | Item type: `auto`, `clothing`, `eyewear`, `footwear`, `headwear`, `jewelry`, `accessories`, or `others`. `auto` detects it for you. |
| `subcategory` | string | No | Required for `clothing` (`tops`, `bottoms`, `dresses`), `jewelry`, and `accessories`. |

Additional options (`mode` and `moderation_level` for clothing; `num_samples` 1–4 and `output_format` `png`/`jpeg` for every try-on, including hairstyle and tattoo) are documented in the [API reference](https://docs.tryiton.now).

## Other endpoints

```php
// Hairstyle try-on (see Client::HAIRCUTS for all supported values)
$client->tryOnHairstyle([
    'face_image' => $faceUrl,
    'haircut'    => 'BuzzCut',
    'hair_color' => 'ash blonde',
]);

// Tattoo try-on — place it with free text, or pin the exact spot with a
// region box (normalized 0-1, from the image's top-left corner).
$client->tryOnTattoo([
    'body_image'   => $bodyUrl,
    'design_image' => $designUrl,
    'placement'    => 'on the right forearm, small',
    // 'region'    => ['x' => 0.32, 'y' => 0.18, 'w' => 0.28, 'h' => 0.34],
]);

// Poll a job manually, or check your credit balance
$status  = $client->getStatus($jobId);  // ['status' => ..., 'output' => [...], 'error' => ...]
$credits = $client->getCredits();        // ['on_demand' => ..., 'subscription' => ..., 'purchased' => ..., 'reserved' => ...]
```

Credits are prepaid and never expire, and bigger packs cost less per credit. See the
[volume rates](https://docs.tryiton.now/docs/concepts/credits-and-pricing#volume-rates).

## Live try-on (real-time webcam)

[![Live virtual try-on: outfits swap on a moving shopper in real time](https://raw.githubusercontent.com/tryiton-now/tryiton-live/main/.github/assets/live-try-on.webp)](https://tryiton.now/virtual-fitting-room)

Your server prepares garments and starts sessions with the API key. The shopper's browser streams with the
[`tryiton-live`](https://www.npmjs.com/package/tryiton-live) npm package, using only the session-scoped response.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/tryiton-now/tryiton-live/main/.github/assets/live-architecture-dark.png">
  <img width="760" alt="Live try-on architecture. Your server keeps the API key and uses it to prepare garments and start sessions on the TryItOn API. It passes the start response, which holds no API key, to the shopper's browser. In the browser, tryiton-live opens the camera and streams the video over WebRTC to the media network, which returns the try-on video. The browser sends heartbeats, garment switches, failover and end to the TryItOn API with the session secret." src="https://raw.githubusercontent.com/tryiton-now/tryiton-live/main/.github/assets/live-architecture-light.png">
</picture>

```php
// Once per product, e.g. at catalog sync (cached per image + category):
$garment = $client->prepareLiveGarment([
    'garment_image' => $productImageUrl,
    'category'      => 'clothing',
    'subcategory'   => 'tops',
]);

// When a shopper opens live try-on. Return $start to the browser as-is:
$start = $client->startLiveSession([
    'garment_id'     => $garment['id'],
    'end_user_id'    => $shopper->id,               // one stream per end user
    'providers'      => ['primary', 'backup'],          // tryiton-live's LIVE_PROVIDERS (0.7+)
]);
header('Content-Type: application/json');
echo json_encode($start);

$client->getLiveSession($start['session']['id']);   // ['status' => ..., 'seconds' => ..., 'creditsCharged' => ..., 'refunded' => ..., ...]
$client->stopLiveSession($start['session']['id']);  // end it from your server
$client->getLiveConfig();                           // ['enabled' => ..., 'secondsPerCredit' => ..., 'maxSeconds' => ..., ...]
```

With `providers` the session starts on the primary stream and can fail over to the backup stream. The primary stream
needs a `garment_id`. To start without one, `providers` must include `'backup'`. `allowed_origin` is still accepted but
has no effect: stream credentials are scoped to the session.

Billing is per `secondsPerCredit` seconds of streamed video, from the first try-on frame. Garment switches during a
session are free.

`prepareLiveGarment()` also takes optional overrides:

```php
$client->prepareLiveGarment([
    'garment_image'  => $productImageUrl,
    'category'       => 'footwear',
    'detail_images'  => [$sideViewUrl, $backViewUrl],             // up to 3 extra views; they only sharpen the description
    'description'    => 'black leather knee-high boots',          // your description (max 200), used in the generated prompt
    'instructions'   => 'Replace only the shoes with the boots.', // or your own prompt (max 1000), used verbatim
    'enhance_prompt' => false,                                    // keep the prompt as-is (default true)
]);
```

### Outfits

Combine 2–3 prepared garments into one outfit worn together. The outfit's `id` works wherever a garment id does
(`startLiveSession()`, the browser's `switchGarment`). To swap one item, prepare the new combination (cached) and switch to it.

```php
$top      = $client->prepareLiveGarment(['garment_image' => $shirtUrl, 'category' => 'clothing', 'subcategory' => 'tops']);
$trousers = $client->prepareLiveGarment(['garment_image' => $trousersUrl, 'category' => 'clothing', 'subcategory' => 'bottoms']);
$shoes    = $client->prepareLiveGarment(['garment_image' => $shoesUrl, 'category' => 'footwear']);

$outfit = $client->prepareLiveOutfit(['garment_ids' => [$top['id'], $trousers['id'], $shoes['id']]]);
// $outfit['category'] === 'outfit', $outfit['items'] = the garment ids top to bottom
$start = $client->startLiveSession(['garment_id' => $outfit['id'], 'end_user_id' => $shopper->id]);

// Later the shopper picks another top: prepare that outfit and switch the running stream to it.
$jacket = $client->prepareLiveGarment(['garment_image' => $jacketUrl, 'category' => 'clothing', 'subcategory' => 'tops']);
$next   = $client->prepareLiveOutfit(['garment_ids' => [$jacket['id'], $trousers['id'], $shoes['id']]]);
// Send $next['id'] to the browser, which switches with tryiton-live: await live.switchGarment(id);
```

`prepareLiveOutfit()` also takes `instructions` and `enhance_prompt`, as above.

### Realtime editing (Aurele)

Steer the camera stream with a text prompt instead of a garment: a new outfit, a hair colour, a background. Add up
to 2 reference images, named in the prompt as `<Image1>` and `<Image2>`. Each new prompt replaces the last one.

```php
// Once per image (free, cached per image). Images that show nudity are refused.
$cap = $client->uploadLiveReference(['image' => $capImageUrl]);

// Return $start to the browser as-is, like a try-on session:
$start = $client->startLiveSession([
    'prompt'      => 'Put the cap from <Image1> on the person and turn the background into a beach at sunset.',
    'images'      => [$cap['id']],
    'end_user_id' => $shopper->id,
    'providers'   => ['primary', 'backup'],
]);

// In the browser (tryiton-live 0.6+): await live.setPrompt("Dye the hair pastel pink.");
```

Every prompt is checked first: one that isn't allowed fails with `422 PromptBlocked` and holds nothing. Edit
sessions have their own price and limits in `$client->getLiveConfig()['realtimeEditing']`. See
[Aurele](https://tryiton.now/aurele) and the [docs](https://docs.tryiton.now).

### Session history

List your sessions, newest first, for usage reports or billing checks. Every session carries `creditsCharged`,
`refunded` (the held credit was given back for a failed connect, or support refunded it), `creditsRefunded` (credits
support refunded by hand) and `apiKeyId` (the key that started it).

```php
$cursor = null;
do {
    $page = $client->listLiveSessions(['limit' => 100, 'status' => 'ended', 'cursor' => $cursor]);
    foreach ($page['sessions'] as $s) {
        echo $s['id'], ' ', $s['creditsCharged'], ' ', $s['refunded'] ? 'refunded' : '', "\n";
    }
    $cursor = $page['nextCursor'];
} while ($cursor !== null);
```

Filters (all optional): `limit` (1-100, default 20), `cursor`, `status` (`'active'` | `'ended'`), `end_reason`,
`api_key_id` and `refunded => true` (only refunded sessions). camelCase keys (`endReason`, `apiKeyId`) work too.

## Webhooks

Set up an endpoint in the dashboard and we POST a signed `tryon.completed` or `tryon.failed` event when a job
finishes, so you don't have to poll. `Webhook::verify` checks the signature and returns the event. Pass the **raw**
body: decoded and re-encoded JSON doesn't verify.

```php
use TryItOn\TryItOnException;
use TryItOn\Webhook;

try {
    $event = Webhook::verify(file_get_contents('php://input'), $_SERVER, getenv('TRYITON_WEBHOOK_SECRET'));
} catch (TryItOnException $e) {
    http_response_code(400);
    exit;
}

http_response_code(200);
if ($event['type'] === 'tryon.completed') {
    error_log($event['data']['jobId'] . ' ' . implode(' ', $event['data']['output']));
}
```

It throws a `TryItOnException` with `errorName` `"WebhookVerificationFailed"` when a header is missing, the timestamp
is more than 5 minutes off (the fourth argument changes that), no signature matches or the body isn't JSON. Headers
can come from `$_SERVER`, `getallheaders()` or a PSR-7 request's `getHeaders()`. See the [webhooks guide](https://docs.tryiton.now/docs/guides/webhooks).

## Error handling

All failures throw `TryItOn\TryItOnException`, which carries the HTTP status code, the API error name and, when the API sends one, a stable error code.

```php
use TryItOn\TryItOnException;

try {
    $client->tryOnFashion([ /* ... */ ]);
} catch (TryItOnException $e) {
    echo $e->status . ' ' . $e->errorName . ' ' . $e->getMessage(); // e.g. 429 OutOfCredits
    if ($e->errorCode === 'OUT_OF_CREDITS') {
        // errorCode is optional (null when absent) and the same in every language.
    }
}
```

Branch on `errorName` or `errorCode`, not on the message: the message is for people and may be translated. The
property is `errorCode`, not `code`, because `\Exception::$code` is an int.

`status` is `null` for failures that aren't an HTTP error response: `NetworkError` (including request timeouts),
`ProcessingError` (the job failed; the message is the reason), `Timeout` (`waitForResult` gave up) and `ConfigError`.

## Custom HTTP transport

Requests go through cURL by default. To add retries, logging or a proxy, or to stub the API in your own tests, implement
`TryItOn\HttpTransport` and pass it as the last constructor argument:

```php
$client = new Client(getenv('TRYITON_API_KEY'), 'https://tryiton.now/api/v1', 60, new MyTransport());
```

`send($method, $url, $headers, $body)` returns `['status' => int, 'body' => string]` for every HTTP status. The client
parses the JSON and raises the API errors. Your transport owns its timeout.

## Notes

- Output image URLs expire 72 hours after completion. Download any results you want to keep.
- Failed jobs are never charged.

## Documentation

Full documentation, parameter reference, and guides: [docs.tryiton.now](https://docs.tryiton.now)

## Development

```bash
composer install
composer test       # PHPUnit: unit tests + the shared SDK contract (tests/fixtures/sdk-cases.json)
composer analyse    # PHPStan, level 10
```

`tests/fixtures/sdk-cases.json` is the API contract every TryItOn SDK runs. It's generated from the backend, so don't
edit it by hand. Releases are git tags (`vX.Y.Z`); bump `Client::VERSION` and `CHANGELOG.md` to match before tagging.

## License

MIT
