@php
    $addrPrefix = $prefix ?? 'ph';
    $recNameVal = old('recipient_name', $savedAddress?->recipient_name ?? auth()->user()->display_name);
    $recPhoneVal = old('recipient_phone', $savedAddress?->recipient_phone ?? auth()->user()->phone);
    $rawStreet = (string) old('street_address', $savedAddress?->street_address ?? '');
    $splitParts = str_contains($rawStreet, ', ') ? explode(', ', $rawStreet, 2) : ['', $rawStreet];
    $houseLotVal = old('house_lot', $splitParts[0]);
    $streetNameVal = old('street_name', $splitParts[1]);
    $provinceVal = old('province', $savedAddress?->province ?? '');
    $cityVal = old('city', $savedAddress?->city ?? '');
    $barangayVal = old('barangay', $savedAddress?->barangay ?? '');
    $postalVal = old('postal_code', $savedAddress?->postal_code ?? '');
    $deliveryNoteVal = old('delivery_note', $savedAddress?->delivery_note ?? '');
@endphp

<div class="ph-address-widget" data-ph-address>
    <div class="admin-form-grid">
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-rec-name">Recipient full name</label>
            <input id="{{ $addrPrefix }}-rec-name" name="recipient_name" type="text" maxlength="100"
                   value="{{ $recNameVal }}" required>
        </div>
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-rec-phone">Philippine mobile number</label>
            <div class="phone-input-wrap">
                <span class="phone-prefix">+63</span>
                <input id="{{ $addrPrefix }}-rec-phone" name="recipient_phone" type="tel" inputmode="numeric"
                       pattern="9[0-9]{9}" maxlength="10" placeholder="9XXXXXXXXX"
                       value="{{ \App\Support\PhoneHelper::toTenDigits($recPhoneVal) }}" required>
            </div>
        </div>
    </div>

    <div class="admin-form-grid">
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-province">Province / Metro Area</label>
            <select id="{{ $addrPrefix }}-province-select" class="ph-select" aria-label="Select Province or Metro Area">
                <option value="">Loading provinces...</option>
            </select>
            <input id="{{ $addrPrefix }}-province" name="province" type="text" maxlength="100"
                   value="{{ $provinceVal }}" placeholder="Type province if offline" required class="ph-fallback-input" hidden>
        </div>

        <div class="ui-field">
            <label for="{{ $addrPrefix }}-city">City / Municipality</label>
            <select id="{{ $addrPrefix }}-city-select" class="ph-select" aria-label="Select City or Municipality" disabled>
                <option value="">Select province first</option>
            </select>
            <input id="{{ $addrPrefix }}-city" name="city" type="text" maxlength="100"
                   value="{{ $cityVal }}" placeholder="Type city if offline" required class="ph-fallback-input" hidden>
        </div>
    </div>

    <div class="admin-form-grid">
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-barangay">Barangay</label>
            <select id="{{ $addrPrefix }}-barangay-select" class="ph-select" aria-label="Select Barangay" disabled>
                <option value="">Select city first</option>
            </select>
            <input id="{{ $addrPrefix }}-barangay" name="barangay" type="text" maxlength="100"
                   value="{{ $barangayVal }}" placeholder="Type barangay if offline" required class="ph-fallback-input" hidden>
        </div>

        <div class="ui-field">
            <label for="{{ $addrPrefix }}-postal">Postal Code</label>
            <input id="{{ $addrPrefix }}-postal" name="postal_code" type="text" maxlength="20"
                   placeholder="e.g. 7000" value="{{ $postalVal }}" required>
        </div>
    </div>

    <div class="admin-form-grid">
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-house-lot">House / Unit / Lot / Bldg No.</label>
            <input id="{{ $addrPrefix }}-house-lot" name="house_lot" type="text" maxlength="80"
                   placeholder="e.g. Lot 4 Blk 2 / Unit 3B" value="{{ $houseLotVal }}">
        </div>
        <div class="ui-field">
            <label for="{{ $addrPrefix }}-street">Street / Subdivision</label>
            <input id="{{ $addrPrefix }}-street" name="street_name" type="text" maxlength="170"
                   placeholder="e.g. 123 Rider Ave" value="{{ $streetNameVal }}" required>
        </div>
    </div>
    <div class="ui-field">
        <label for="{{ $addrPrefix }}-delivery-note">Delivery note (optional)</label>
        <textarea id="{{ $addrPrefix }}-delivery-note" name="delivery_note" maxlength="255"
                  rows="3" placeholder="Add delivery instructions (255 characters max)">{{ $deliveryNoteVal }}</textarea>
    </div>
    <input type="hidden" name="street_address" id="{{ $addrPrefix }}-street-combined" value="{{ $rawStreet }}">
</div>

@once
@push('scripts')
<script>
(() => {
    const API = 'https://psgc.gitlab.io/api';
    const POSTAL_HINTS = {
        'zamboanga city': '7000',
        'city of manila': '1000',
        'quezon city': '1100',
        'city of makati': '1200',
        'city of pasig': '1600',
        'city of taguig': '1630',
        'cebu city': '6000',
        'davao city': '8000',
    };

    document.querySelectorAll('[data-ph-address]').forEach(async (widget) => {
        const provSelect = widget.querySelector('[id$="-province-select"]');
        const citySelect = widget.querySelector('[id$="-city-select"]');
        const brgySelect = widget.querySelector('[id$="-barangay-select"]');
        const provInput = widget.querySelector('[name="province"]');
        const cityInput = widget.querySelector('[name="city"]');
        const brgyInput = widget.querySelector('[name="barangay"]');
        const postalInput = widget.querySelector('[name="postal_code"]');
        const houseInput = widget.querySelector('[name="house_lot"]');
        const streetInput = widget.querySelector('[name="street_name"]');
        const combinedInput = widget.querySelector('[name="street_address"]');

        function syncCombinedStreet() {
            const h = (houseInput?.value || '').trim();
            const s = (streetInput?.value || '').trim();
            if (combinedInput) {
                combinedInput.value = h && s ? `${h}, ${s}` : (s || h);
            }
        }
        houseInput?.addEventListener('input', syncCombinedStreet);
        streetInput?.addEventListener('input', syncCombinedStreet);
        syncCombinedStreet();

        function enableFallback() {
            [provSelect, citySelect, brgySelect].forEach(el => { if (el) el.hidden = true; });
            [provInput, cityInput, brgyInput].forEach(el => { if (el) el.hidden = false; });
        }

        try {
            const [provinces, ncrCities, zamboangaCities] = await Promise.all([
                fetch(`${API}/provinces.json`).then(r => r.json()),
                fetch(`${API}/regions/130000000/cities-municipalities.json`).then(r => r.json()),
                fetch(`${API}/regions/090000000/cities-municipalities.json`).then(r => r.json()),
            ]);

            const areas = [
                { code: 'NCR', name: 'Metro Manila (NCR)', type: 'ncr', cities: ncrCities },
                ...provinces
                    .sort((a, b) => a.name.localeCompare(b.name))
                    .map(p => ({ code: p.code, name: p.name, type: 'province' })),
            ];

            function formatCityName(name) {
                if (/^city of zamboanga$/i.test(name)) return 'Zamboanga City';
                return name;
            }

            provSelect.replaceChildren(new Option('Select province / metro area', ''));
            areas.forEach(a => {
                const opt = new Option(a.name, a.name);
                opt.dataset.code = a.code;
                opt.dataset.type = a.type;
                provSelect.append(opt);
            });

            async function loadCities(areaOpt, preselectCity = '', preselectBrgy = '') {
                citySelect.disabled = true;
                brgySelect.disabled = true;
                citySelect.replaceChildren(new Option('Loading cities...', ''));
                brgySelect.replaceChildren(new Option('Select city first', ''));

                if (!areaOpt || !areaOpt.dataset.code) {
                    citySelect.replaceChildren(new Option('Select province first', ''));
                    return;
                }

                const area = areas.find(a => a.code === areaOpt.dataset.code);
                let cities = [];
                if (area?.cities) {
                    cities = area.cities;
                } else {
                    cities = await fetch(`${API}/provinces/${areaOpt.dataset.code}/cities-municipalities.json`).then(r => r.json());
                    if (areaOpt.value.toLowerCase() === 'zamboanga del sur') {
                        const zc = zamboangaCities.filter(c => c.name.toLowerCase().includes('zamboanga'));
                        zc.forEach(item => {
                            if (!cities.some(c => c.code === item.code)) cities.push(item);
                        });
                    }
                }
                cities.sort((a, b) => formatCityName(a.name).localeCompare(formatCityName(b.name)));

                citySelect.replaceChildren(new Option('Select city / municipality', ''));
                cities.forEach(c => {
                    const label = formatCityName(c.name);
                    const opt = new Option(label, label);
                    opt.dataset.code = c.code;
                    citySelect.append(opt);
                });
                citySelect.disabled = false;

                if (preselectCity) {
                    const match = Array.from(citySelect.options).find(o => o.value.toLowerCase() === preselectCity.toLowerCase());
                    if (match) {
                        citySelect.value = match.value;
                        cityInput.value = match.value;
                        await loadBarangays(match, preselectBrgy);
                    }
                }
            }

            async function loadBarangays(cityOpt, preselectBrgy = '') {
                brgySelect.disabled = true;
                brgySelect.replaceChildren(new Option('Loading barangays...', ''));
                if (!cityOpt || !cityOpt.dataset.code) {
                    brgySelect.replaceChildren(new Option('Select city first', ''));
                    return;
                }

                const hint = POSTAL_HINTS[cityOpt.value.toLowerCase()];
                if (hint && postalInput && !postalInput.value) {
                    postalInput.value = hint;
                }

                const brgys = await fetch(`${API}/cities-municipalities/${cityOpt.dataset.code}/barangays.json`).then(r => r.json());
                brgys.sort((a, b) => a.name.localeCompare(b.name));

                brgySelect.replaceChildren(new Option('Select barangay', ''));
                brgys.forEach(b => brgySelect.append(new Option(b.name, b.name)));
                brgySelect.disabled = false;

                if (preselectBrgy) {
                    const match = Array.from(brgySelect.options).find(o => o.value.toLowerCase() === preselectBrgy.toLowerCase());
                    if (match) {
                        brgySelect.value = match.value;
                        brgyInput.value = match.value;
                    }
                }
            }

            provSelect.addEventListener('change', () => {
                const selectedOpt = provSelect.selectedOptions[0];
                provInput.value = provSelect.value;
                cityInput.value = '';
                brgyInput.value = '';
                loadCities(selectedOpt);
            });

            citySelect.addEventListener('change', () => {
                const selectedOpt = citySelect.selectedOptions[0];
                cityInput.value = citySelect.value;
                brgyInput.value = '';
                loadBarangays(selectedOpt);
            });

            brgySelect.addEventListener('change', () => {
                brgyInput.value = brgySelect.value;
            });

            if (provInput.value) {
                const matchProv = Array.from(provSelect.options).find(o => o.value.toLowerCase() === provInput.value.toLowerCase());
                if (matchProv) {
                    provSelect.value = matchProv.value;
                    await loadCities(matchProv, cityInput.value, brgyInput.value);
                }
            }
        } catch (err) {
            enableFallback();
        }
    });
})();
</script>
@endpush
@endonce
