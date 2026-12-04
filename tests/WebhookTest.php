<?php

declare(strict_types=1);

namespace TryItOn\Tests;

use PHPUnit\Framework\TestCase;
use TryItOn\TryItOnException;
use TryItOn\Webhook;

/**
 * Runs the shared webhook verification cases (tests/fixtures/webhook-cases.json) against Webhook::verify().
 *
 * The fixture is generated: edit tryiton/backend/api-contract/webhook-cases.json and run
 * `node tryiton-sdk/sync-contract.mjs`.
 */
final class WebhookTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private static $fixture;

    /**
     * @return array<string, mixed>
     */
    private static function fixture(): array
    {
        if (self::$fixture === null) {
            $json = file_get_contents(__DIR__ . '/fixtures/webhook-cases.json');
            self::assertIsString($json, 'Could not read tests/fixtures/webhook-cases.json.');
            self::$fixture = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }

        return self::$fixture;
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function cases(): iterable
    {
        foreach (self::fixture()['cases'] as $case) {
            yield $case['name'] => [$case];
        }
    }

    public function testErrorNameMatchesTheContract(): void
    {
        self::assertSame(self::fixture()['errorName'], Webhook::VERIFICATION_FAILED);
    }

    /**
     * @dataProvider cases
     * @param array<string, mixed> $case
     */
    public function testContractCase(array $case): void
    {
        $now = (new \DateTimeImmutable())->setTimestamp($case['now']);
        if ($case['expect'] === 'event') {
            self::assertSame($case['event'], Webhook::verify($case['payload'], $case['headers'], $case['secret'], Webhook::DEFAULT_TOLERANCE_SECONDS, $now));

            return;
        }

        try {
            Webhook::verify($case['payload'], $case['headers'], $case['secret'], Webhook::DEFAULT_TOLERANCE_SECONDS, $now);
            self::fail('Expected a TryItOnException.');
        } catch (TryItOnException $e) {
            self::assertSame(self::fixture()['errorName'], $e->errorName);
            self::assertNull($e->status);
        }
    }

    public function testServerArrayHeaders(): void
    {
        $case = self::fixture()['cases'][0];
        $server = [];
        foreach ($case['headers'] as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $now = (new \DateTimeImmutable())->setTimestamp($case['now']);

        self::assertSame($case['event'], Webhook::verify($case['payload'], $server, $case['secret'], Webhook::DEFAULT_TOLERANCE_SECONDS, $now));
    }

    public function testToleranceSeconds(): void
    {
        $case = self::fixture()['cases'][0];
        $later = (new \DateTimeImmutable())->setTimestamp($case['now'] + 120);

        $this->expectException(TryItOnException::class);
        Webhook::verify($case['payload'], $case['headers'], $case['secret'], 60, $later);
    }
}
