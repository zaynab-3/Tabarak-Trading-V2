<?php

namespace Tests\Feature\Admin;

use App\Services\Imports\GeminiVisionRetry;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class GeminiVisionRetryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
    }

    public function test_successful_request_is_not_repeated(): void
    {
        Http::fake(['example.test/*' => Http::response([], 200)]);
        $this->assertSame(200, $this->send()->status());
        Http::assertSentCount(1);
    }

    public function test_temporary_overload_recovers_on_third_attempt(): void
    {
        Http::fake(['example.test/*' => Http::sequence()
            ->push([], 503)->push([], 503)->push([], 200)]);
        $this->assertSame(200, $this->send()->status());
        Http::assertSentCount(3);
    }

    public function test_persistent_overload_stops_after_three_attempts(): void
    {
        Http::fake(['example.test/*' => Http::response([], 503)]);
        $this->assertSame(503, $this->send()->status());
        Http::assertSentCount(3);
    }

    public function test_quota_and_client_errors_are_not_retried(): void
    {
        Http::fake(['example.test/*' => Http::sequence()
            ->push([], 429)->push([], 401)->push([], 400)]);
        foreach ([429, 401, 400] as $status) {
            $this->assertSame($status, $this->send()->status());
        }
        Http::assertSentCount(3);
    }

    public function test_retry_does_not_exceed_the_time_budget(): void
    {
        Http::fake(['example.test/*' => Http::response([], 503)]);
        $this->assertSame(503, $this->send(1)->status());
        Http::assertSentCount(1);
    }

    private function send(int $budget = 90): \Illuminate\Http\Client\Response
    {
        return app(GeminiVisionRetry::class)->send(
            fn (int $timeout) => Http::timeout($timeout)->post('https://example.test/vision'),
            $budget,
        );
    }
}
