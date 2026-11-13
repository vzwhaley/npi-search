<?php

namespace Tests\Fixtures;

/** Deterministic synthetic providers keep tests independent of CMS availability. */
trait RegistryRecords
{
    protected function record(int $index = 0): array
    {
        return [
            'number' => (string) (1000000000 + $index),
            'enumeration_type' => 'NPI-1',
            'basic' => ['first_name' => 'Jane', 'last_name' => 'Provider '.$index, 'credential' => 'MD', 'status' => 'A', 'enumeration_date' => '2010-01-01', 'last_updated' => '2026-01-01'],
            'taxonomies' => [['desc' => 'Family Medicine', 'code' => '207Q00000X', 'primary' => true, 'license' => 'TEST123', 'state' => 'OR']],
            'addresses' => [['address_purpose' => 'LOCATION', 'address_1' => '123 Example Street', 'city' => 'PORTLAND', 'state' => 'OR', 'postal_code' => '97201', 'telephone_number' => '555-0100']],
        ];
    }

    protected function records(int $count, int $start = 0): array
    {
        return array_map(fn ($index) => $this->record($index), range($start, $start + $count - 1));
    }
}
