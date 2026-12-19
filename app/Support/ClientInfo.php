<?php

declare(strict_types=1);

namespace App\Support;

final class ClientInfo
{
    /**
     * @return array{raw: ?string, display: string, detail: ?string, is_local: bool, is_private: bool}
     */
    public static function ip(?string $ip): array
    {
        $raw = trim((string) $ip);

        if ($raw === '') {
            return [
                'raw' => null,
                'display' => '—',
                'detail' => null,
                'is_local' => false,
                'is_private' => false,
            ];
        }

        if (self::isLoopback($raw)) {
            return [
                'raw' => $raw,
                'display' => 'Localhost (server lokal)',
                'detail' => 'Loopback',
                'is_local' => true,
                'is_private' => true,
            ];
        }

        if (self::isPrivate($raw)) {
            return [
                'raw' => $raw,
                'display' => $raw,
                'detail' => 'Jaringan lokal (LAN)',
                'is_local' => false,
                'is_private' => true,
            ];
        }

        return [
            'raw' => $raw,
            'display' => $raw,
            'detail' => null,
            'is_local' => false,
            'is_private' => false,
        ];
    }

    /**
     * @return array{device: ?string, platform: ?string, browser: ?string, label: string}
     */
    public static function device(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return self::emptyDevice();
        }

        if (preg_match('/Googlebot|bingbot|YandexBot|DuckDuckBot|Baiduspider|Slackbot|TelegramBot|Discordbot|facebookexternalhit|Twitterbot|LinkedInBot|curl\/|Wget\/|PostmanRuntime|python-requests|okhttp/i', $ua) === 1) {
            return [
                'device' => 'Bot / Aplikasi otomatis',
                'platform' => null,
                'browser' => null,
                'label' => 'Bot / Aplikasi otomatis',
            ];
        }

        $device = null;
        $platform = null;
        $browser = self::detectBrowser($ua);

        if (preg_match('/iPhone|iPad|iPod/i', $ua) === 1) {
            $device = match (true) {
                stripos($ua, 'iPad') !== false => 'Apple iPad',
                stripos($ua, 'iPod') !== false => 'Apple iPod',
                default => 'Apple iPhone',
            };

            if (preg_match('/OS\s+([\d_]+)/i', $ua, $matches) === 1) {
                $platform = 'iOS '.str_replace('_', '.', $matches[1]);
            } else {
                $platform = 'iOS';
            }
        } elseif (preg_match('/Android\s+([\d.]+)/i', $ua, $androidVersionMatch) === 1) {
            $androidVersion = $androidVersionMatch[1];
            $androidModel = self::androidModel($ua);
            $brand = self::androidBrand($androidModel, $ua);

            $device = self::composeDevice($brand, $androidModel) ?? 'Android';
            $platform = 'Android '.$androidVersion;
        } elseif (stripos($ua, 'Windows NT') !== false) {
            $device = 'Windows PC';
            $platform = self::windowsVersion($ua);
        } elseif (stripos($ua, 'CrOS') !== false) {
            $device = 'Chromebook';
            $platform = 'ChromeOS';
        } elseif (stripos($ua, 'Macintosh') !== false) {
            $device = 'Apple Mac';
            $platform = 'macOS';
        } elseif (stripos($ua, 'Linux') !== false) {
            $device = 'Linux PC';
            $platform = 'Linux';
        }

        $parts = array_values(array_filter(
            [$device, $platform, $browser],
            static fn (?string $part): bool => $part !== null && $part !== '',
        ));

        return [
            'device' => $device,
            'platform' => $platform,
            'browser' => $browser,
            'label' => $parts === [] ? 'Perangkat tidak dikenal' : implode(' · ', $parts),
        ];
    }

    /**
     * @return array{device: null, platform: null, browser: null, label: string}
     */
    private static function emptyDevice(): array
    {
        return [
            'device' => null,
            'platform' => null,
            'browser' => null,
            'label' => 'Perangkat tidak dikenal',
        ];
    }

    private static function isLoopback(string $ip): bool
    {
        $normalized = strtolower(trim($ip));
        $normalized = preg_replace('/^::ffff:/', '', $normalized) ?? $normalized;

        if ($normalized === '::1') {
            return true;
        }

        return filter_var($normalized, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && str_starts_with($normalized, '127.');
    }

    private static function isPrivate(string $ip): bool
    {
        $normalized = strtolower(trim($ip));
        $normalized = preg_replace('/^::ffff:/', '', $normalized) ?? $normalized;

        if (self::isLoopback($normalized)) {
            return true;
        }

        if (filter_var($normalized, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return filter_var($normalized, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
        }

        if (filter_var($normalized, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            return filter_var($normalized, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
        }

        return false;
    }

    private static function androidModel(string $ua): ?string
    {
        if (preg_match('/\(([^)]*Android[^)]*)\)/i', $ua, $matches) !== 1) {
            return null;
        }

        $segments = array_map('trim', explode(';', $matches[1]));
        $androidIndex = null;

        foreach ($segments as $index => $segment) {
            if (preg_match('/Android\s+[\d.]+/i', $segment) === 1) {
                $androidIndex = $index;
                break;
            }
        }

        if ($androidIndex === null) {
            return null;
        }

        for ($index = $androidIndex + 1; $index < count($segments); $index++) {
            $candidate = preg_replace('/\s+Build\/.*$/i', '', $segments[$index]) ?? $segments[$index];
            $candidate = trim($candidate);

            if ($candidate === '' || in_array(strtolower($candidate), ['wv', 'u', 'mobile', 'k', 'tablet', '64bit'], true)) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private static function androidBrand(?string $model, string $ua): ?string
    {
        $haystack = trim(($model ?? '').' '.$ua);

        $brands = [
            'Samsung' => '/\bSamsung\b|\bSM-[A-Z0-9]|\bGT-[A-Z0-9]/i',
            'Google' => '/\bPixel\b/i',
            'Xiaomi' => '/\bXiaomi\b|\bRedmi\b|\bPOCO\b|\bMI\s?\d/i',
            'OPPO' => '/\bOPPO\b|\bCPH\d{4}\b/i',
            'vivo' => '/\bvivo\b|\bV\d{4}[A-Z]?\b/i',
            'realme' => '/\brealme\b|\bRMX\d{4}\b/i',
            'Huawei' => '/\bHuawei\b|\bHONOR\b|\bNova\b/i',
            'Infinix' => '/\bInfinix\b|\bX\d{3,4}[A-Z]?\b/i',
            'TECNO' => '/\bTECNO\b|\bCK\d{4}\b/i',
            'OnePlus' => '/\bOnePlus\b|\bONEPLUS\b|\b(?:LE2\d{3}|KB2\d{3}|CPH2\d{3})\b/i',
            'ASUS' => '/\bASUS\b|\b(?:ZS\d{3}|AI\d{3})\b/i',
            'Lenovo' => '/\bLenovo\b|\bTB-\d/i',
            'Motorola' => '/\bMotorola\b|\bmoto\b|\bXT\d{4}\b/i',
            'Nokia' => '/\bNokia\b|\bTA-\d{4}\b/i',
            'Sony' => '/\bSony\b|\bXQ-/i',
        ];

        foreach ($brands as $brand => $pattern) {
            if (preg_match($pattern, $haystack) === 1) {
                return $brand;
            }
        }

        return null;
    }

    private static function composeDevice(?string $brand, ?string $model): ?string
    {
        if ($brand !== null && $model !== null) {
            if (str_starts_with(strtolower($model), strtolower($brand))) {
                return $model;
            }

            return $brand.' '.$model;
        }

        return $brand ?? $model;
    }

    private static function windowsVersion(string $ua): string
    {
        if (preg_match('/Windows NT\s+([\d.]+)/i', $ua, $matches) !== 1) {
            return 'Windows';
        }

        return match ($matches[1]) {
            '10.0' => 'Windows 10/11',
            '6.3' => 'Windows 8.1',
            '6.2' => 'Windows 8',
            '6.1' => 'Windows 7',
            default => 'Windows',
        };
    }

    private static function detectBrowser(string $ua): ?string
    {
        $browsers = [
            ['Microsoft Edge', '/Edg(?:e|A|iOS)?\/([\d.]+)/i'],
            ['Opera', '/OPR\/([\d.]+)/i'],
            ['Samsung Internet', '/SamsungBrowser\/([\d.]+)/i'],
            ['Firefox', '/FxiOS\/([\d.]+)|Firefox\/([\d.]+)/i'],
            ['Chrome', '/CriOS\/([\d.]+)|Chrome\/([\d.]+)/i'],
            ['Safari', '/Version\/([\d.]+).*Safari\//i'],
        ];

        foreach ($browsers as [$name, $pattern]) {
            if (preg_match($pattern, $ua, $matches) === 1) {
                $version = $matches[1] !== '' ? $matches[1] : ($matches[2] ?? '');
                $majorVersion = $version !== '' ? explode('.', $version)[0] : null;

                return trim($name.($majorVersion !== null ? ' '.$majorVersion : ''));
            }
        }

        return null;
    }
}
