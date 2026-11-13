<?php

namespace Tests\Feature;

use App\Data\Provider;
use App\Exceptions\RegistryException;
use App\Services\NpiRegistry;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Fixtures\RegistryRecords;
use Tests\TestCase;

/** Exercise API boundaries, including the otherwise easy-to-miss final 200 rows. */
class NpiRegistryTest extends TestCase
{
    use RegistryRecords;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_filters_are_forwarded_and_only_fifty_rows_are_exposed(): void
    {
        Http::fake(['*' => Http::response(['result_count' => 51, 'results' => $this->records(51)])]);
        $filters = ['first_name' => 'Jane', 'last_name' => 'Smith', 'number' => '1234567890', 'taxonomy_description' => 'Family Medicine', 'city' => 'Portland', 'state' => 'OR', 'postal_code' => '97201'];
        $page = app(NpiRegistry::class)->search([...$filters, 'limit' => 9999]);
        $this->assertCount(50, $page['providers']);
        $this->assertTrue($page['hasMore']);
        Http::assertSent(function ($request) use ($filters) {
            foreach ($filters as $key => $value) if ($request[$key] !== $value) return false;
            return $request['skip'] === 0 && $request['limit'] === 51 && $request['version'] === '2.1';
        });
    }

    public function test_all_twenty_four_pages_are_contiguous_and_respect_cms_limits(): void
    {
        Http::fake(function ($request) {
            $this->assertLessThanOrEqual(1000, $request['skip']);
            $this->assertLessThanOrEqual(200, $request['limit']);
            return Http::response(['result_count' => $request['limit'], 'results' => $this->records($request['limit'], $request['skip'])]);
        });
        $numbers = [];
        for ($page = 1; $page <= 24; $page++) {
            $result = app(NpiRegistry::class)->search(['last_name' => 'Smith'], $page);
            $this->assertCount(50, $result['providers']);
            $this->assertSame($page < 24, $result['hasMore']);
            $this->assertSame($page === 24, $result['atLimit']);
            $numbers = [...$numbers, ...array_column($result['providers'], 'npi')];
        }
        $this->assertSame(array_map('strval', range(1000000000, 1000001199)), $numbers);
        // The four last UI pages share one cached CMS request.
        Http::assertSentCount(21);
    }

    public function test_exactly_fifty_and_zero_results_do_not_offer_another_page(): void
    {
        Http::fakeSequence()->push(['result_count' => 50, 'results' => $this->records(50)])->push(['result_count' => 0]);
        $this->assertFalse(app(NpiRegistry::class)->search(['city' => 'Portland'])['hasMore']);
        $result = app(NpiRegistry::class)->search(['city' => 'Unknown']);
        $this->assertSame([], $result['providers']);
        $this->assertFalse($result['hasMore']);
    }

    public function test_partial_final_window_stops_at_the_last_available_record(): void
    {
        Http::fake(['*' => Http::response(['result_count' => 126, 'results' => $this->records(126, 1000)])]);
        $result = app(NpiRegistry::class)->search(['last_name' => 'Smith'], 23);
        $this->assertCount(26, $result['providers']);
        $this->assertFalse($result['hasMore']);
        $this->assertFalse($result['atLimit']);
    }

    public function test_out_of_range_page_is_rejected_without_network_traffic(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(NpiRegistry::class)->search(['city' => 'Portland'], 25);
    }

    public function test_upstream_errors_and_malformed_payloads_are_not_cached(): void
    {
        Http::fakeSequence()->push(['Errors' => [['description' => 'Invalid query']]])
            ->push('Not JSON', 200)->push([], 503)->push([], 429)
            ->push(['result_count' => 1, 'results' => [['number' => 'invalid']]])
            ->push(['result_count' => 0]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                app(NpiRegistry::class)->search(['city' => 'Portland']);
                $this->fail('An upstream failure must not look like an empty search.');
            } catch (RegistryException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        $this->assertSame([], app(NpiRegistry::class)->search(['city' => 'Portland'])['providers']);
        Http::assertSentCount(6);
    }

    public function test_connection_failure_has_a_safe_retryable_message(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $this->expectException(RegistryException::class);
        $this->expectExceptionMessage('could not be reached');
        app(NpiRegistry::class)->search(['city' => 'Portland']);
    }

    public function test_successful_lookup_is_cached_and_supports_organizations_and_missing_fields(): void
    {
        $record = ['number' => '1234567890', 'enumeration_type' => 'NPI-2', 'basic' => ['organization_name' => 'Example Clinic']];
        Http::fake(['*' => Http::response(['result_count' => 1, 'results' => [$record]])]);
        $service = app(NpiRegistry::class);
        $this->assertSame('Example Clinic', $service->find('1234567890')['name']);
        $this->assertSame('Organization', $service->find('1234567890')['type']);
        $this->assertSame('Not provided', Provider::fromRegistry($record)['specialty']);
        Http::assertSentCount(1);
    }
}
