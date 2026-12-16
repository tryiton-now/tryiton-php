<?php

declare(strict_types=1);

namespace TryItOn;

/**
 * Live (real-time webcam) try-on endpoints of Client. Split out of Client.php
 * to keep it small; call them on a Client, not on this trait.
 *
 * @internal
 *
 * @phpstan-import-type LiveConfig from Client
 * @phpstan-import-type LiveGarment from Client
 * @phpstan-import-type LiveReference from Client
 * @phpstan-import-type LiveSession from Client
 * @phpstan-import-type LiveSessionPage from Client
 * @phpstan-import-type LiveSessionStart from Client
 */
trait LiveTryOn
{
    /**
     * Live (real-time webcam) try-on availability and pricing for your account.
     *
     * Live try-on is server side only here: your server prepares garments and
     * starts sessions with the API key; the end user's browser streams with the
     * `tryiton-live` npm package, using the startLiveSession() response
     * (session-scoped credentials, never your API key).
     *
     * realtimeEditing (startLiveSession() with a prompt) has its own switch,
     * price and limits: enabled, secondsPerCredit, maxSeconds, minCredits,
     * maxConcurrentSessions, maxPromptLength (characters), maxImages (reference
     * images per prompt) and minSecondsBetweenPrompts.
     *
     * @return LiveConfig
     */
    public function getLiveConfig(): array
    {
        $data = $this->request('GET', '/live/config');
        unset($data['ok']);

        /** @var LiveConfig $config */
        $config = $data;

        return $config;
    }

    /**
     * Prepare a garment for live try-on. Returns the garment
     * (id, category, subcategory, description, prompt, enhancePrompt, items,
     * createdAt).
     *
     * Do it once per product, ahead of time (e.g. at catalog sync): it's cached
     * per image and category, so starting a session or switching garments later
     * is instant.
     *
     * Accepts: garment_image (required; URL or base64 data URL, a product photo
     * on a plain background works best), category (recommended; omit to let it
     * be detected), subcategory (e.g. "tops" for clothing).
     *
     * Optional overrides: detail_images (up to 3 extra views, URLs or data
     * URLs, that only sharpen the description), description (your item
     * description, max 200 characters, used inside the generated prompt),
     * instructions (your own prompt, max 1000 characters, used verbatim instead
     * of the generated one), enhance_prompt (false keeps the prompt as-is;
     * default true). camelCase keys (garmentImage, detailImages, ...) work too.
     *
     * @param array<string, mixed> $params
     * @return LiveGarment
     */
    public function prepareLiveGarment(array $params): array
    {
        $body = [
            'garment_image' => self::param($params, 'garmentImage', 'garment_image'),
            'category' => $params['category'] ?? null,
            'subcategory' => $params['subcategory'] ?? null,
            'detail_images' => self::param($params, 'detailImages', 'detail_images'),
            'description' => $params['description'] ?? null,
            'instructions' => $params['instructions'] ?? null,
            'enhance_prompt' => self::param($params, 'enhancePrompt', 'enhance_prompt'),
        ];

        /** @var LiveGarment $garment */
        $garment = self::arrayField($this->request('POST', '/live/garments', $body), 'garment');

        return $garment;
    }

    /**
     * Prepare an outfit: 2 or 3 prepared garments (e.g. a top, trousers and
     * shoes) worn together. Returns the outfit, shaped like a garment with
     * category "outfit" and items (its garment ids, top to bottom). Its id
     * works wherever a garment id does (startLiveSession, the browser's
     * switchGarment). Cached per set of garments and overrides, in any order.
     *
     * Accepts: garment_ids (required; 2-3 distinct prepared garment ids),
     * instructions (your own prompt, max 1000 characters; the items' own
     * instructions don't carry over), enhance_prompt (false keeps the prompt
     * as-is; default true). camelCase keys (garmentIds, ...) work too.
     *
     * @param array<string, mixed> $params
     * @return LiveGarment
     */
    public function prepareLiveOutfit(array $params): array
    {
        $body = [
            'garment_ids' => self::param($params, 'garmentIds', 'garment_ids'),
            'instructions' => $params['instructions'] ?? null,
            'enhance_prompt' => self::param($params, 'enhancePrompt', 'enhance_prompt'),
        ];

        /** @var LiveGarment $outfit */
        $outfit = self::arrayField($this->request('POST', '/live/outfits', $body), 'outfit');

        return $outfit;
    }

    /**
     * Upload a reference image for realtime editing prompts. Free. Returns the
     * reference (id, width, height, createdAt). Name it in a prompt as
     * <Image1> or <Image2> and pass its id in startLiveSession()'s images.
     * The same image again returns the same reference; one unused for 30 days
     * is deleted.
     *
     * Accepts: image (required; URL or base64 data URL: a cap, a pair of
     * sunglasses, a background). Images that show nudity are refused.
     *
     * @param array<string, mixed> $params
     * @return LiveReference
     */
    public function uploadLiveReference(array $params): array
    {
        $body = [
            'image' => $params['image'] ?? null,
        ];

        /** @var LiveReference $reference */
        $reference = self::arrayField($this->request('POST', '/live/references', $body), 'reference');

        return $reference;
    }

    /**
     * Start a live session for one end user. Holds the first credit.
     *
     * Send the result to the browser unchanged (e.g. json_encode() it in your
     * response); it streams with `connectLiveTryOn` from the `tryiton-live` npm
     * package. Contains session, clientSecret, connection, secondsPerCredit,
     * maxSeconds, secondsLeft and garment (with its stream input, or null).
     * A realtime editing session also carries edit (prompt, referenceImage,
     * appliedBy): its first prompt as the device applies it. With appliedBy
     * 'server' (primary stream) the stream already changed; with 'device' the
     * browser hands prompt and referenceImage to its stream (tryiton-live
     * does).
     *
     * Accepts: garment_id (a prepared garment or outfit to start with; the
     * primary stream needs one, so without it send providers including
     * 'backup'; not with prompt), prompt (realtime editing instead of a
     * garment: what the stream should change, e.g. "turn the background into
     * a neon city street"; checked first, a prompt that isn't allowed fails
     * with 422 PromptBlocked and holds nothing), images (only with prompt: up
     * to 2 reference ids from uploadLiveReference(), named in the prompt as
     * <Image1> and <Image2>), max_seconds (cap this session, 10..maxSeconds), end_user_id
     * (your id for the end user: one stream per end user, a restart ends
     * their previous one), providers (what the browser client can play, see
     * below), allowed_origin (still accepted and validated, but it has no
     * effect now: stream credentials are scoped to the session). camelCase
     * keys (garmentId, ...) work too.
     *
     * providers: send tryiton-live's LIVE_PROVIDERS, ['primary', 'backup'], with
     * tryiton-live 0.7+. The session then starts on the primary stream, or on
     * the backup stream while the primary is down, and can fail over to the
     * other. Left out, the session starts on the primary stream only (a start
     * never goes to the backup), but tryiton-live 0.5+ can still move it to
     * the backup stream if the primary fails to connect. Without a
     * garment_id only the backup stream can start the session: a providers
     * list without 'backup' (or none) then fails with 503
     * LiveTryonUnavailable. Codes the server no longer serves are ignored, so
     * a list holding only a retired code acts like leaving providers out.
     *
     * connection.token is always null: browsers need tryiton-live 0.4+ to
     * play the primary stream, and 0.5+ for the backup stream and failover
     * in both directions. connection.stream is what the browser joins; pass it
     * on unchanged. connection.failover is 'backup' for a session on the
     * primary stream and null for one that started on the backup stream
     * (such a session can still fail over to the primary stream). Both come
     * with providers holding 'primary' or 'backup'. Without providers, or with
     * older codes, the API answers the shape that integration was built for
     * (connection.vidu, connection.ikawn, connection.backup, all deprecated).
     *
     * @param array<string, mixed> $params
     * @return LiveSessionStart
     */
    public function startLiveSession(array $params = []): array
    {
        $body = [
            'garment_id' => self::param($params, 'garmentId', 'garment_id'),
            'prompt' => $params['prompt'] ?? null,
            'images' => $params['images'] ?? null,
            'max_seconds' => self::param($params, 'maxSeconds', 'max_seconds'),
            'end_user_id' => self::param($params, 'endUserId', 'end_user_id'),
            'allowed_origin' => self::param($params, 'allowedOrigin', 'allowed_origin'),
            'providers' => self::param($params, 'providers', 'providers'),
        ];

        /** @var LiveSessionStart $start */
        $start = $this->request('POST', '/live/sessions', $body);

        return $start;
    }

    /**
     * Status and usage of a live session (id, status, kind, promptCount,
     * endReason, seconds, creditsCharged, endUserId, apiKeyId, refunded,
     * creditsRefunded, createdAt, endedAt). kind is 'garment' (live try-on)
     * or 'edit' (realtime editing), absent on sessions from before realtime
     * editing; promptCount is the prompts sent to an edit session after its
     * start. creditsCharged is what was charged; refunded is
     * true when the held credit was given back for a failed connect or
     * support refunded the session, and creditsRefunded is the credits
     * support refunded by hand (0 otherwise).
     *
     * @return LiveSession
     */
    public function getLiveSession(string $sessionId): array
    {
        /** @var LiveSession $session */
        $session = self::arrayField($this->request('GET', '/live/sessions/' . rawurlencode($sessionId)), 'session');

        return $session;
    }

    /**
     * Your API live sessions, newest first, one page at a time. Returns
     * ['sessions' => [...], 'nextCursor' => ...]; pass nextCursor as cursor
     * for the next (older) page. It is null on the last page.
     *
     * Accepts (all optional): limit (1-100, default 20), cursor (the previous
     * page's nextCursor), status ('active' or 'ended'), end_reason (e.g.
     * 'user', 'error', 'out_of_credits', 'time_limit'), api_key_id (only
     * sessions started with that key), refunded (true: only refunded
     * sessions; false doesn't filter). camelCase keys (endReason, apiKeyId)
     * work too.
     *
     * @param array<string, mixed> $params
     * @return LiveSessionPage
     */
    public function listLiveSessions(array $params = []): array
    {
        $limit = $params['limit'] ?? null;
        $query = [
            'limit' => is_int($limit) || is_string($limit) ? (string) $limit : null,
            'cursor' => $params['cursor'] ?? null,
            'status' => $params['status'] ?? null,
            'end_reason' => self::param($params, 'endReason', 'end_reason'),
            'api_key_id' => self::param($params, 'apiKeyId', 'api_key_id'),
            // refunded=false doesn't filter, so only true is sent (and as "true", not http_build_query's "1").
            'refunded' => self::param($params, 'refunded', 'refunded') === true ? 'true' : null,
        ];
        $query = array_filter($query, static fn ($v): bool => $v !== null);
        // Keys sorted: the order every TryItOn SDK sends.
        ksort($query);
        $path = '/live/sessions' . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));

        $data = $this->request('GET', $path);
        unset($data['ok']);

        /** @var LiveSessionPage $page */
        $page = $data;

        return $page;
    }

    /**
     * End a live session from your server (e.g. the user left). Idempotent.
     * Returns the ended session.
     *
     * @return LiveSession
     */
    public function stopLiveSession(string $sessionId): array
    {
        /** @var LiveSession $session */
        $session = self::arrayField(
            $this->request('POST', '/live/sessions/' . rawurlencode($sessionId) . '/stop', []),
            'session'
        );

        return $session;
    }
}
