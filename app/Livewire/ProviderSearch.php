<?php

namespace App\Livewire;

use App\Exceptions\RegistryException;
use App\Services\NpiRegistry;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Full-page Livewire component: this is the screen's controller. It validates input,
 * coordinates the registry service, and retains results while a detail view is open.
 */
#[Layout('layouts.app')]
class ProviderSearch extends Component
{
    public array $filters = ['first_name' => '', 'last_name' => '', 'number' => '', 'taxonomy_description' => '', 'city' => '', 'state' => '', 'postal_code' => ''];

    // Lock server-owned state: browser edits must never change pagination or records.
    #[Locked] public array $activeFilters = [];
    #[Locked] public array $providers = [];
    #[Locked] public ?array $provider = null;
    #[Locked] public int $page = 1;
    #[Locked] public bool $searched = false;
    #[Locked] public bool $hasMore = false;
    #[Locked] public bool $atLimit = false;
    #[Locked] public ?string $registryMessage = null;

    public function search(NpiRegistry $registry): void
    {
        $this->resetValidation();
        $this->registryMessage = null;
        // Normalize only declared fields; validate before sending anything to CMS.
        foreach (NpiRegistry::FILTERS as $field) {
            if (is_string($this->filters[$field] ?? null)) {
                $this->filters[$field] = trim($this->filters[$field]);
            }
        }
        $this->validate([
            'filters' => ['array:'.implode(',', NpiRegistry::FILTERS)],
            'filters.first_name' => ['nullable', 'string', 'max:100'],
            'filters.last_name' => ['nullable', 'string', 'max:100'],
            'filters.number' => ['nullable', 'regex:/^\d{10}$/D'],
            'filters.taxonomy_description' => ['nullable', 'string', 'max:200'],
            'filters.city' => ['nullable', 'string', 'max:100'],
            'filters.state' => ['nullable', Rule::in(array_keys(config('npi.states')))],
            'filters.postal_code' => ['nullable', 'regex:/^\d{5}(?:-?\d{4})?$/D'],
        ], [
            'filters.number.regex' => 'Enter an NPI with exactly 10 digits.',
            'filters.postal_code.regex' => 'Enter a 5-digit ZIP or ZIP+4.',
        ]);
        $filters = array_filter($this->filters, fn ($value) => $value !== '' && $value !== null);
        if (empty(array_diff_key($filters, ['state' => true]))) {
            $this->addError('filters', 'Enter at least one search field other than state. You can combine state with any other field.');
            return;
        }
        // CMS accepts a trailing wildcard only after at least two characters.
        foreach (['first_name', 'last_name', 'taxonomy_description', 'city'] as $field) {
            $value = $filters[$field] ?? '';
            if (str_contains($value, '*') && ! preg_match('/^[^*]{2,}\*$/u', $value)) {
                $this->addError('filters.'.$field, 'Use * only at the end, after at least two characters.');
            }
        }
        if ($this->getErrorBag()->isNotEmpty() || ! $this->allowRequest()) {
            return;
        }
        if (isset($filters['postal_code'])) {
            $filters['postal_code'] = str_replace('-', '', $filters['postal_code']);
        }
        // Commit a new search only after success, preserving old results on a failure.
        try {
            $result = $registry->search($filters);
            $this->activeFilters = $filters;
            $this->provider = null;
            $this->searched = true;
            $this->applyPage($result, 1);
        } catch (RegistryException $exception) {
            $this->registryMessage = $exception->getMessage();
        }
    }

    public function nextPage(NpiRegistry $registry): void
    {
        if ($this->searched && $this->hasMore && $this->page < 24) {
            $this->loadPage($registry, $this->page + 1);
        }
    }

    public function previousPage(NpiRegistry $registry): void
    {
        if ($this->searched && $this->page > 1) {
            $this->loadPage($registry, $this->page - 1);
        }
    }

    public function showProvider(string $npi, NpiRegistry $registry): void
    {
        // Detail actions are restricted to records on the current server-owned page.
        abort_unless(in_array($npi, array_column($this->providers, 'npi'), true), 404);
        $this->registryMessage = null;
        if (! $this->allowRequest()) return;
        try {
            $this->provider = $registry->find($npi);
            if ($this->provider === null) {
                $this->registryMessage = 'This provider is no longer available in the registry.';
            } else {
                $this->dispatch('detail-opened');
            }
        } catch (RegistryException $exception) {
            $this->registryMessage = $exception->getMessage();
        }
    }

    public function backToResults(): void
    {
        $npi = $this->provider['npi'] ?? '';
        $this->provider = null;
        $this->registryMessage = null;
        $this->dispatch('results-restored', npi: $npi);
    }

    public function clearSearch(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    private function loadPage(NpiRegistry $registry, int $page): void
    {
        $this->registryMessage = null;
        if (! $this->allowRequest()) return;
        try {
            // Use submitted criteria, even if the user has edited the form since then.
            $result = $registry->search($this->activeFilters, $page);
            $this->provider = null;
            $this->applyPage($result, $page);
        } catch (RegistryException $exception) {
            $this->registryMessage = $exception->getMessage();
        }
    }

    private function applyPage(array $result, int $page): void
    {
        $this->providers = $result['providers'];
        $this->hasMore = $result['hasMore'];
        $this->atLimit = $result['atLimit'];
        $this->page = $page;
        $this->dispatch('page-loaded');
    }

    private function allowRequest(): bool
    {
        // Bound traffic from all Livewire actions, including cached requests.
        $key = 'npi-requests:'.hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($key, 60)) {
            $this->registryMessage = 'You are searching quickly. Please wait a minute and try again.';
            return false;
        }
        RateLimiter::hit($key, 60);
        return true;
    }

    public function render()
    {
        return view('livewire.provider-search', ['states' => config('npi.states')]);
    }
}
