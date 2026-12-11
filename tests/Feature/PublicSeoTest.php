<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_exposes_canonical_description_and_organization_schema(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $html = $response->getContent();
        $expectedUrl = rtrim(url('/'), '/') . '/';

        $this->assertStringContainsString('<link rel="canonical" href="' . $expectedUrl . '">', $html);
        $this->assertStringContainsString('name="description" content="TriFair', $html);

        $this->assertSame(
            1,
            preg_match('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $html, $matches)
        );

        $schema = json_decode($matches[1], true);

        $this->assertIsArray($schema);
        $this->assertSame('https://schema.org', $schema['@context']);
        $this->assertSame('Organization', $schema['@type']);
        $this->assertSame('TriFair', $schema['name']);
        $this->assertSame($expectedUrl, $schema['url']);
        $this->assertSame(
            'Motorcycle operator rating system for Solano, Nueva Vizcaya.',
            $schema['description']
        );
    }

    public function test_sitemap_contains_only_public_pages(): void
    {
        $path = public_path('sitemap.xml');
        $this->assertFileExists($path);

        $xml = simplexml_load_file($path);
        $this->assertNotFalse($xml);

        $urls = [];
        foreach ($xml->url as $entry) {
            $urls[] = (string) $entry->loc;
        }

        $this->assertSame([
            'https://trifair-lgu-solano.com/',
            'https://trifair-lgu-solano.com/privacy.html',
            'https://trifair-lgu-solano.com/terms.html',
        ], $urls);

        foreach ($urls as $url) {
            $this->assertStringNotContainsString('/login', $url);
            $this->assertStringNotContainsString('/register', $url);
            $this->assertStringNotContainsString('/dashboard', $url);
            $this->assertStringNotContainsString('/rate/', $url);
            $this->assertStringNotContainsString('/proof/', $url);
        }
    }

    public function test_llms_txt_lists_only_public_pages(): void
    {
        $path = public_path('llms.txt');
        $this->assertFileExists($path);

        $contents = file_get_contents($path);
        $this->assertStringContainsString('https://trifair-lgu-solano.com/', $contents);
        $this->assertStringContainsString('https://trifair-lgu-solano.com/privacy.html', $contents);
        $this->assertStringContainsString('https://trifair-lgu-solano.com/terms.html', $contents);
        $this->assertStringNotContainsString('/login', $contents);
        $this->assertStringNotContainsString('/register', $contents);
        $this->assertStringNotContainsString('/dashboard', $contents);
    }

    public function test_robots_txt_points_at_the_public_sitemap(): void
    {
        $contents = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('User-agent: *', $contents);
        $this->assertStringContainsString('Disallow:', $contents);
        $this->assertStringContainsString(
            'Sitemap: https://trifair-lgu-solano.com/sitemap.xml',
            $contents
        );
    }
}
