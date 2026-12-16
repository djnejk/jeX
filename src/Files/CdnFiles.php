<?php
declare(strict_types=1);

namespace App\Files;

use RuntimeException;

final class CdnFiles
{
    private string $baseUrl;
    private string $token;

    public function __construct(array $config, private string $cacheDirectory)
    {
        $this->baseUrl = rtrim($config['base_url'] ?? '', '/');
        $this->token = $config['token'] ?? '';
    }

    /** Fetch metadata (including the CDN URL) by numeric ID or 32-character UID. */
    public function get(int|string $identifier): ?array
    {
        $identifier = strtolower((string) $identifier);
        $field = match (true) {
            preg_match('/^[a-f0-9]{32}$/D', $identifier) === 1 => 'uid',
            preg_match('/^[1-9][0-9]{0,18}$/D', $identifier) === 1 => 'id',
            default => throw new \InvalidArgumentException('Invalid file identifier.'),
        };
        $path = $this->cachePath($field, $identifier);
        $modified = is_file($path) ? filemtime($path) : false;
        if ($modified !== false && $modified >= time() - 300) {
            $cached = json_decode((string) @file_get_contents($path), true);
            if (is_array($cached)) {
                return $cached;
            }
        }
        [$status, $body] = $this->request('/api.php?' . http_build_query(['action'=>'info', $field=>$identifier]));
        if ($status === 404) {
            return null;
        }
        return $this->cache($this->payload($status, $body)['file'] ?? []);
    }

    public function upload(string $path, string $mime, string $filename, string $category): array
    {
        if (!class_exists(\CURLFile::class)) {
            throw new RuntimeException('cURL file uploads are unavailable.');
        }
        [$status, $body] = $this->request('/api.php?action=upload', [
            'file' => new \CURLFile($path, $mime, $filename),
            'category' => $category,
        ]);
        return $this->cache($this->payload($status, $body)['files'][0] ?? []);
    }

    public function thumbnail(int $id): ?array
    {
        $file = $this->get($id);
        if ($file === null || !in_array($file['mime_type'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }
        [$status, $body, $mime] = $this->request('/image.php?' . http_build_query([
            'uid' => $file['uid'], 's' => '480x320', 'm' => 'fit',
        ]));
        if ($status === 404) {
            return null;
        }
        if ($status !== 200 || $mime !== $file['mime_type'] || $body === '') {
            throw new RuntimeException('Unexpected CDN image response.');
        }
        return ['mime'=>$mime, 'body'=>$body];
    }

    private function request(string $path, ?array $form = null): array
    {
        if (!extension_loaded('curl') || !preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?$~iD', $this->baseUrl)
            || $this->token === '' || preg_match('/[\r\n]/', $this->token)) {
            throw new RuntimeException('MyCDN is not configured.');
        }
        $curl = curl_init($this->baseUrl . $path);
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => ['X-Api-Token: ' . $this->token],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $form === null ? 12 : 40,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 2 * 1024 * 1024) {
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($curl, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
        if ($form !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $form);
        }
        if (curl_exec($curl) === false) {
            throw new RuntimeException('MyCDN request failed.');
        }
        return [(int) curl_getinfo($curl, CURLINFO_HTTP_CODE), $body, curl_getinfo($curl, CURLINFO_CONTENT_TYPE)];
    }

    private function payload(int $status, string $body): array
    {
        $response = json_decode($body, true);
        if ($status !== 200 || ($response['success'] ?? false) !== true) {
            throw new RuntimeException('MyCDN rejected the request.');
        }
        return $response;
    }

    private function cachePath(string $field, string $identifier): string
    {
        return $this->cacheDirectory . '/' . hash('sha256', $this->baseUrl . '/' . $field . '/' . $identifier) . '.json';
    }

    private function cache(array $file): array
    {
        if (!is_int($file['id'] ?? null) || $file['id'] < 1
            || !is_string($file['uid'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $file['uid'])
            || !is_string($file['url'] ?? null) || !str_starts_with($file['url'], $this->baseUrl . '/')) {
            throw new RuntimeException('Invalid MyCDN metadata.');
        }
        if (!is_dir($this->cacheDirectory) && !@mkdir($this->cacheDirectory, 0700, true) && !is_dir($this->cacheDirectory)) {
            return $file;
        }
        $json = json_encode($file, JSON_THROW_ON_ERROR);
        foreach (['id'=>(string) $file['id'], 'uid'=>$file['uid']] as $field=>$identifier) {
            $temporary = @tempnam($this->cacheDirectory, '.metadata-');
            if ($temporary === false) {
                continue;
            }
            if (@file_put_contents($temporary, $json) !== strlen($json)
                || !@rename($temporary, $this->cachePath($field, $identifier))) {
                @unlink($temporary);
            }
        }
        return $file;
    }
}
