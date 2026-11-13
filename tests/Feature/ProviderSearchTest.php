<?php

namespace Tests\Feature;

use App\Livewire\ProviderSearch;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Fixtures\RegistryRecords;
use Tests\TestCase;

/** Verify the user flow through Livewire with actual service calls and fake HTTP. */
class ProviderSearchTest extends TestCase
{
    use RegistryRecords;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_initial_page_never_queries_cms(): void
    {
        $this->get('/')->assertOk()->assertSee('Find the right provider.')->assertSee('Search providers');
        Http::assertNothingSent();
    }

    public function test_empty_state_only_and_invalid_input_do_not_query_cms(): void
    {
        Livewire::test(ProviderSearch::class)->call('search')->assertHasErrors('filters')
            ->set('filters.state', 'OR')->call('search')->assertHasErrors('filters')
            ->set('filters.number', '123')->call('search')->assertHasErrors('filters.number')
            ->set('filters.number', '')->set('filters.postal_code', 'ABC')->call('search')->assertHasErrors('filters.postal_code')
            ->set('filters.postal_code', '')->set('filters.first_name', 'J*')->call('search')->assertHasErrors('filters.first_name');
        Http::assertNothingSent();
    }

    public function test_search_normalizes_whitespace_and_zip_plus_four(): void
    {
        Http::fake(['*' => Http::response(['result_count' => 0])]);
        Livewire::test(ProviderSearch::class)->set('filters.city', ' Portland ')->set('filters.postal_code', '97201-1234')
            ->call('search')->assertHasNoErrors()->assertSee('No providers found');
        Http::assertSent(fn ($request) => $request['city'] === 'Portland' && $request['postal_code'] === '972011234');
    }

    public function test_details_and_pagination_retain_submitted_search_and_restore_results(): void
    {
        Http::fake(function ($request) {
            if (isset($request['number'])) return Http::response(['result_count' => 1, 'results' => [$this->record(50)]]);
            return Http::response(['result_count' => 51, 'results' => $this->records(51, $request['skip'])]);
        });
        Livewire::test(ProviderSearch::class)->set('filters.last_name', 'Smith')->call('search')
            ->assertCount('providers', 50)->assertSet('page', 1)->assertSet('hasMore', true)
            ->set('filters.last_name', 'Unsubmitted edit')->call('nextPage')->assertSet('page', 2)
            ->assertSet('activeFilters.last_name', 'Smith')->call('showProvider', '1000000050')
            ->assertSet('provider.npi', '1000000050')->assertSee('Addresses & contact', false)
            ->call('backToResults')->assertSet('provider', null)->assertSet('page', 2)
            ->assertCount('providers', 50)->assertDispatched('results-restored')
            ->call('previousPage')->assertSet('page', 1)
            ->call('clearSearch')->assertSet('searched', false)->assertSet('providers', [])->assertSet('filters.last_name', '');
        Http::assertSent(fn ($request) => ($request['skip'] ?? null) === 50 && $request['last_name'] === 'Smith');
    }

    public function test_failed_next_page_preserves_current_results_and_is_retryable(): void
    {
        Http::fakeSequence()->push(['result_count' => 51, 'results' => $this->records(51)])
            ->push([], 503)->push(['result_count' => 1, 'results' => [$this->record(50)]]);
        Livewire::test(ProviderSearch::class)->set('filters.city', 'Portland')->call('search')
            ->call('nextPage')->assertSet('page', 1)->assertCount('providers', 50)->assertSee('temporarily unavailable')
            ->call('nextPage')->assertSet('page', 2)->assertCount('providers', 1)->assertSet('registryMessage', null)->assertSet('hasMore', false);
    }

    public function test_missing_provider_keeps_results_available(): void
    {
        Http::fakeSequence()->push(['result_count' => 1, 'results' => [$this->record()]])->push(['result_count' => 0]);
        Livewire::test(ProviderSearch::class)->set('filters.city', 'Portland')->call('search')
            ->call('showProvider', '1000000000')->assertSet('provider', null)->assertCount('providers', 1)->assertSee('no longer available');
    }

    public function test_provider_markup_is_escaped(): void
    {
        $record = $this->record();
        $record['basic']['first_name'] = '<script>alert(1)</script>';
        Http::fake(['*' => Http::response(['result_count' => 1, 'results' => [$record]])]);
        Livewire::test(ProviderSearch::class)->set('filters.city', 'Portland')->call('search')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }
}
