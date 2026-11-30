<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Email links use app.url; on Render a missing or stale *.onrender.com APP_URL becomes the live address. */
class AppUrlTest extends TestCase
{
    private array $saved = [];

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $value) {
            $value === false ? putenv($key) : putenv($key.'='.$value);
            if ($value === false) { unset($_ENV[$key], $_SERVER[$key]); } else { $_ENV[$key] = $_SERVER[$key] = $value; }
        }
        parent::tearDown();
    }

    private function urlWith(?string $appUrl, ?string $renderUrl): string
    {
        foreach (['APP_URL' => $appUrl, 'RENDER_EXTERNAL_URL' => $renderUrl] as $key => $value) {
            $this->saved[$key] ??= getenv($key);
            if ($value === null) { putenv($key); unset($_ENV[$key], $_SERVER[$key]); } else { putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value; }
        }

        return (require config_path('app.php'))['url'];
    }

    public static function cases(): array
    {
        return [
            'stale Render address is replaced' => ['https://compassv1.onrender.com', 'https://compassv1-lyfm.onrender.com', 'https://compassv1-lyfm.onrender.com'],
            'missing APP_URL uses Render' => [null, 'https://compassv1-lyfm.onrender.com', 'https://compassv1-lyfm.onrender.com'],
            'matching Render address is kept' => ['https://compassv1-lyfm.onrender.com', 'https://compassv1-lyfm.onrender.com/', 'https://compassv1-lyfm.onrender.com'],
            'custom domain is kept' => ['https://compass.school.edu.ph', 'https://compassv1-lyfm.onrender.com', 'https://compass.school.edu.ph'],
            'outside Render APP_URL is used' => ['http://127.0.0.1:8000', null, 'http://127.0.0.1:8000'],
        ];
    }

    #[DataProvider('cases')]
    public function test_email_link_address(?string $appUrl, ?string $renderUrl, string $expected): void
    {
        $this->assertSame($expected, $this->urlWith($appUrl, $renderUrl));
    }
}
