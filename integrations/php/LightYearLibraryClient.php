<?php
declare(strict_types=1);

final class LightYearLibraryClient
{
    private string $base;

    public function __construct(string $siteUrl, private string $apiKey, private int $timeout = 30)
    {
        $this->base = rtrim($siteUrl, '/') . '/api/v1';
    }

    public function resources(array $filters = []): array
    {
        return $this->get('/resources', $filters);
    }

    public function resource(string $id): array
    {
        return $this->get('/resources/' . rawurlencode($id))['data'];
    }

    public function taxonomy(): array
    {
        return $this->get('/taxonomy')['data'];
    }

    public function collections(): array
    {
        return $this->get('/collections')['data'];
    }

    public function collection(string $slug): array
    {
        return $this->get('/collections/' . rawurlencode($slug))['data'];
    }

    public function changes(string $since): array
    {
        return $this->get('/changes', ['since' => $since]);
    }

    public function signedLink(string $id, int $expiresIn = 3600, bool $inline = false): string
    {
        $params = ['expires_in' => $expiresIn, 'disposition' => $inline ? 'inline' : 'attachment'];
        return $this->get('/resources/' . rawurlencode($id) . '/link', $params)['data']['url'];
    }

    public function downloadTo(string $id, string $path): int
    {
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw new RuntimeException('Cannot write ' . $path);
        }
        $ch = $this->handle($this->base . '/resources/' . rawurlencode($id) . '/download');
        curl_setopt($ch, CURLOPT_FILE, $fh);
        curl_setopt($ch, CURLOPT_TIMEOUT, max($this->timeout, 600));
        curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if ($status !== 200) {
            $body = (string)@file_get_contents($path, false, null, 0, 2000);
            @unlink($path);
            throw new RuntimeException($this->message($status, $body, $error));
        }
        return (int)filesize($path);
    }

    public function get(string $path, array $query = []): array
    {
        $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
        $url = $this->base . $path . ($query ? '?' . http_build_query($query) : '');
        $ch = $this->handle($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $body = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $data = json_decode($body, true);
        if ($status !== 200 || !is_array($data)) {
            throw new RuntimeException($this->message($status, $body, $error));
        }
        return $data;
    }

    private function handle(string $url)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey, 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        return $ch;
    }

    private function message(int $status, string $body, string $curlError): string
    {
        if ($status === 0) {
            return 'Could not reach the library: ' . $curlError;
        }
        $data = json_decode($body, true);
        return 'Library API ' . $status . ': ' . ($data['error']['message'] ?? 'unexpected response');
    }
}
