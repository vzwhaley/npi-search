{{-- Alpine only manages focus; search, pagination, and provider requests run in PHP. --}}
<main id="main" class="shell" x-data
    x-on:page-loaded.window="$nextTick(() => $refs.resultsHeading?.focus())"
    x-on:detail-opened.window="$nextTick(() => $refs.detailHeading?.focus())"
    x-on:results-restored.window="$nextTick(() => document.getElementById('provider-' + $event.detail.npi)?.focus())">
    <section class="intro" aria-labelledby="page-title">
        <p class="eyebrow">THE NATIONAL PROVIDER IDENTIFIER DIRECTORY</p>
        <h1 id="page-title">Find the right provider.</h1>
        <p>Search the NPI registry for healthcare providers across the United States.</p>
    </section>

    <div class="workspace">
        {{-- The form is deferred until submit, avoiding API calls on every keystroke. --}}
        <aside class="search-panel" aria-labelledby="search-title">
            <div class="panel-heading"><span class="section-icon" aria-hidden="true">⌕</span><h2 id="search-title">Search providers</h2></div>
            <p class="muted form-intro">Start with a name, specialty, or location.</p>
            <form wire:submit="search">
                <fieldset wire:loading.attr="disabled"><legend class="sr-only">Provider search criteria</legend>
                    <div class="form-row">
                        <div class="field"><label for="first_name">First name</label><input id="first_name" wire:model="filters.first_name" placeholder="e.g. Jane" maxlength="100" autocomplete="off" @error('filters.first_name') aria-invalid="true" aria-describedby="first-name-error" @enderror>@error('filters.first_name')<p id="first-name-error" class="field-error">{{ $message }}</p>@enderror</div>
                        <div class="field"><label for="last_name">Last name</label><input id="last_name" wire:model="filters.last_name" placeholder="e.g. Smith" maxlength="100" autocomplete="off" @error('filters.last_name') aria-invalid="true" aria-describedby="last-name-error" @enderror>@error('filters.last_name')<p id="last-name-error" class="field-error">{{ $message }}</p>@enderror</div>
                    </div>
                    <div class="field"><label for="number">NPI number</label><input id="number" wire:model="filters.number" placeholder="10-digit identifier" inputmode="numeric" maxlength="10" @error('filters.number') aria-invalid="true" aria-describedby="number-error" @enderror>@error('filters.number')<p id="number-error" class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="taxonomy_description">Taxonomy / specialty</label><input id="taxonomy_description" wire:model="filters.taxonomy_description" placeholder="e.g. Family Medicine" maxlength="200" @error('filters.taxonomy_description') aria-invalid="true" aria-describedby="taxonomy-error" @enderror>@error('filters.taxonomy_description')<p id="taxonomy-error" class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="form-divider"><span>LOCATION</span></div>
                    <div class="field"><label for="city">City</label><input id="city" wire:model="filters.city" placeholder="e.g. Portland" maxlength="100" @error('filters.city') aria-invalid="true" aria-describedby="city-error" @enderror>@error('filters.city')<p id="city-error" class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="form-row">
                        <div class="field"><label for="state">State</label><select id="state" wire:model="filters.state" @error('filters.state') aria-invalid="true" aria-describedby="state-error" @enderror><option value="">Any state</option>@foreach($states as $code => $name)<option value="{{ $code }}">{{ $code }} — {{ $name }}</option>@endforeach</select>@error('filters.state')<p id="state-error" class="field-error">{{ $message }}</p>@enderror</div>
                        <div class="field"><label for="postal_code">ZIP code</label><input id="postal_code" wire:model="filters.postal_code" placeholder="e.g. 97201" inputmode="numeric" maxlength="10" @error('filters.postal_code') aria-invalid="true" aria-describedby="zip-error" @enderror>@error('filters.postal_code')<p id="zip-error" class="field-error">{{ $message }}</p>@enderror</div>
                    </div>
                    @error('filters')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    <button type="submit" class="button primary search-button"><span aria-hidden="true">⌕</span> Search registry <span aria-hidden="true">→</span></button>
                    <button type="button" class="button clear-button" wire:click="clearSearch">Clear all filters</button>
                </fieldset>
            </form>
            <div class="search-tip"><span aria-hidden="true">ⓘ</span><p>For a broader search, add <strong>*</strong> after two or more letters, like <strong>Jo*</strong>. State requires another search field.</p></div>
        </aside>

        <section class="results-panel" aria-label="Provider results" wire:loading.attr="aria-busy">
            {{-- Loading and errors remain visible without discarding a successful search. --}}
            <div class="loading-bar" wire:loading role="status"><span class="spinner" aria-hidden="true"></span> Loading provider information…</div>
            @if($registryMessage)<div class="alert" role="alert">{{ $registryMessage }} @if($searched) Your previous search results are retained. @endif</div>@endif

            @if($provider)
                {{-- A detail view preserves the page and filters; Back restores row focus. --}}
                <div class="details" wire:key="detail-{{ $provider['npi'] }}">
                    <button type="button" class="back-button" wire:click="backToResults" wire:loading.attr="disabled">← Back to search results</button>
                    <div class="detail-header"><span class="provider-avatar large" aria-hidden="true">{{ mb_substr($provider['name'], 0, 1) }}</span><div><p class="eyebrow">{{ $provider['type'] }} PROVIDER</p><h2 tabindex="-1" x-ref="detailHeading">{{ $provider['name'] }}</h2><p class="muted">{{ $provider['credential'] }} <span class="badge">{{ $provider['status'] }}</span></p></div></div>
                    <dl class="detail-facts"><div><dt>NPI number</dt><dd class="mono">{{ $provider['npi'] }}</dd></div><div><dt>Primary specialty</dt><dd>{{ $provider['specialty'] }}</dd></div><div><dt>Enumeration date</dt><dd>{{ $provider['enumeration_date'] }}</dd></div><div><dt>Last updated</dt><dd>{{ $provider['last_updated'] }}</dd></div></dl>
                    <h3 class="detail-section-title">Addresses & contact</h3>
                    <div class="address-grid">@forelse($provider['addresses'] as $address)<section class="address-card"><h4>{{ ($address['address_purpose'] ?? '') === 'LOCATION' ? 'Practice location' : 'Mailing address' }}</h4><address>{{ $address['address_1'] ?? '' }}<br>@if(!empty($address['address_2'])){{ $address['address_2'] }}<br>@endif{{ $address['city'] ?? '' }}, {{ $address['state'] ?? '' }} {{ $address['postal_code'] ?? '' }}<br>{{ $address['country_name'] ?? '' }}</address><p><span class="muted">Phone</span><br>{{ $address['telephone_number'] ?? 'Not provided' }}</p>@if(!empty($address['fax_number']))<p><span class="muted">Fax</span><br>{{ $address['fax_number'] }}</p>@endif</section>@empty<p class="muted">No addresses provided.</p>@endforelse</div>
                    <h3 class="detail-section-title">Taxonomies & licenses</h3>
                    @forelse($provider['taxonomies'] as $taxonomy)<div class="taxonomy"><div><strong>{{ $taxonomy['desc'] ?? 'Not provided' }}</strong>@if($taxonomy['primary'] ?? false)<span class="badge">Primary</span>@endif<p class="muted">Taxonomy {{ $taxonomy['code'] ?? 'Not provided' }}</p></div><p>License {{ $taxonomy['license'] ?? 'Not provided' }}<br><span class="muted">{{ $taxonomy['state'] ?? '' }}</span></p></div>@empty<p class="muted">No taxonomies provided.</p>@endforelse
                    <a class="button secondary official-link" href="https://npiregistry.cms.hhs.gov/provider-view/{{ $provider['npi'] }}" target="_blank" rel="noopener noreferrer">View full CMS record ↗<span class="sr-only"> (opens in a new tab)</span></a>
                </div>
            @else
                <div class="results-heading"><div><p class="eyebrow">PROVIDER DIRECTORY</p><h2 tabindex="-1" x-ref="resultsHeading">{{ $searched ? 'Search results' : 'Your search starts here' }}</h2></div><span class="subtle-badge">50 per page</span></div>
                @if($searched)
                    {{-- Show submitted filters so edited draft fields cannot mislabel old results. --}}
                    <div class="active-filters" aria-label="Current result filters">@foreach($activeFilters as $field => $value)<span>{{ ['first_name'=>'First name','last_name'=>'Last name','number'=>'NPI','taxonomy_description'=>'Specialty','city'=>'City','state'=>'State','postal_code'=>'ZIP'][$field] }}: <strong>{{ $value }}</strong></span>@endforeach</div>
                    @if(count($providers))
                        <div class="result-summary" role="status">Showing {{ ($page - 1) * 50 + 1 }}–{{ ($page - 1) * 50 + count($providers) }} <span>· Select a provider to view details</span></div>
                        <div class="table-scroll"><table><caption class="sr-only">Matching providers, page {{ $page }}</caption><thead><tr><th scope="col">Provider / NPI</th><th scope="col">Specialty</th><th scope="col">Location</th><th scope="col"><span class="sr-only">View details</span></th></tr></thead><tbody>
                        @foreach($providers as $record)
                            <tr wire:key="provider-{{ $record['npi'] }}"><td><div class="provider-cell"><span class="provider-avatar" aria-hidden="true">{{ mb_substr($record['name'], 0, 1) }}</span><div><button id="provider-{{ $record['npi'] }}" class="provider-name" type="button" wire:click="showProvider('{{ $record['npi'] }}')" wire:loading.attr="disabled">{{ $record['name'] }}@if($record['credential'])<span class="credential">, {{ $record['credential'] }}</span>@endif</button><p class="mono">{{ $record['npi'] }} <span class="provider-type">{{ $record['type'] }}</span></p></div></div></td><td>{{ $record['specialty'] }}</td><td>{{ $record['city'] ?: 'Not provided' }}{{ $record['state'] ? ', '.$record['state'] : '' }}<span class="zip">{{ $record['postal_code'] }}</span></td><td><button type="button" class="row-arrow" wire:click="showProvider('{{ $record['npi'] }}')" wire:loading.attr="disabled" aria-label="View details for {{ $record['name'] }}">↗</button></td></tr>
                        @endforeach
                        </tbody></table></div>
                    @else
                        <div class="empty-state"><div class="empty-icon" aria-hidden="true">⌕</div><h3>No providers found</h3><p>Try fewer filters, check the spelling, or broaden your search with a trailing *.</p></div>
                    @endif
                    <nav class="pagination" aria-label="Search result pages"><span>Page {{ $page }} <span class="muted">· Up to 1,200 results</span></span><div><button class="button secondary" type="button" wire:click="previousPage" wire:loading.attr="disabled" @disabled($page === 1)>← Previous</button><button class="button secondary" type="button" wire:click="nextPage" wire:loading.attr="disabled" @disabled(!$hasMore)>Next →</button></div></nav>
                    @if($atLimit)<p class="limit-note" role="status">You have reached the 1,200-result limit. Narrow your search to find more specific matches.</p>@elseif(!$hasMore && count($providers))<p class="limit-note">End of available results for this search.</p>@endif
                @else
                    <div class="empty-state initial"><div class="directory-illustration" aria-hidden="true"><span class="illustration-cross">+</span><div class="illustration-line wide"></div><div class="illustration-line"></div><div class="illustration-bottom"><span></span><span></span><span></span></div><span class="illustration-search">⌕</span></div><h3>A clearer view of provider information.</h3><p>Enter a name, NPI number, specialty, or location.<br>We’ll find matching records in the national registry.</p><div class="empty-features"><span>Public registry data</span><span>Individual & organization providers</span></div></div>
                @endif
            @endif
            <div class="source-note"><span aria-hidden="true">ⓘ</span> Registry information is supplied by providers to NPPES. An NPI does not verify licensure or credentials.</div>
        </section>
    </div>
</main>
