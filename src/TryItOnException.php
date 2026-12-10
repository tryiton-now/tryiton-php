<?php

declare(strict_types=1);

namespace TryItOn;

/**
 * Raised for API-level errors (bad request, auth, rate limit, out of credits,
 * server error) and for runtime failures surfaced while polling a job.
 */
class TryItOnException extends \Exception
{
    /** HTTP status code, or null for a runtime (job) failure. */
    public ?int $status;

    /** The API error name, e.g. "OutOfCredits" or "ProcessingError". */
    public ?string $errorName;

    /**
     * The API's stable error code, e.g. "OUT_OF_CREDITS", or null when the response has none. Optional on the
     * wire and the same in every language: branch on it, not on the message, which may be translated. (Not
     * `$code`: \Exception already has one, an int.)
     */
    public ?string $errorCode;

    public function __construct(
        string $message,
        ?int $status = null,
        ?string $errorName = null,
        ?\Throwable $previous = null,
        ?string $errorCode = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->status = $status;
        $this->errorName = $errorName;
        $this->errorCode = $errorCode;
    }
}
