<?php
declare(strict_types=1);

final class Catalog
{
    public static function brands(): array
    {
        $entertainment = [
            ['streamz-basic', 'Streamz Basic'], ['streamz-premium', 'Streamz Premium'], ['streamz-premium-plus', 'Streamz Premium+'],
            ['play-sports', 'Play Sports'], ['play-sports-dazn', 'Play Sports + DAZN Total'], ['dazn-play-sports', 'DAZN Total via Play Sports'],
            ['netflix-basic', 'Netflix Basic'], ['netflix-standard', 'Netflix Standard'], ['netflix-premium', 'Netflix Premium'],
            ['disney-ads', 'Disney+ Standard with ads'], ['disney-standard', 'Disney+ Standard'], ['disney-premium', 'Disney+ Premium'],
            ['play-more', 'Play More'], ['hbo-ads', 'HBO Max Standard with ads'], ['hbo-standard', 'HBO Max Standard'], ['hbo-premium', 'HBO Max Premium'],
            ['youtube', 'YouTube'], ['passion-xl', 'Passion XL'],
        ];
        $ent = fn (string $prefix) => ['id' => "$prefix/entertainment", 'label' => 'Entertainment', 'items' => self::leaves("$prefix/entertainment", $entertainment)];
        return [
            ['id' => 'telenet', 'label' => 'Telenet', 'segments' => [
                ['id' => 'residential', 'label' => 'Residential', 'groups' => [
                    ['id' => 'telenet/residential/internet', 'label' => 'Internet', 'sections' => [
                        ['label' => 'HFC', 'items' => self::leaves('telenet/residential/internet/hfc', [['basic', 'Basic'], ['standard', 'Standard'], ['turbo', 'Turbo'], ['sociaal', 'Sociaal internet']])],
                        ['label' => 'Fiber', 'items' => self::leaves('telenet/residential/internet/fiber', [['basic', 'Fiber Basic'], ['standard', 'Fiber Standard'], ['turbo', 'Fiber Turbo'], ['ultra', 'Fiber Ultra']])],
                    ]],
                    ['id' => 'telenet/residential/extra', 'label' => 'Extra', 'items' => self::leaves('telenet/residential/extra', [['wifi-pods', 'WiFi Pods']])],
                    self::columns('telenet/residential/mobile', 'Mobile', [
                        [['basic', 'Basic (15GB)'], ['unlimited', 'Unlimited'], ['junior', 'Mobile Junior'], ['payg', 'Prijs volgens verbruik']],
                        [['data-sim', 'Data SIM Unlimited'], ['roaming', 'Roaming Pass'], ['international', 'Internationaal bellen']],
                    ]),
                    ['id' => 'telenet/residential/phone', 'label' => 'Telephony', 'items' => self::leaves('telenet/residential/phone', [['vaste-lijn', 'Vaste lijn'], ['international', 'Internationaal bellen voor vaste lijn']])],
                    ['id' => 'telenet/residential/tv', 'label' => 'TV', 'items' => self::leaves('telenet/residential/tv', [['eos', 'EOS'], ['apollo', 'Apollo']])],
                    $ent('telenet/residential'),
                ]],
                ['id' => 'business', 'label' => 'Business', 'groups' => [
                    ['id' => 'telenet/business/internet', 'label' => 'Internet', 'sections' => [
                        ['label' => 'HFC', 'items' => self::leaves('telenet/business/internet/hfc', [['standard-pro', 'Standard Pro'], ['fast-pro', 'Fast Pro'], ['turbo-pro', 'Turbo Pro']])],
                    ]],
                    self::columns('telenet/business/extra', 'Extra', [
                        [['wifi-pods', 'WiFi Pods']],
                        [['backup-4g', '4G Back-up'], ['fixed-ip', 'Vast IP-adres']],
                    ]),
                    ['id' => 'telenet/business/mobile', 'label' => 'Mobile', 'items' => self::leaves('telenet/business/mobile', [['basic-pro', 'Basic Pro (15 GB)'], ['plus-pro', 'Plus Pro (40 GB)'], ['unlimited-pro', 'Unlimited Pro'], ['unlimited-world', 'Unlimited Pro +World'], ['datasim-pro', 'Datasim Pro'], ['international', 'Internationaal bellen']])],
                    ['id' => 'telenet/business/phone', 'label' => 'Telephony', 'items' => self::leaves('telenet/business/phone', [['vaste-lijn', 'Vaste lijn'], ['voice-2', 'Voice Pro 2 GO'], ['voice-multi', 'Voice Pro Multi']])],
                    ['id' => 'telenet/business/tv', 'label' => 'TV', 'items' => self::leaves('telenet/business/tv', [['eos', 'EOS'], ['apollo', 'Apollo']])],
                    $ent('telenet/business'),
                ]],
            ]],
            ['id' => 'base', 'label' => 'BASE', 'segments' => [
                ['id' => 'residential', 'label' => 'Residential', 'groups' => [
                    ['id' => 'base/residential/internet', 'label' => 'Internet', 'items' => self::leaves('base/residential/internet', [['limited', 'Limited Internet'], ['unlimited', 'Unlimited Internet'], ['unlimited-plus', 'Unlimited Internet+']])],
                    ['id' => 'base/residential/mobile', 'label' => 'Mobile', 'items' => self::leaves('base/residential/mobile', [['15', 'BASE 15'], ['20', 'BASE 20'], ['29', 'BASE 29'], ['39', 'BASE 39']])],
                    ['id' => 'base/residential/tv', 'label' => 'TV', 'items' => self::leaves('base/residential/tv', [['app', 'BASE TV-app'], ['box', 'BASE TV-app + TV-Box']])],
                ]],
                ['id' => 'business', 'label' => 'Business', 'groups' => [
                    ['id' => 'base/business/internet', 'label' => 'Internet', 'items' => self::leaves('base/business/internet', [['limited', 'Limited Internet'], ['unlimited', 'Unlimited Internet'], ['unlimited-plus', 'Unlimited Internet+']])],
                    ['id' => 'base/business/mobile', 'label' => 'Mobile', 'items' => self::leaves('base/business/mobile', [['11', 'PRO 11'], ['20', 'PRO 20'], ['29', 'PRO 29'], ['35', 'PRO 35'], ['europe', 'PRO Europe'], ['world', 'PRO World']])],
                    ['id' => 'base/business/tv', 'label' => 'TV', 'items' => self::leaves('base/business/tv', [['app', 'BASE TV-app'], ['box', 'BASE TV-app + TV-Box']])],
                ]],
            ]],
        ];
    }

    public static function index(): array
    {
        $index = [];
        foreach (self::brands() as $brand) {
            foreach ($brand['segments'] as $segment) {
                foreach ($segment['groups'] as $group) {
                    $add = function (array $item, ?string $section = null) use (&$index, $brand, $segment, $group) {
                        $index[$item['id']] = $item + ['brand' => $brand['label'], 'segment' => $segment['label'], 'group' => $group['label'], 'section' => $section];
                    };
                    foreach ($group['items'] ?? [] as $item) $add($item);
                    foreach ($group['sections'] ?? [] as $section) foreach ($section['items'] as $item) $add($item, $section['label']);
                }
            }
        }
        return $index;
    }

    public static function describe(array $ids): array
    {
        $index = self::index();
        $clean = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id === '') continue;
            if (!isset($index[$id])) return ['ok' => false, 'error' => 'Choose a product from the list.'];
            $clean[] = $id;
        }
        if (!$clean) return ['ok' => false, 'error' => 'Choose at least one product.'];
        return ['ok' => true, 'value' => self::summary($clean, $index)];
    }

    public static function build(array $sites, string $mode, bool $segmentOnInternet = false): array
    {
        if (!$sites) return ['ok' => false, 'error' => 'Add at least one address.'];
        if (count($sites) > 12) return ['ok' => false, 'error' => 'You can add at most 12 addresses.'];
        $index = self::index();
        $blocks = [];
        $boxes = 0;
        foreach (array_values($sites) as $indexNo => $site) {
            $address = trim(preg_replace('/\s+/', ' ', (string) ($site['address'] ?? '')) ?? '');
            if (strlen($address) < 5 || strlen($address) > 160) return ['ok' => false, 'error' => 'Enter the street and city for each address.'];
            $brand = ($site['brand'] ?? '') === 'base' ? 'base' : (($site['brand'] ?? '') === 'telenet' ? 'telenet' : '');
            $segment = ($site['segment'] ?? '') === 'business' ? 'business' : (($site['segment'] ?? '') === 'residential' ? 'residential' : '');
            if ($brand === '' || $segment === '') return ['ok' => false, 'error' => 'Choose Telenet or BASE, and residential or business, for each address.'];
            if (!empty($site['all'])) {
                $blocks[] = "Adres " . ($indexNo + 1) . ": $address\n" . ($brand === 'base' ? 'BASE' : 'Telenet') . ' · ' . ($segment === 'business' ? 'Business' : 'Residentieel') . "\nAlle diensten deactiveren.";
                continue;
            }
            $ids = array_values(array_unique(array_filter(array_map(fn ($id) => trim((string) $id), (array) ($site['productIds'] ?? [])))));
            if ($mode === 'stop') {
                foreach ($ids as $id) {
                    if (!str_ends_with($id, '/phone/vaste-lijn')) continue;
                    $intl = preg_replace('#/vaste-lijn$#', '/international', $id);
                    if (isset($index[$intl]) && !in_array($intl, $ids, true)) $ids[] = $intl;
                }
            }
            $prefix = "$brand/$segment/";
            foreach ($ids as $id) if (!str_starts_with($id, $prefix) || !isset($index[$id])) return ['ok' => false, 'error' => 'The products do not match the brand or type of that address.'];
            if (count(array_filter($ids, fn ($id) => str_contains($id, '/internet/'))) > 1) return ['ok' => false, 'error' => 'Only one internet package is possible per address.'];
            if (count(array_filter($ids, fn ($id) => str_starts_with($id, 'base/') && str_contains($id, '/tv/'))) > 1) return ['ok' => false, 'error' => 'Choose either BASE TV app or BASE TV app + TV box.'];
            $families = [];
            foreach ($ids as $id) {
                $family = self::family($id);
                if ($family === null) continue;
                if (isset($families[$family])) return ['ok' => false, 'error' => 'You can choose only one variant of the same streaming service per address.'];
                $families[$family] = true;
            }
            $lines = ['Adres ' . ($indexNo + 1) . ": $address"];
            $summary = self::summary($ids, $index, $segmentOnInternet);
            $flags = self::flags($ids);
            $note = function (string $label, string $extra) use (&$summary) {
                if ($label === '' || $extra === '') return;
                $summary = preg_replace_callback('/(^|: |, )' . preg_quote($label, '/') . '(?=,|$)/m', fn ($match) => $match[1] . $label . ' ' . $extra, $summary, 1) ?? $summary;
            };
            if ($mode === 'stop' && $flags['telenetInternet'] && !$flags['telenetTv']) return ['ok' => false, 'error' => 'If internet is cancelled, a Telenet TV product must also be selected for that address.'];
            if ($mode === 'stop' && $flags['landline']) {
                $numbers = self::numbers((array) ($site['landlines'] ?? []), 'landline');
                if (!$numbers['ok']) return ['ok' => false, 'error' => $numbers['error'] ?: 'Enter the number under the landline.'];
                if (!$numbers['value']) return ['ok' => false, 'error' => 'Enter the number under the landline.'];
                $landlineId = '';
                foreach ($ids as $id) if (str_ends_with($id, '/vaste-lijn')) $landlineId = $id;
                $note(self::itemName($index[$landlineId] ?? ['label' => 'Vaste lijn'], $segmentOnInternet), implode(', ', $numbers['value']));
            }
            if ($mode === 'stop') {
                foreach ($ids as $id) {
                    if (!str_contains($id, '/mobile/') && !str_ends_with($id, '/backup-4g')) continue;
                    $subs = $site['mobiles'][$id] ?? [];
                    $label = self::itemName($index[$id], $segmentOnInternet);
                    if (!$subs) return ['ok' => false, 'error' => "Enter the number under $label."];
                    $numbers = [];
                    foreach ($subs as $sub) {
                        $parsed = self::numbers((array) ($sub['numbers'] ?? []), 'mobile');
                        if (!$parsed['ok']) return $parsed;
                        if (!$parsed['value']) return ['ok' => false, 'error' => "Enter at least one mobile number under $label."];
                        $numbers = array_merge($numbers, $parsed['value']);
                    }
                    $note($label, implode(', ', $numbers));
                }
                if ($flags['wifi']) {
                    $serials = self::gear((array) ($site['pods'] ?? []), 'elke WiFi Pod');
                    if (!$serials['ok']) return $serials;
                    $podId = '';
                    foreach ($ids as $id) if (str_ends_with($id, '/wifi-pods')) $podId = $id;
                    $note($podId !== '' ? self::itemName($index[$podId], $segmentOnInternet) : 'WiFi Pods', implode(', ', $serials['value']));
                }
                foreach ($ids as $id) {
                    if (!str_contains($id, '/tv/') || str_ends_with($id, '/app') || str_starts_with($id, 'base/')) continue;
                    $label = self::itemName($index[$id], $segmentOnInternet);
                    $caids = self::gear((array) ($site['tvBoxes'][$id] ?? []), $label, 12);
                    if (!$caids['ok']) return $caids;
                    $note($label, implode(', ', $caids['value']));
                }
                $hardware = [];
                if (!empty($site['powerlines']) && $brand !== 'base') {
                    $base = self::gear(isset($site['powerlineSerial']) ? [$site['powerlineSerial']] : [], 'the Powerline');
                    if (!$base['ok']) return $base;
                    $wifi = self::gear((array) ($site['wifiPowerlines'] ?? $site['wifiPowerlineSerials'] ?? []), 'elke WiFi Powerline');
                    if (!$wifi['ok']) return $wifi;
                    $hardware[] = 'Powerline ' . implode(', ', $base['value']);
                    $hardware[] = 'WiFi Powerline ' . implode(', ', $wifi['value']);
                }
                if (!empty($site['accessPoints']) && $brand !== 'base') {
                    $serials = self::gear((array) ($site['accessPointSerials'] ?? []), 'elk Access Point');
                    if (!$serials['ok']) return $serials;
                    $hardware[] = 'Access Points ' . implode(', ', $serials['value']);
                }
                $summary = self::withExtra($summary, $hardware);
            }
            if ($mode === 'book') {
                if ($flags['wifi']) {
                    $serials = self::bookingSerials((array) ($site['pods'] ?? []), 'elke WiFi Pod');
                    if (!$serials['ok']) return $serials;
                    $podId = '';
                    foreach ($ids as $id) if (str_ends_with($id, '/wifi-pods')) $podId = $id;
                    $note($podId !== '' ? self::itemName($index[$podId], false) : 'WiFi Pods', implode(', ', $serials['value']));
                }
                foreach ($ids as $id) {
                    if (!str_ends_with($id, '/eos') && !str_ends_with($id, '/apollo')) continue;
                    $label = self::itemName($index[$id], false);
                    $serials = self::bookingSerials((array) ($site['tvBoxes'][$id] ?? []), $label);
                    if (!$serials['ok']) return $serials;
                    $note($label, implode(', ', $serials['value']));
                }
                foreach ($ids as $id) {
                    if (!str_contains($id, '/mobile/') || preg_match('#/(roaming|international|data-sim|datasim-pro)$#', $id)) continue;
                    $label = self::itemName($index[$id], false);
                    $port = $site['ports'][$id] ?? [];
                    $built = self::port($port, 'mobile', $label);
                    if (!$built['ok']) return $built;
                    $note($label, preg_replace('/^' . preg_quote($label, '/') . ': /', '', $built['value']) ?? $built['value']);
                }
                if ($flags['landline']) {
                    $built = self::port((array) ($site['linePort'] ?? []), 'landline', 'Vaste lijn');
                    if (!$built['ok']) return $built;
                    $note('Vaste lijn', preg_replace('/^Vaste lijn: /', '', $built['value']) ?? $built['value']);
                }
            }
            if ($summary !== '') array_splice($lines, 1, 0, [$summary]);
            if ($summary === '' && !($mode === 'stop' && (!empty($site['powerlines']) || !empty($site['accessPoints'])))) return ['ok' => false, 'error' => 'Choose at least one product per address.'];
            $boxes += count(array_filter($ids, fn ($id) => str_ends_with($id, '/tv/box')));
            $blocks[] = implode("\n", $lines);
        }
        if ($boxes > 1) return ['ok' => false, 'error' => 'Only one TV box is possible per customer number.'];
        return ['ok' => true, 'value' => implode("\n\n", $blocks)];
    }

    private static function port(array $port, string $kind, string $name): array
    {
        if (($port['kind'] ?? '') === 'new') return ['ok' => true, 'value' => "$name: New number"];
        if (($port['kind'] ?? '') !== 'port') return ['ok' => false, 'error' => "Choose a new number or a port-in for $name."];
        $number = $kind === 'mobile' ? Rules::formatMobile((string) ($port['number'] ?? '')) : Rules::parseLandline((string) ($port['number'] ?? ''));
        if (!$number['ok']) return $number;
        $provider = trim((string) ($port['provider'] ?? ''));
        $customer = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', (string) ($port['oldCustomer'] ?? '')) ?? '');
        if (strlen($provider) < 2) return ['ok' => false, 'error' => 'Enter the previous provider.'];
        if (strlen($customer) < 4) return ['ok' => false, 'error' => 'Enter the previous provider customer number.'];
        $line = "$name: Port-in {$number['value']}, previous provider $provider, customer number $customer";
        if ($kind === 'mobile') {
            $oldSim = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', (string) ($port['oldSim'] ?? '')) ?? '');
            $sim = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', (string) ($port['sim'] ?? '')) ?? '');
            if (strlen($oldSim) < 4 || strlen($sim) < 4) return ['ok' => false, 'error' => 'Enter the previous provider SIM and our SIM.'];
            $line .= ", previous provider SIM $oldSim, our SIM $sim";
        }
        return ['ok' => true, 'value' => $line];
    }

    private static function numbers(array $raw, string $kind): array
    {
        $out = [];
        foreach ($raw as $item) {
            $item = trim((string) $item);
            if ($item === '') continue;
            $parsed = $kind === 'mobile' ? Rules::formatMobile($item) : Rules::parseLandline($item);
            if (!$parsed['ok']) return $parsed;
            $out[$parsed['value']] = true;
        }
        return ['ok' => true, 'value' => array_keys($out)];
    }

    private static function gear(array $rows, string $label, ?int $exact = null): array
    {
        if (!$rows || count($rows) > 20) return ['ok' => false, 'error' => "Enter the serial number of $label, or choose PONR."];
        $values = [];
        foreach ($rows as $item) {
            if (!empty($item['ponr'])) { $values[] = 'PONR'; continue; }
            $serial = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', (string) ($item['serial'] ?? '')) ?? '');
            if ($serial === '') return ['ok' => false, 'error' => "Enter the serial number of $label, or choose PONR."];
            if ($exact && strlen($serial) !== $exact) return ['ok' => false, 'error' => 'A CAID number is 12 characters.'];
            if (!$exact && (strlen($serial) < 4 || strlen($serial) > 24)) return ['ok' => false, 'error' => "The serial number of $label is invalid."];
            $values[] = $serial;
        }
        return ['ok' => true, 'value' => $values];
    }

    private static function bookingSerials(array $rows, string $label): array
    {
        if (!$rows || count($rows) > 20) return ['ok' => false, 'error' => "Enter the quantity and serial number of $label."];
        $values = [];
        foreach ($rows as $item) {
            $serial = strtoupper(preg_replace('/[^0-9a-zA-Z]/', '', (string) ($item['serial'] ?? '')) ?? '');
            if (strlen($serial) < 4 || strlen($serial) > 24) return ['ok' => false, 'error' => "Enter the serial number of $label."];
            $values[] = $serial;
        }
        return ['ok' => true, 'value' => $values];
    }

    private static function flags(array $ids): array
    {
        $flags = ['wifi' => false, 'landline' => false, 'telenetInternet' => false, 'telenetTv' => false];
        foreach ($ids as $id) {
            if (str_ends_with($id, '/wifi-pods')) $flags['wifi'] = true;
            if (str_ends_with($id, '/vaste-lijn')) $flags['landline'] = true;
            if (str_starts_with($id, 'telenet/') && str_contains($id, '/internet/')) $flags['telenetInternet'] = true;
            if (str_starts_with($id, 'telenet/') && str_contains($id, '/tv/')) $flags['telenetTv'] = true;
        }
        return $flags;
    }

    private static function summary(array $ids, array $index, bool $segmentOnInternet = false): string
    {
        $rows = [];
        foreach ($ids as $id) {
            $item = $index[$id];
            $key = $segmentOnInternet ? $item['brand'] : $item['brand'] . ' · ' . $item['segment'];
            $name = self::itemName($item, $segmentOnInternet);
            $rows[$key][$item['group']][] = $name;
        }
        $blocks = [];
        foreach ($rows as $key => $groups) {
            $lines = [$key];
            $order = ['Internet' => 0, 'Extra' => 1, 'Mobile' => 2, 'Telephony' => 3, 'TV' => 4, 'Entertainment' => 5];
            uksort($groups, fn ($left, $right) => ($order[$left] ?? 99) <=> ($order[$right] ?? 99));
            foreach ($groups as $group => $names) $lines[] = $group . ': ' . implode(', ', $names);
            $blocks[] = implode("\n", $lines);
        }
        return implode("\n", $blocks);
    }

    private static function itemName(array $item, bool $segmentOnInternet = false): string
    {
        $label = (string) ($item['label'] ?? '');
        $section = (string) ($item['section'] ?? '');
        $name = $section !== '' && strcasecmp($section, 'HFC') !== 0 && !str_starts_with(strtolower($label), strtolower($section)) ? $section . ' ' . $label : $label;
        if ($segmentOnInternet && ($item['group'] ?? '') === 'Internet') $name = (($item['segment'] ?? '') === 'business' ? 'Zakelijk' : 'Residentieel') . ' ' . $name;
        return $name;
    }

    private static function withExtra(string $summary, array $items): string
    {
        $items = array_values(array_filter($items));
        if (!$items) return $summary;
        $text = implode(', ', $items);
        if (preg_match('/^Extra: /m', $summary)) {
            return preg_replace('/^Extra: (.+)$/m', 'Extra: $1, ' . $text, $summary, 1) ?? $summary;
        }
        $lines = $summary === '' ? [] : explode("\n", $summary);
        $at = 0;
        foreach ($lines as $index => $line) if (str_starts_with($line, 'Internet:')) $at = $index + 1;
        if ($at === 0) $at = min(1, count($lines));
        array_splice($lines, $at, 0, ["Extra: $text"]);
        return implode("\n", $lines);
    }

    private static function family(string $id): ?string
    {
        if (!str_contains($id, '/entertainment/')) return null;
        $slug = substr($id, (int) strrpos($id, '/') + 1);
        foreach (['streamz', 'netflix', 'disney', 'hbo'] as $family) if (str_starts_with($slug, $family)) return $family;
        if (str_starts_with($slug, 'play-sports') || str_starts_with($slug, 'dazn')) return 'play-sports';
        return $slug;
    }

    private static function leaves(string $prefix, array $rows): array
    {
        return array_map(fn ($row) => ['id' => "$prefix/{$row[0]}", 'label' => $row[1]], $rows);
    }

    private static function columns(string $id, string $label, array $columns): array
    {
        $built = array_map(fn ($rows) => self::leaves($id, $rows), $columns);
        $items = [];
        foreach ($built as $column) $items = array_merge($items, $column);
        return ['id' => $id, 'label' => $label, 'items' => $items, 'columns' => $built];
    }
}
