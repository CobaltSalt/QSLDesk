<?php
declare(strict_types=1);

/**
 * 邮资计算：默认使用中国邮政国际/国内函件参考资费。
 *
 * 说明：
 * - 金额全部用“分”存储，避免浮点误差；
 * - 默认资费来自中国邮政公开的函件资费表（2019 国际表 + 国内基本资费），
 *   QSL 实际重量/路向/资费可能变化，最终以邮局为准；
 * - 规则是可编辑 JSON，providers 里可以增加其他国家/地区规则，settings 的
 *   postage_provider 选择当前使用哪一套。
 */
final class Postage
{
    public static function defaultRules(): array
    {
        $air1 = ['North Korea', 'Kazakhstan', 'South Korea', 'Kyrgyzstan', 'Mongolia', 'Japan', 'Hong Kong', 'Macau', 'Macao', '中国香港', '中国澳门', 'Tajikistan', 'Turkmenistan', 'Uzbekistan', 'Vietnam'];
        $air2 = [
            'United Arab Emirates', 'Pakistan', 'Philippines', 'Cambodia', 'Qatar', 'Kuwait', 'Laos', 'Maldives',
            'Malaysia', 'Bangladesh', 'Myanmar', 'Nepal', 'Sri Lanka', 'Thailand', 'Brunei', 'Singapore', 'India',
            'Indonesia', 'Oman', 'Azerbaijan', 'Bahrain', 'Georgia', 'Lebanon', 'Turkey', 'Iraq', 'Jordan',
            'Afghanistan', 'Palestine', 'Bhutan', 'Timor-Leste', 'Cyprus', 'Saudi Arabia', 'Syria', 'Armenia',
            'Yemen', 'Iran', 'Israel',
        ];
        $air3 = [
            'Albania', 'Ireland', 'Estonia', 'Austria', 'Australia', 'Belarus', 'Bulgaria', 'Belgium', 'Iceland',
            'Poland', 'Denmark', 'Germany', 'Russia', 'France', 'Finland', 'Netherlands', 'Canada', 'Czech Republic',
            'Croatia', 'Latvia', 'Lithuania', 'Luxembourg', 'Romania', 'United States', 'Moldova', 'Norway',
            'Portugal', 'Sweden', 'Serbia', 'Slovakia', 'Slovenia', 'Ukraine', 'Spain', 'Greece', 'New Zealand',
            'Hungary', 'Italy', 'United Kingdom', 'Andorra', 'Bosnia and Herzegovina', 'Faroe Islands', 'Vatican',
            'Montenegro', 'Liechtenstein', 'Malta', 'North Macedonia', 'Monaco', 'South Georgia', 'Norfolk Island',
            'San Marino', 'Svalbard', 'Azores', 'Madeira', 'Gibraltar',
        ];
        $sal1 = ['South Korea', 'Japan', 'Hong Kong', 'Macau', 'Macao', '中国香港', '中国澳门'];
        $sal2 = ['Azerbaijan', 'Georgia', 'Cyprus', 'Armenia'];
        $sal3 = [
            'Albania', 'Ireland', 'Estonia', 'Austria', 'Australia', 'Belarus', 'Bulgaria', 'Belgium', 'Iceland',
            'Poland', 'Denmark', 'Germany', 'Russia', 'France', 'Finland', 'Netherlands', 'Canada', 'Czech Republic',
            'Croatia', 'Latvia', 'Lithuania', 'Luxembourg', 'Romania', 'United States', 'Moldova', 'Norway',
            'Portugal', 'Sweden', 'Serbia', 'Slovakia', 'Slovenia', 'Ukraine', 'Spain', 'Greece', 'Hungary',
            'Italy', 'United Kingdom', 'Andorra', 'Bosnia and Herzegovina', 'Faroe Islands', 'Vatican',
            'Montenegro', 'Liechtenstein', 'Malta', 'North Macedonia', 'Monaco', 'San Marino', 'Azores',
            'Madeira', 'Gibraltar',
        ];
        $sal4 = [
            'Ascension Island', 'Anguilla', 'Paraguay', 'Brazil', 'Bermuda', 'Puerto Rico', 'Bolivia', 'Greenland',
            'Comoros', 'Lesotho', 'US Virgin Islands', 'Switzerland', 'Sao Tome and Principe',
            'Saint Pierre and Miquelon', 'Tristan da Cunha',
        ];
        $surfaceSpecial = [
            'Afghanistan', 'Australia', 'Bhutan', 'Bangladesh', 'Brunei', 'Cambodia', 'Fiji', 'India', 'Indonesia',
            'Iran', 'Japan', 'South Korea', 'Laos', 'Malaysia', 'Maldives', 'Myanmar', 'Nauru', 'Nepal',
            'New Zealand', 'Pakistan', 'Papua New Guinea', 'Philippines', 'Singapore', 'Solomon Islands',
            'Sri Lanka', 'Thailand', 'Vietnam',
        ];

        return [
            'version' => 1,
            'providers' => [
                'CN' => [
                    'name' => '中国邮政（参考资费）',
                    'currency' => 'CNY',
                    'dxcc_countries' => [],
                    'updated' => '2019-10-29',
                    'domestic' => [
                        'ordinary' => ['base_cents' => 120, 'included_g' => 20, 'extra_cents' => 120, 'extra_step_g' => 20],
                        'registered_fee_cents' => 300,
                        'receipt_fee_cents' => 300,
                    ],
                    'international' => [
                        'air' => [
                            'groups' => [
                                '1' => ['name' => '第一组', 'countries' => $air1, 'base_cents' => 500, 'included_g' => 20, 'extra_cents' => 100, 'extra_step_g' => 10],
                                '2' => ['name' => '第二组', 'countries' => $air2, 'base_cents' => 550, 'included_g' => 20, 'extra_cents' => 150, 'extra_step_g' => 10],
                                '3' => ['name' => '第三组', 'countries' => $air3, 'base_cents' => 600, 'included_g' => 20, 'extra_cents' => 180, 'extra_step_g' => 10],
                                '4' => ['name' => '第四组', 'countries' => [], 'base_cents' => 700, 'included_g' => 20, 'extra_cents' => 230, 'extra_step_g' => 10],
                            ],
                            'default_group' => '4',
                        ],
                        'sal' => [
                            'groups' => [
                                '1' => ['name' => '第一组', 'countries' => $sal1, 'base_cents' => 450, 'included_g' => 20, 'extra_cents' => 50, 'extra_step_g' => 10],
                                '2' => ['name' => '第二组', 'countries' => $sal2, 'base_cents' => 500, 'included_g' => 20, 'extra_cents' => 60, 'extra_step_g' => 10],
                                '3' => ['name' => '第三组', 'countries' => $sal3, 'base_cents' => 550, 'included_g' => 20, 'extra_cents' => 70, 'extra_step_g' => 10],
                                '4' => ['name' => '第四组', 'countries' => $sal4, 'base_cents' => 650, 'included_g' => 20, 'extra_cents' => 80, 'extra_step_g' => 10],
                            ],
                            'default_group' => '4',
                        ],
                        'surface' => [
                            'base_cents' => 400,
                            'included_g' => 20,
                            'extra_cents' => 50,
                            'extra_step_g' => 10,
                            'special_countries' => $surfaceSpecial,
                            'special_base_cents' => 350,
                            'special_extra_cents' => 40,
                        ],
                        'registered_fee_cents' => 1600,
                        'receipt_fee_cents' => 500,
                    ],
                ],
            ],
        ];
    }

    public static function defaultRulesJson(): string
    {
        return json_encode(self::defaultRules(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public static function rules(PDO $pdo): array
    {
        $raw = Settings::get($pdo, 'postage_rules');
        if (trim($raw) === '') {
            return self::defaultRules();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['providers']) || !is_array($decoded['providers'])) {
            return self::defaultRules();
        }
        return $decoded;
    }

    public static function activeProvider(PDO $pdo, array $rules): string
    {
        $active = Settings::get($pdo, 'postage_provider');
        if ($active !== '' && isset($rules['providers'][$active])) {
            return $active;
        }
        $first = array_key_first($rules['providers']);
        return is_string($first) ? $first : 'CN';
    }

    public static function validateJson(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || empty($decoded['providers']) || !is_array($decoded['providers'])) {
            throw new ApiException(400, 'validation_error', '邮资规则 JSON 缺少 providers');
        }
        foreach ($decoded['providers'] as $key => $provider) {
            if (!is_array($provider) || !isset($provider['domestic'], $provider['international'])) {
                throw new ApiException(400, 'validation_error', "邮资规则 {$key} 缺少 domestic/international");
            }
        }
        return $decoded;
    }

    private static function norm(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = str_replace(['.', ',', '’', "'", '(', ')'], '', $value);
        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }

    private static function countryAlias(string $value): string
    {
        return [
            'usa' => 'united states',
            'us' => 'united states',
            'united states of america' => 'united states',
            'uk' => 'united kingdom',
            'great britain' => 'united kingdom',
            'england' => 'united kingdom',
            'scotland' => 'united kingdom',
            'wales' => 'united kingdom',
            'republic of korea' => 'south korea',
            'korea' => 'south korea',
            'dprk' => 'north korea',
            'russian federation' => 'russia',
            'czechia' => 'czech republic',
            'viet nam' => 'vietnam',
            'syrian arab republic' => 'syria',
            'turkiye' => 'turkey',
            'türkiye' => 'turkey',
            'macao' => 'macau',
            'hong kong sar' => 'hong kong',
            '中国香港' => 'hong kong',
            '中国澳门' => 'macau',
            'germany fed rep' => 'germany',
            'fed rep of germany' => 'germany',
        ][$value] ?? $value;
    }

    private static function findGroup(array $groups, array $input): array
    {
        $country = self::countryAlias(self::norm($input['country'] ?? ''));
        $dxcc = trim((string) ($input['dxcc'] ?? ''));
        $dxccNorm = self::countryAlias(self::norm($dxcc));
        foreach ($groups as $key => $group) {
            foreach (($group['countries'] ?? []) as $name) {
                if ($country !== '' && self::countryAlias(self::norm((string) $name)) === $country) {
                    return [(string) $key, $group, 'country'];
                }
                // Wavelog 的 dxcc 有时是实体名称而不是数字，名称也参与匹配
                if ($dxccNorm !== '' && self::countryAlias(self::norm((string) $name)) === $dxccNorm) {
                    return [(string) $key, $group, 'dxcc'];
                }
            }
            foreach (($group['dxcc'] ?? []) as $id) {
                if ($dxcc !== '' && (string) $id === $dxcc) {
                    return [(string) $key, $group, 'dxcc'];
                }
            }
            foreach (($group['dxcc_names'] ?? []) as $name) {
                if ($dxccNorm !== '' && self::countryAlias(self::norm((string) $name)) === $dxccNorm) {
                    return [(string) $key, $group, 'dxcc'];
                }
            }
        }
        $defaultKey = isset($groups['4']) ? '4' : (string) array_key_first($groups);
        return [$defaultKey, $groups[$defaultKey] ?? [], 'default'];
    }

    private static function weightCharge(array $rate, int $weight): array
    {
        $base = (int) ($rate['base_cents'] ?? 0);
        $included = max(1, (int) ($rate['included_g'] ?? 20));
        $extra = max(1, (int) ($rate['extra_step_g'] ?? 10));
        $extraCents = (int) ($rate['extra_cents'] ?? 0);
        $over = max(0, $weight - $included);
        $units = $over > 0 ? (int) ceil($over / $extra) : 0;
        return [$base + $units * $extraCents, $units];
    }

    public static function quote(PDO $pdo, array $input): array
    {
        $scope = (string) ($input['scope'] ?? '');
        if (!in_array($scope, ['domestic', 'international'], true)) {
            throw new ApiException(400, 'validation_error', '请选择国内或国际');
        }
        $weight = max(1, min((int) ($input['weight_g'] ?? 20), 2000));
        $mailType = in_array($input['mail_type'] ?? '', ['ordinary', 'registered'], true) ? (string) $input['mail_type'] : 'ordinary';
        $receipt = (bool) ($input['receipt'] ?? false) && $mailType === 'registered';
        $rules = self::rules($pdo);
        $providerKey = self::activeProvider($pdo, $rules);
        $provider = $rules['providers'][$providerKey] ?? null;
        if (!is_array($provider)) {
            throw new ApiException(500, 'postage_error', '当前邮资规则不可用');
        }
        $breakdown = [];
        $country = trim((string) ($input['country'] ?? ''));
        $dxcc = trim((string) ($input['dxcc'] ?? ''));
        $dxccCountries = is_array($provider['dxcc_countries'] ?? null) ? $provider['dxcc_countries'] : [];
        if ($country === '' && $dxcc !== '' && isset($dxccCountries[$dxcc])) {
            $country = (string) $dxccCountries[$dxcc];
        }
        $group = '';
        $groupName = '';
        $matchedBy = 'domestic';
        if ($scope === 'domestic') {
            [$base, $units] = self::weightCharge($provider['domestic']['ordinary'] ?? [], $weight);
            $breakdown[] = ['label' => "国内平信 {$weight}g", 'cents' => $base];
            if ($mailType === 'registered') {
                $fee = (int) ($provider['domestic']['registered_fee_cents'] ?? 0);
                if ($fee > 0) {
                    $breakdown[] = ['label' => '挂号费', 'cents' => $fee];
                }
            }
            if ($receipt) {
                $fee = (int) ($provider['domestic']['receipt_fee_cents'] ?? 0);
                if ($fee > 0) {
                    $breakdown[] = ['label' => '回执费', 'cents' => $fee];
                }
            }
            $group = 'domestic';
            $groupName = '国内';
        } else {
            $transport = (string) ($input['transport'] ?? '');
            if (!in_array($transport, ['air', 'sal', 'surface'], true)) {
                $transport = 'air';
            }
            if ($transport === 'surface') {
                $surface = $provider['international']['surface'] ?? [];
                $special = false;
                $countryNorm = self::countryAlias(self::norm($country));
                foreach (($surface['special_countries'] ?? []) as $name) {
                    if ($country !== '' && self::countryAlias(self::norm((string) $name)) === $countryNorm) {
                        $special = true;
                        break;
                    }
                }
                $rate = $surface;
                if ($special) {
                    $rate['base_cents'] = $surface['special_base_cents'] ?? $surface['base_cents'];
                    $rate['extra_cents'] = $surface['special_extra_cents'] ?? $surface['extra_cents'];
                }
                [$base, $units] = self::weightCharge($rate, $weight);
                $group = $special ? 'surface-special' : 'surface';
                $groupName = $special ? '水陆路（特别路向）' : '水陆路';
                $matchedBy = ($special || $country !== '') ? 'country' : 'default';
                $breakdown[] = ['label' => "国际水陆路 {$weight}g", 'cents' => $base];
            } else {
                $table = $provider['international'][$transport] ?? [];
                [$group, $rate, $matchedBy] = self::findGroup($table['groups'] ?? [], ['country' => $country, 'dxcc' => $dxcc]);
                $groupName = (string) ($rate['name'] ?? $group);
                [$base, $units] = self::weightCharge($rate, $weight);
                $breakdown[] = ['label' => '国际' . ($transport === 'air' ? '航空' : '空运水陆路') . " {$weight}g（{$groupName}）", 'cents' => $base];
            }
            if ($mailType === 'registered') {
                $fee = (int) ($provider['international']['registered_fee_cents'] ?? 0);
                if ($fee > 0) {
                    $breakdown[] = ['label' => '挂号费', 'cents' => $fee];
                }
            }
            if ($receipt) {
                $fee = (int) ($provider['international']['receipt_fee_cents'] ?? 0);
                if ($fee > 0) {
                    $breakdown[] = ['label' => '回执费', 'cents' => $fee];
                }
            }
        }
        $amount = array_sum(array_column($breakdown, 'cents'));
        return [
            'amount_cents' => $amount,
            'currency' => (string) ($provider['currency'] ?? 'CNY'),
            'provider' => $providerKey,
            'provider_name' => (string) ($provider['name'] ?? $providerKey),
            'group' => $group,
            'group_name' => $groupName,
            'matched_by' => $matchedBy,
            'country' => $country,
            'dxcc' => $dxcc,
            'weight_g' => $weight,
            'mail_type' => $mailType,
            'receipt' => $receipt,
            'breakdown' => $breakdown,
            'note' => '参考资费，实际以邮局称重和当日资费为准',
        ];
    }
}
