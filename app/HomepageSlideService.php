<?php
declare(strict_types=1);

function app_is_facebook_post_url(string $url): bool
{
    if (strlen($url) > 1000 || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || !in_array(
            strtolower((string) ($parts['host'] ?? '')),
            ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'mbasic.facebook.com'],
            true
        )
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
        return false;
    }

    $path = (string) ($parts['path'] ?? '');

    return preg_match('~^/share/p/[^/?#]+/?$~D', $path) === 1
        || preg_match('~^/[A-Za-z0-9._-]+/(?:posts|photos|videos|reel)/~D', $path) === 1;
}

function app_facebook_preview_redirect_url(string $currentUrl, string $location): string
{
    $location = trim($location);
    if ($location === '') {
        throw new RuntimeException('Facebook ไม่ได้ส่งลิงก์สำหรับเปิดโพสต์ต่อ');
    }

    if (parse_url($location, PHP_URL_SCHEME) !== null) {
        return $location;
    }

    if (str_starts_with($location, '//')) {
        return 'https:' . $location;
    }

    $parts = parse_url($currentUrl);
    if (!is_array($parts) || !isset($parts['host'])) {
        throw new RuntimeException('ลิงก์โพสต์ Facebook ไม่ถูกต้อง');
    }

    $origin = 'https://' . $parts['host'];
    if (str_starts_with($location, '/')) {
        return $origin . $location;
    }

    if (str_starts_with($location, '?')) {
        return $origin . (string) ($parts['path'] ?? '/') . $location;
    }

    $path = (string) ($parts['path'] ?? '/');
    $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

    return $origin . $directory . $location;
}

function app_facebook_preview_url_is_safe(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
        return false;
    }

    $host = strtolower((string) ($parts['host'] ?? ''));

    return $host === 'facebook.com' || str_ends_with($host, '.facebook.com');
}

function app_fetch_facebook_post_preview(string $postUrl): array
{
    if (!app_is_facebook_post_url($postUrl)) {
        throw new RuntimeException('กรุณาใช้ลิงก์โพสต์ Facebook แบบ HTTPS ที่ถูกต้อง');
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP ยังไม่ได้เปิดใช้งาน cURL จึงดึงภาพตัวอย่างจาก Facebook ไม่ได้');
    }

    $currentUrl = $postUrl;
    $html = '';

    for ($redirectCount = 0; $redirectCount <= 5; $redirectCount++) {
        if (!app_facebook_preview_url_is_safe($currentUrl)) {
            throw new RuntimeException('ลิงก์เปลี่ยนเส้นทางออกนอก Facebook จึงไม่สามารถดึงภาพได้');
        }

        $body = '';
        $location = null;
        $bodyTooLarge = false;
        $curl = curl_init($currentUrl);
        if ($curl === false) {
            throw new RuntimeException('ไม่สามารถเริ่มเชื่อมต่อกับ Facebook ได้');
        }

        curl_setopt_array($curl, [
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_ENCODING => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERAGENT => 'facebookexternalhit/1.1',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$bodyTooLarge): int {
                if (strlen($body) + strlen($chunk) > 2000000) {
                    $bodyTooLarge = true;
                    return 0;
                }

                $body .= $chunk;
                return strlen($chunk);
            },
            CURLOPT_HEADERFUNCTION => static function ($handle, string $headerLine) use (&$location): int {
                if (preg_match('/^Location:\s*(.+?)\s*$/i', $headerLine, $matches) === 1) {
                    $location = $matches[1];
                }

                return strlen($headerLine);
            },
        ]);

        $requestSucceeded = curl_exec($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);

        if ($requestSucceeded === false) {
            if ($bodyTooLarge) {
                throw new RuntimeException('ข้อมูลตัวอย่างจาก Facebook มีขนาดใหญ่เกินกำหนด');
            }

            error_log('Unable to fetch Facebook slide preview: ' . $curlError);
            throw new RuntimeException('ดึงภาพตัวอย่างจาก Facebook ไม่สำเร็จ กรุณาตรวจลิงก์และลองอีกครั้ง');
        }

        if ($statusCode >= 300 && $statusCode < 400) {
            if ($location === null || $redirectCount === 5) {
                throw new RuntimeException('เปิดโพสต์ Facebook ไม่สำเร็จ กรุณาตรวจลิงก์และลองอีกครั้ง');
            }

            $currentUrl = app_facebook_preview_redirect_url($currentUrl, $location);
            continue;
        }

        if ($statusCode !== 200) {
            throw new RuntimeException('Facebook ไม่อนุญาตให้เข้าถึงโพสต์นี้ กรุณาใช้โพสต์สาธารณะ');
        }

        $html = $body;
        break;
    }

    $metadata = [];
    preg_match_all('/<meta\b[^>]*>/i', $html, $metaTags);
    foreach ($metaTags[0] as $metaTag) {
        if (preg_match('/\b(?:property|name)\s*=\s*(["\'])(.*?)\1/i', $metaTag, $propertyMatch) !== 1
            || preg_match('/\bcontent\s*=\s*(["\'])(.*?)\1/i', $metaTag, $contentMatch) !== 1) {
            continue;
        }

        $property = strtolower(html_entity_decode($propertyMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($property === 'og:image' && !isset($metadata[$property])) {
            $metadata[$property] = html_entity_decode($contentMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    $imageUrl = trim((string) ($metadata['og:image'] ?? ''));
    $imageParts = parse_url($imageUrl);
    $imageHost = strtolower((string) (is_array($imageParts) ? ($imageParts['host'] ?? '') : ''));
    if (filter_var($imageUrl, FILTER_VALIDATE_URL) === false
        || !is_array($imageParts)
        || strtolower((string) ($imageParts['scheme'] ?? '')) !== 'https'
        || ($imageHost !== 'fbcdn.net' && !str_ends_with($imageHost, '.fbcdn.net'))
        || strlen($imageUrl) > 2048) {
        throw new RuntimeException('โพสต์นี้ไม่มีภาพตัวอย่างสาธารณะที่ใช้งานได้');
    }

    return [
        'image_url' => $imageUrl,
        'caption' => 'ติดตามเรื่องราวและโปรโมชันล่าสุดจาก VOGUE KRABI',
    ];
}
