<?php
declare(strict_types=1);

namespace Tests\Unit\Url;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/url_host.php';
require_once PROJECT_ROOT . '/referral_links.php';

/** A link the agent or the admin page saves must lead where the check says it does, in a browser and not only in parse_url(). */
final class StrictUrlHostTest extends TestCase
{
    public static function notOurSite(): array
    {
        return [
            'a backslash before userinfo, from the review' => ['https://evil.com\\@argorobots.com/'],
            'a backslash in the path' => ['https://argorobots.com\\.evil.com/'],
            'userinfo' => ['https://evil.com@argorobots.com/'],
            'userinfo with a password' => ['https://argorobots.com:x@evil.com/'],
            'an encoded backslash' => ['https://evil.com%5C@argorobots.com/'],
            'a tab in the host' => ["https://evil.com\t@argorobots.com/"],
            'a newline' => ["https://argorobots.com\n.evil.com/"],
            'a space' => ['https://evil.com /@argorobots.com/'],
            'an empty host' => ['https:///evil.com/'],
            'one slash' => ['https:/evil.com/'],
            'no scheme' => ['//argorobots.com/'],
            'not https' => ['http://argorobots.com/'],
            'a lookalike' => ['https://argorobots.com.evil.com/'],
            'a name that only ends the same' => ['https://notargorobots.com/'],
            'a bracketed address' => ['https://[::1]/'],
            'an encoded dot' => ['https://argorobots%2Ecom/'],
            'a trailing dot' => ['https://argorobots.com./'],
            'javascript' => ['javascript://argorobots.com/%0Aalert(1)'],
        ];
    }

    #[DataProvider('notOurSite')]
    public function test_an_address_that_could_lead_elsewhere_is_refused(string $url): void
    {
        $this->assertFalse(referral_is_site_url($url));
    }

    public function test_our_own_pages_pass(): void
    {
        foreach ([
            'https://argorobots.com/',
            'https://argorobots.com',
            'HTTPS://ArgoRobots.com/pricing/?source=x#top',
            'https://www.argorobots.com/downloads/',
            'https://dev.argorobots.com/',
            'https://argorobots.com:443/a?b=c@d',
            'https://argorobots.com/a#@evil.com',
        ] as $url) {
            $this->assertTrue(referral_is_site_url($url), $url);
        }
    }

    public function test_the_host_is_returned_lower_case_without_the_port(): void
    {
        $this->assertSame('docs.example.org', strict_url_host('http://Docs.Example.org:8080/x', ['http', 'https']));
        $this->assertNull(strict_url_host('ftp://example.org/', ['http', 'https']));
    }
}
