<?php

namespace Tests\Feature;

use App\Exceptions\RegistryException;
use App\Livewire\ProviderSearch;
use App\Services\NpiRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\RegistryRecords;
use Tests\TestCase;

/** Malformed CMS records must be retryable errors, never cached rendering failures. */
class RegistryPayloadValidationTest extends TestCase
{
    use RegistryRecords;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public static function malformedFields(): iterable
    {
        foreach (['number', 'enumeration_type',
            'basic.first_name', 'basic.middle_name', 'basic.last_name', 'basic.name_suffix',
            'basic.organization_name', 'basic.credential', 'basic.status', 'basic.enumeration_date', 'basic.last_updated',
            'addresses.0.address_purpose', 'addresses.0.address_1', 'addresses.0.address_2',
            'addresses.0.city', 'addresses.0.state', 'addresses.0.postal_code', 'addresses.0.country_name',
            'addresses.0.telephone_number', 'addresses.0.fax_number',
            'taxonomies.0.desc', 'taxonomies.0.code', 'taxonomies.0.license', 'taxonomies.0.state',
            'taxonomies.0.primary'] as $path) {
            yield $path => [$path, ['unexpected']];
        }
        foreach (['basic', 'addresses', 'taxonomies', 'addresses.0', 'taxonomies.0'] as $path) {
            yield $path.' string' => [$path, 'unexpected'];
            yield $path.' empty string' => [$path, ''];
        }
        yield 'address map instead of list' => ['addresses', ['city' => 'Portland']];
        yield 'taxonomy map instead of list' => ['taxonomies', ['desc' => 'Family Medicine']];
    }

    #[DataProvider('malformedFields')]
    public function test_bad_fields_are_rejected_before_caching_and_retry_can_succeed(string $path, mixed $value): void
    {
        $bad = $this->record();
        data_set($bad, $path, $value);
        Http::fakeSequence()->push(['result_count' => 1, 'results' => [$bad]])
            ->push(['result_count' => 1, 'results' => [$this->record()]]);

        try {
            app(NpiRegistry::class)->search(['city' => 'Portland']);
            $this->fail('Malformed fields must produce a handled registry error.');
        } catch (RegistryException $exception) {
            $this->assertSame('The registry returned an unexpected response. Please try again.', $exception->getMessage());
        }

        $service = app(NpiRegistry::class);
        $this->assertSame('Jane Provider 0', $service->search(['city' => 'Portland'])['providers'][0]['name']);
        $this->assertCount(1, $service->search(['city' => 'Portland'])['providers']);
        Http::assertSentCount(2);
    }

    public function test_null_optional_sections_and_numeric_npi_remain_supported(): void
    {
        $record = ['number' => 1000000000, 'basic' => null, 'addresses' => null, 'taxonomies' => null];
        Http::fake(['*' => Http::response(['result_count' => 1, 'results' => [$record]])]);
        $provider = app(NpiRegistry::class)->find('1000000000');
        $this->assertSame('1000000000', $provider['npi']);
        $this->assertSame('Name not provided', $provider['name']);
        $this->assertSame([], $provider['addresses']);
        $this->assertSame([], $provider['taxonomies']);
    }

    public function test_pre_validation_cache_entries_are_bypassed(): void
    {
        $parameters = ['city' => 'Portland', 'limit' => 51, 'skip' => 0, 'version' => '2.1'];
        $bad = $this->record();
        $bad['basic']['first_name'] = ['unexpected'];
        Cache::put('npi:'.hash('sha256', json_encode($parameters)), [$bad], 300);
        Http::fake(['*' => Http::response(['result_count' => 1, 'results' => [$this->record()]])]);
        $this->assertSame('Jane Provider 0', app(NpiRegistry::class)->search(['city' => 'Portland'])['providers'][0]['name']);
        Http::assertSentCount(1);
    }

    public function test_search_and_detail_errors_keep_results_and_allow_retry(): void
    {
        $badName = $this->record();
        $badName['basic']['first_name'] = ['unexpected'];
        $badAddress = $this->record();
        $badAddress['addresses'][0]['address_1'] = ['unexpected'];
        Http::fakeSequence()->push(['result_count' => 1, 'results' => [$this->record()]])
            ->push(['result_count' => 1, 'results' => [$badName]])
            ->push(['result_count' => 1, 'results' => [$this->record()]])
            ->push(['result_count' => 1, 'results' => [$badAddress]])
            ->push(['result_count' => 1, 'results' => [$this->record()]]);

        Livewire::test(ProviderSearch::class)->set('filters.city', 'Portland')->call('search')
            ->set('filters.city', 'Salem')->call('search')->assertSee('unexpected response')
            ->assertSet('activeFilters.city', 'Portland')->assertCount('providers', 1)
            ->call('search')->assertSet('registryMessage', null)->assertSet('activeFilters.city', 'Salem')
            ->call('showProvider', '1000000000')->assertSee('unexpected response')
            ->assertSet('provider', null)->assertCount('providers', 1)
            ->call('showProvider', '1000000000')->assertSet('registryMessage', null)
            ->assertSee('123 Example Street')->call('backToResults')->assertCount('providers', 1);
        Http::assertSentCount(5);
    }
}
