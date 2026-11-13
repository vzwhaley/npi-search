<?php

namespace App\Data;

/**
 * Read model for CMS records. Providers belong to the registry, not a local Eloquent
 * table; normalize optional fields here so Blade never depends on the raw payload.
 */
final class Provider
{
    public static function fromRegistry(array $record): array
    {
        $basic = $record['basic'] ?? [];
        $individual = ($record['enumeration_type'] ?? '') === 'NPI-1';
        $name = $individual
            ? trim(implode(' ', array_filter([$basic['first_name'] ?? '', $basic['middle_name'] ?? '', $basic['last_name'] ?? '', $basic['name_suffix'] ?? ''])))
            : ($basic['organization_name'] ?? '');
        $taxonomies = $record['taxonomies'] ?? [];
        $primary = collect($taxonomies)->firstWhere('primary', true) ?? ($taxonomies[0] ?? []);
        $addresses = $record['addresses'] ?? [];
        $practice = collect($addresses)->firstWhere('address_purpose', 'LOCATION') ?? ($addresses[0] ?? []);

        return [
            'npi' => (string) ($record['number'] ?? ''),
            'name' => $name ?: 'Name not provided',
            'credential' => $basic['credential'] ?? '',
            'type' => $individual ? 'Individual' : 'Organization',
            'status' => match ($basic['status'] ?? '') { 'A' => 'Active', 'D' => 'Deactivated', default => 'Not provided' },
            'specialty' => $primary['desc'] ?? 'Not provided',
            'city' => $practice['city'] ?? '',
            'state' => $practice['state'] ?? '',
            'postal_code' => $practice['postal_code'] ?? '',
            'phone' => $practice['telephone_number'] ?? '',
            'enumeration_date' => $basic['enumeration_date'] ?? 'Not provided',
            'last_updated' => $basic['last_updated'] ?? 'Not provided',
            'addresses' => $addresses,
            'taxonomies' => $taxonomies,
        ];
    }
}
