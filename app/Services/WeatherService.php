<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class WeatherService
{
    public const DEFAULT_CITY = 'Miravânia';
    public const DEFAULT_STATE = 'MG';

    /**
     * Mapeia código WMO da API Open-Meteo para rótulo PT-BR e ícone Phosphor.
     *
     * @return array{label: string, icon: string}
     */
    public static function describeWmoCode(int $code, bool $isDay = true): array
    {
        return match (true) {
            $code === 0 => [
                'label' => $isDay ? 'Céu limpo' : 'Noite limpa',
                'icon' => $isDay ? 'ph-sun' : 'ph-moon-stars',
            ],
            in_array($code, [1, 2], true) => [
                'label' => $code === 1 ? 'Poucas nuvens' : 'Parcialmente nublado',
                'icon' => $isDay ? 'ph-cloud-sun' : 'ph-cloud-moon',
            ],
            $code === 3 => ['label' => 'Nublado', 'icon' => 'ph-cloud'],
            in_array($code, [45, 48], true) => ['label' => 'Neblina', 'icon' => 'ph-cloud-fog'],
            in_array($code, [51, 53, 55, 56, 57], true) => ['label' => 'Garoa', 'icon' => 'ph-cloud-rain'],
            in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true) => ['label' => 'Chuva', 'icon' => 'ph-cloud-rain'],
            in_array($code, [71, 73, 75, 77, 85, 86], true) => ['label' => 'Granizo / Frio', 'icon' => 'ph-cloud-snow'],
            in_array($code, [95, 96, 99], true) => ['label' => 'Tempestade', 'icon' => 'ph-cloud-lightning'],
            default => ['label' => 'Tempo variável', 'icon' => $isDay ? 'ph-cloud-sun' : 'ph-cloud-moon'],
        };
    }

    /**
     * Resolve cidade/estado do tenant a partir das colunas ou settings.
     *
     * @return array{city: string, state: string}
     */
    public function resolveLocation(Tenant $tenant): array
    {
        $settings = $tenant->settings ?? [];
        if (is_string($settings)) {
            $settings = json_decode($settings, true) ?: [];
        }

        $city = trim((string) ($tenant->city ?? data_get($settings, 'city') ?? data_get($settings, 'address.city') ?? ''));
        $state = strtoupper(trim((string) ($tenant->state ?? data_get($settings, 'state') ?? data_get($settings, 'address.state') ?? '')));

        return [
            'city' => $city !== '' ? $city : self::DEFAULT_CITY,
            'state' => $state !== '' ? $state : self::DEFAULT_STATE,
        ];
    }

    /**
     * Obtém previsão atual e próximos 5 dias via Open-Meteo (sem chave de API).
     * Degrada graciosamente em caso de falha de rede ou timeout.
     */
    public function forecastForTenant(Tenant $tenant, ?float $lat = null, ?float $lon = null): array
    {
        $location = $this->resolveLocation($tenant);
        $tz = $tenant->timezone ?: 'America/Sao_Paulo';

        if ($lat === null || $lon === null) {
            $coords = $this->geocode($location['city'], $location['state']);
            if (! $coords) {
                return [
                    'available' => false,
                    'location' => $location['city'].($location['state'] ? ', '.$location['state'] : ''),
                ];
            }
            $lat = $coords['lat'];
            $lon = $coords['lon'];
            $locationLabel = $coords['label'];
        } else {
            $lat = round($lat, 3);
            $lon = round($lon, 3);
            $locationLabel = $location['city'].($location['state'] ? ', '.$location['state'] : '');
        }

        $cacheKey = sprintf('sgc.weather.v2.%s.%s.%s', $lat, $lon, $tz);

        return Cache::remember($cacheKey, now()->addMinutes(30), function () use ($lat, $lon, $tz, $locationLabel) {
            try {
                $response = Http::timeout(4)
                    ->acceptJson()
                    ->get('https://api.open-meteo.com/v1/forecast', [
                        'latitude' => $lat,
                        'longitude' => $lon,
                        'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m,is_day',
                        'hourly' => 'temperature_2m,precipitation_probability,weather_code',
                        'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,precipitation_sum',
                        'timezone' => $tz,
                        'forecast_days' => 5,
                    ]);

                if (! $response->ok()) {
                    return ['available' => false, 'location' => $locationLabel];
                }

                $data = $response->json();
                $current = $data['current'] ?? null;
                $daily = $data['daily'] ?? null;
                $hourlyRaw = $data['hourly'] ?? null;
                if (! is_array($current) || ! isset($current['temperature_2m'])) {
                    return ['available' => false, 'location' => $locationLabel];
                }

                $nowLocal = CarbonImmutable::now($tz);
                $isDay = ((int) ($current['is_day'] ?? 1)) === 1;
                $currentDesc = self::describeWmoCode((int) ($current['weather_code'] ?? 0), $isDay);

                $days = [];
                $dates = $daily['time'] ?? [];
                $lightRainCodes = [51, 53, 55, 56, 57, 61, 80];
                foreach ($dates as $idx => $dateStr) {
                    $dayDate = CarbonImmutable::createFromFormat('!Y-m-d', $dateStr, $tz);
                    $wmo = (int) ($daily['weather_code'][$idx] ?? 0);
                    $rainProb = (int) round((float) ($daily['precipitation_probability_max'][$idx] ?? 0));
                    $precipSum = (float) ($daily['precipitation_sum'][$idx] ?? 0);

                    if (in_array($wmo, $lightRainCodes, true) && $rainProb < 25 && $precipSum < 0.8) {
                        $dayDesc = ['label' => 'Parcialmente nublado', 'icon' => 'ph-cloud-sun'];
                    } else {
                        $dayDesc = self::describeWmoCode($wmo, true);
                    }

                    $days[] = [
                        'date' => $dateStr,
                        'label' => $idx === 0
                            ? 'Hoje'
                            : ($idx === 1
                                ? 'Amanhã'
                                : ucfirst(rtrim($dayDate->locale('pt_BR')->translatedFormat('D'), '.'))),
                        'short_date' => $dayDate->format('d/m'),
                        'temp_max' => (int) round((float) ($daily['temperature_2m_max'][$idx] ?? 0)),
                        'temp_min' => (int) round((float) ($daily['temperature_2m_min'][$idx] ?? 0)),
                        'rain_prob' => $rainProb,
                        'condition' => $dayDesc['label'],
                        'icon' => $dayDesc['icon'],
                    ];
                }

                $hourly = [];
                $hourTimes = $hourlyRaw['time'] ?? [];
                $currentHourKey = $nowLocal->format('Y-m-d\TH:00');
                foreach ($hourTimes as $idx => $timeStr) {
                    if ($timeStr < $currentHourKey) {
                        continue;
                    }
                    $hCode = (int) ($hourlyRaw['weather_code'][$idx] ?? 0);
                    $hProb = (int) round((float) ($hourlyRaw['precipitation_probability'][$idx] ?? 0));
                    $hHour = (int) substr($timeStr, 11, 2);
                    $hIsDay = $hHour >= 6 && $hHour < 19;
                    $hDesc = self::describeWmoCode($hCode, $hIsDay);
                    if (in_array($hCode, $lightRainCodes, true) && $hProb < 20) {
                        $hDesc = ['label' => $hIsDay ? 'Parcialmente nublado' : 'Noite nublada', 'icon' => $hIsDay ? 'ph-cloud-sun' : 'ph-cloud-moon'];
                    }
                    $hourly[] = [
                        'time' => substr($timeStr, 11, 5),
                        'temp' => (int) round((float) ($hourlyRaw['temperature_2m'][$idx] ?? 0)),
                        'rain_prob' => $hProb,
                        'condition' => $hDesc['label'],
                        'icon' => $hDesc['icon'],
                    ];
                    if (count($hourly) >= 8) {
                        break;
                    }
                }

                return [
                    'available' => true,
                    'location' => $locationLabel,
                    'source' => 'Open-Meteo · ECMWF / GFS',
                    'updated_at' => $nowLocal->format('H:i'),
                    'current' => [
                        'temp' => (int) round((float) $current['temperature_2m']),
                        'feels_like' => (int) round((float) ($current['apparent_temperature'] ?? $current['temperature_2m'])),
                        'humidity' => (int) round((float) ($current['relative_humidity_2m'] ?? 0)),
                        'wind_kmh' => (int) round((float) ($current['wind_speed_10m'] ?? 0)),
                        'precipitation' => round((float) ($current['precipitation'] ?? 0), 1),
                        'rain_prob' => $days[0]['rain_prob'] ?? 0,
                        'temp_max' => $days[0]['temp_max'] ?? null,
                        'temp_min' => $days[0]['temp_min'] ?? null,
                        'condition' => $currentDesc['label'],
                        'icon' => $currentDesc['icon'],
                    ],
                    'hourly' => $hourly,
                    'daily' => $days,
                ];
            } catch (\Throwable) {
                return ['available' => false, 'location' => $locationLabel];
            }
        });
    }

    /**
     * @return array{lat: float, lon: float, label: string}|null
     */
    private function geocode(string $city, string $state): ?array
    {
        $key = 'sgc.weather.geo.v1.'.md5(mb_strtolower($city.'|'.$state));

        return Cache::remember($key, now()->addDays(7), function () use ($city, $state) {
            try {
                $response = Http::timeout(4)
                    ->acceptJson()
                    ->get('https://geocoding-api.open-meteo.com/v1/search', [
                        'name' => $city,
                        'count' => 8,
                        'language' => 'pt',
                        'format' => 'json',
                    ]);

                if (! $response->ok()) {
                    return null;
                }

                $results = collect($response->json('results', []));
                if ($results->isEmpty()) {
                    return null;
                }

                $stateMap = [
                    'MG' => 'Minas Gerais', 'BA' => 'Bahia', 'SP' => 'São Paulo', 'GO' => 'Goiás',
                    'PR' => 'Paraná', 'SC' => 'Santa Catarina', 'RS' => 'Rio Grande do Sul',
                    'RJ' => 'Rio de Janeiro', 'ES' => 'Espírito Santo', 'PE' => 'Pernambuco',
                    'CE' => 'Ceará', 'MA' => 'Maranhão', 'PI' => 'Piauí', 'TO' => 'Tocantins',
                    'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'PA' => 'Pará',
                    'DF' => 'Distrito Federal', 'RO' => 'Rondônia', 'AL' => 'Alagoas',
                    'PB' => 'Paraíba', 'RN' => 'Rio Grande do Norte', 'SE' => 'Sergipe',
                ];
                $stateFull = mb_strtolower($stateMap[$state] ?? $state);

                $match = $results->first(function (array $item) use ($stateFull) {
                    $country = strtoupper((string) ($item['country_code'] ?? ''));
                    $admin1 = mb_strtolower((string) ($item['admin1'] ?? ''));

                    return $country === 'BR' && $stateFull !== '' && str_contains($admin1, $stateFull);
                })
                ?? $results->first(fn (array $item) => strtoupper((string) ($item['country_code'] ?? '')) === 'BR')
                ?? $results->first();

                if (! is_array($match) || ! isset($match['latitude'], $match['longitude'])) {
                    return null;
                }

                $label = trim((string) ($match['name'] ?? $city)).($state !== '' ? ', '.$state : '');

                return [
                    'lat' => round((float) $match['latitude'], 3),
                    'lon' => round((float) $match['longitude'], 3),
                    'label' => $label,
                ];
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
