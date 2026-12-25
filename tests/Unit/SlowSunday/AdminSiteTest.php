<?php
declare(strict_types=1);

namespace Tests\Unit\SlowSunday;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/admin/admin_site.php';

final class AdminSiteTest extends TestCase
{
    public function test_the_host_names_the_site(): void
    {
        $this->assertSame('slowsunday', admin_site('slowsundaygames.com'));
        $this->assertSame('slowsunday', admin_site('WWW.SlowSundayGames.com:443'));
        $this->assertSame('argo', admin_site('argorobots.com'));
        $this->assertSame('both', admin_site('dev.argorobots.com'));
        $this->assertSame('both', admin_site('localhost'));
        $this->assertSame('both', admin_site(''));
    }

    public function test_each_page_opens_on_its_own_site(): void
    {
        $this->assertSame('https://slowsundaygames.com/admin/pixel-twin/?range=7d', admin_site_redirect('argo', '/admin/pixel-twin/index.php', '/admin/pixel-twin/?range=7d'));
        $this->assertNull(admin_site_redirect('argo', '/admin/license/index.php', '/admin/license/'));
        $this->assertNull(admin_site_redirect('argo', '/admin/index.php', '/admin/'));

        $this->assertSame('https://argorobots.com/admin/license/', admin_site_redirect('slowsunday', '/admin/license/index.php', '/admin/license/'));
        $this->assertSame('/admin/slowsunday-stats/', admin_site_redirect('slowsunday', '/admin/index.php', '/admin/'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-stats/index.php', '/admin/slowsunday-stats/'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-outreach/index.php', '/admin/slowsunday-outreach/'));
        $this->assertSame('https://slowsundaygames.com/admin/slowsunday-outreach/', admin_site_redirect('argo', '/admin/slowsunday-outreach/index.php', '/admin/slowsunday-outreach/'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-players/index.php', '/admin/slowsunday-players/'));
        $this->assertSame('https://slowsundaygames.com/admin/slowsunday-players/?game=farmus', admin_site_redirect('argo', '/admin/slowsunday-players/index.php', '/admin/slowsunday-players/?game=farmus'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-boards/index.php', '/admin/slowsunday-boards/'));
        $this->assertSame('https://slowsundaygames.com/admin/slowsunday-boards/?board=daily:2026-12-22', admin_site_redirect('argo', '/admin/slowsunday-boards/index.php', '/admin/slowsunday-boards/?board=daily:2026-12-22'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-news/index.php', '/admin/slowsunday-news/?download=1'));
        $this->assertSame('https://slowsundaygames.com/admin/slowsunday-news/', admin_site_redirect('argo', '/admin/slowsunday-news/index.php', '/admin/slowsunday-news/'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/slowsunday-affiliates/index.php', '/admin/slowsunday-affiliates/'));
        $this->assertSame('https://slowsundaygames.com/admin/slowsunday-affiliates/', admin_site_redirect('argo', '/admin/slowsunday-affiliates/index.php', '/admin/slowsunday-affiliates/'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/login.php', '/admin/login.php'));
        $this->assertNull(admin_site_redirect('slowsunday', '/admin/logout.php', '/admin/logout.php'));
    }

    public function test_dev_and_local_copies_reach_every_page(): void
    {
        $this->assertNull(admin_site_redirect('both', '/argo-books-website/admin/pixel-twin/index.php', '/argo-books-website/admin/pixel-twin/'));
        $this->assertNull(admin_site_redirect('both', '/argo-books-website/admin/license/index.php', '/argo-books-website/admin/license/'));
        $this->assertNull(admin_site_redirect('both', '/argo-books-website/admin/index.php', '/argo-books-website/admin/'));
    }
}
