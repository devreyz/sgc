<?php

namespace App\Support;

final class AppBuildVersion
{
    /** @var array<string, array<string, mixed>> */
    private static array $memo = [];

    public static function current(): string
    {
        return (string) self::payload()['build'];
    }

    /**
     * @return array{version: string, build: string, manifest_hash: string, sw_hash: string, timestamp: int}
     */
    public static function payload(): array
    {
        $version = (string) config('app.version', '1.0.0');
        $manifestPath = public_path('build/manifest.json');
        $swPath = public_path('sw.js');

        $manifestMtime = is_file($manifestPath) ? (int) filemtime($manifestPath) : 0;
        $swMtime = is_file($swPath) ? (int) filemtime($swPath) : 0;
        $memoKey = "{$version}|{$manifestMtime}|{$swMtime}";

        if (isset(self::$memo[$memoKey])) {
            return self::$memo[$memoKey];
        }

        $manifestHash = $manifestMtime > 0
            ? substr((string) hash_file('sha256', $manifestPath), 0, 12)
            : 'no-manifest';

        $swHash = $swMtime > 0
            ? substr((string) hash_file('sha256', $swPath), 0, 8)
            : 'no-sw';

        $build = "{$version}.{$manifestHash}.{$swHash}";

        return self::$memo[$memoKey] = [
            'version' => $version,
            'build' => $build,
            'manifest_hash' => $manifestHash,
            'sw_hash' => $swHash,
            'timestamp' => max($manifestMtime, $swMtime),
        ];
    }

    public static function flushMemo(): void
    {
        self::$memo = [];
    }
}
