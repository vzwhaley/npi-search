<?php

namespace App\Services;

use App\Data\Provider;
use App\Exceptions\RegistryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** The single backend boundary for all CMS traffic, caching, and API error handling. */
class NpiRegistry
{
    public const PAGE_SIZE = 50;
    public const MAX_RESULTS = 1200;
    public const FILTERS = ['first_name', 'last_name', 'number', 'taxonomy_description', 'city', 'state', 'postal_code'];

    public function search(array $filters, int $page = 1): array
    {
        if ($page < 1 || $page > self::MAX_RESULTS / self::PAGE_SIZE) {
            throw new InvalidArgumentException('Search pages must be between 1 and 24.');
        }

        // Never forward arbitrary client parameters or allow overrides of API limits.
        $filters = array_filter(array_intersect_key($filters, array_flip(self::FILTERS)), fn ($value) => $value !== '');
        $offset = ($page - 1) * self::PAGE_SIZE;
        // CMS caps skip at 1000. Pages 21–24 slice the same cached final 200 records.
        // Earlier pages ask for one extra row to know whether Next should be shown.
        $skip = min($offset, 1000);
        $limit = $offset >= 1000 ? 200 : self::PAGE_SIZE + 1;
        $records = $this->request([...$filters, 'limit' => $limit, 'skip' => $skip]);
        $start = $offset - $skip;

        return [
            'providers' => array_map(Provider::fromRegistry(...), array_slice($records, $start, self::PAGE_SIZE)),
            'hasMore' => $page < 24 && count($records) > $start + self::PAGE_SIZE,
            // The API provides a returned count, not the total number of matches.
            'atLimit' => $page === 24 && count($records) === 200,
        ];
    }

    public function find(string $npi): ?array
    {
        if (! preg_match('/^\d{10}$/D', $npi)) {
            throw new InvalidArgumentException('An NPI must contain exactly 10 digits.');
        }

        $records = $this->request(['number' => $npi, 'limit' => 1]);

        return isset($records[0]) ? Provider::fromRegistry($records[0]) : null;
    }

    private function request(array $parameters): array
    {
        $parameters['version'] = config('npi.version');
        ksort($parameters);
        // Bypass older entries that were cached without nested-field validation.
        $key = 'npi:v2:'.hash('sha256', json_encode($parameters));

        // Only successful payloads are cached in MySQL; failures remain retryable.
        return Cache::remember($key, config('npi.cache_seconds'), function () use ($parameters) {
            try {
                $response = Http::acceptJson()->connectTimeout(5)->timeout(config('npi.timeout'))
                    ->get(config('npi.url'), $parameters);
            } catch (ConnectionException $exception) {
                throw new RegistryException('The NPI registry could not be reached. Please try again.', previous: $exception);
            }

            if (! $response->successful()) {
                throw new RegistryException($response->status() === 429
                    ? 'The NPI registry is busy. Please wait a moment and try again.'
                    : 'The NPI registry is temporarily unavailable. Please try again.');
            }

            $payload = $response->json();
            // CMS validation errors can arrive with HTTP 200; they are not empty results.
            if (is_array($payload) && ! empty($payload['Errors'])) {
                throw new RegistryException('The registry could not accept these search criteria. Check your entries and try a more specific search.');
            }
            if (! is_array($payload) || ! isset($payload['result_count']) || ! is_numeric($payload['result_count'])
                || ((int) $payload['result_count'] > 0 && ! is_array($payload['results'] ?? null))) {
                throw new RegistryException('The registry returned an unexpected response. Please try again.');
            }

            $records = $payload['results'] ?? [];
            $this->validateRecords($records);

            return $records;
        });
    }

    /** Reject malformed data before caching, including fields rendered only in details. */
    private function validateRecords(mixed $records): void
    {
        if (! is_array($records) || ! array_is_list($records)) {
            throw new RegistryException('The registry returned an unexpected response. Please try again.');
        }
        foreach ($records as $record) {
            if (! $this->validRecord($record)) {
                throw new RegistryException('The registry returned an unexpected response. Please try again.');
            }
        }
    }

    /** Type-check the raw JSON without casting arrays or accepting empty scalar containers. */
    private function validRecord(mixed $record): bool
    {
        if (! is_array($record)
            || (! is_string($record['number'] ?? null) && ! is_int($record['number'] ?? null))
            || ! preg_match('/^\d{10}$/D', (string) $record['number'])
            || (isset($record['enumeration_type']) && ! is_string($record['enumeration_type']))) {
            return false;
        }

        // Missing/null optional values use the read model's fallbacks. Unknown CMS
        // fields are permitted; only fields consumed by this application are typed.
        foreach ([
            'basic' => ['first_name', 'middle_name', 'last_name', 'name_suffix', 'organization_name', 'credential', 'status', 'enumeration_date', 'last_updated'],
            'addresses' => ['address_purpose', 'address_1', 'address_2', 'city', 'state', 'postal_code', 'country_name', 'telephone_number', 'fax_number'],
            'taxonomies' => ['desc', 'code', 'license', 'state'],
        ] as $section => $fields) {
            $value = $record[$section] ?? [];
            if (! is_array($value) || ($section !== 'basic' && ! array_is_list($value))) {
                return false;
            }
            foreach ($section === 'basic' ? [$value] : $value as $entry) {
                if (! is_array($entry)) {
                    return false;
                }
                foreach ($fields as $field) {
                    if (isset($entry[$field]) && ! is_string($entry[$field])) {
                        return false;
                    }
                }
                if ($section === 'taxonomies' && isset($entry['primary']) && ! is_bool($entry['primary'])) {
                    return false;
                }
            }
        }

        return true;
    }
}
