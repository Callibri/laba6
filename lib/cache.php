<?php
declare(strict_types=1);

/**
 * Файловий кеш із TTL (практикум №7, крок 6).
 * Інвалідація — явна (cacheInvalidate() після зміни даних) + природна (за TTL).
 */

function cacheFile(string $key): string
{
    return sys_get_temp_dir() . '/kinoteka_cache_' . md5($key) . '.json';
}

function cachedQuery(PDO $pdo, string $key, string $sql, int $ttlSeconds = 60, array $params = []): array
{
    $file = cacheFile($key);
    if (is_file($file) && (time() - filemtime($file)) < $ttlSeconds) {
        $cached = json_decode((string) file_get_contents($file), true);
        if (is_array($cached)) {
            return $cached;
        }
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $result = $stmt->fetchAll();
    file_put_contents($file, json_encode($result, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $result;
}

function cacheInvalidate(): void
{
    foreach (glob(sys_get_temp_dir() . '/kinoteka_cache_*.json') ?: [] as $file) {
        @unlink($file);
    }
}
