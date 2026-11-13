<?php

namespace Tests\Feature;

use App\Livewire\ProviderSearch;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\RegistryRecords;
use Tests\TestCase;

/** Acceptance checks exercise the actual screen actions against the requested limits. */
class RequirementsAcceptanceTest extends TestCase
{
    use RegistryRecords;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public static function searchFields(): array
    {
        return [
            'first name' => [['first_name' => 'Jane']],
            'last name' => [['last_name' => 'Smith']],
            'NPI number' => [['number' => '1000000000']],
            'taxonomy description' => [['taxonomy_description' => 'Family Medicine']],
            'city' => [['city' => 'Portland']],
            // CMS rejects state alone, so verify that it reaches CMS with another field.
            'state' => [['state' => 'OR', 'last_name' => 'Smith']],
            'ZIP' => [['postal_code' => '97201']],
        ];
    }

    #[DataProvider('searchFields')]
    public function test_each_requested_field_can_drive_a_search(array $criteria): void
    {
        Http::fake(['*' => Http::response(['result_count' => 1, 'results' => [$this->record()]])]);
        $screen = Livewire::test(ProviderSearch::class);
        foreach ($criteria as $field => $value) {
            $screen->set('filters.'.$field, $value);
        }

        $screen->call('search')->assertHasNoErrors()->assertSet('searched', true)
            ->assertSet('activeFilters', $criteria)->assertCount('providers', 1);
        Http::assertSent(function ($request) use ($criteria) {
            foreach ($criteria as $field => $value) {
                if (($request[$field] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        });
        Http::assertSentCount(1);
    }

    public function test_fifty_first_match_is_on_next_page_and_details_preserve_that_page(): void
    {
        Http::fake(function ($request) {
            if (isset($request['number'])) {
                return Http::response(['result_count' => 1, 'results' => [$this->record(50)]]);
            }
            $skip = $request['skip'];
            $count = min($request['limit'], 51 - $skip);

            return Http::response(['result_count' => $count, 'results' => $this->records($count, $skip)]);
        });

        Livewire::test(ProviderSearch::class)->set('filters.last_name', 'Smith')->call('search')
            ->assertCount('providers', 50)->assertSet('hasMore', true)
            ->call('nextPage')->assertSet('page', 2)->assertCount('providers', 1)
            ->assertSet('providers.0.npi', '1000000050')->assertSet('hasMore', false)
            ->call('showProvider', '1000000050')->assertSee('123 Example Street')
            ->assertSee('https://npiregistry.cms.hhs.gov/provider-view/1000000050', false)
            ->call('backToResults')->assertSet('provider', null)->assertSet('page', 2)
            ->assertSet('filters.last_name', 'Smith')->assertSet('providers.0.npi', '1000000050')
            ->call('previousPage')->assertSet('page', 1)->assertCount('providers', 50);
    }

    public function test_screen_stops_at_1200_even_when_more_records_exist_and_new_search_resets_page(): void
    {
        Http::fake(function ($request) {
            // Simulate 1,201 matches so the cap, rather than exhaustion, stops paging.
            $count = min($request['limit'], 1201 - $request['skip']);

            return Http::response(['result_count' => $count, 'results' => $this->records($count, $request['skip'])]);
        });

        $screen = Livewire::test(ProviderSearch::class)->set('filters.last_name', 'Smith')->call('search');
        $seen = array_column($screen->get('providers'), 'npi');
        for ($page = 2; $page <= 24; $page++) {
            $screen->call('nextPage')->assertSet('page', $page)->assertCount('providers', 50);
            $seen = [...$seen, ...array_column($screen->get('providers'), 'npi')];
        }

        $this->assertCount(1200, array_unique($seen));
        $this->assertSame('1000001199', end($seen));
        $screen->assertSet('hasMore', false)->assertSet('atLimit', true)
            ->assertSee('You have reached the 1,200-result limit.')
            ->call('nextPage')->assertSet('page', 24)->assertCount('providers', 50);
        Http::assertSentCount(21);

        $screen->set('filters.last_name', 'Jones')->call('search')
            ->assertSet('page', 1)->assertSet('atLimit', false)->assertSet('hasMore', true)
            ->assertSet('activeFilters.last_name', 'Jones');
    }
}
