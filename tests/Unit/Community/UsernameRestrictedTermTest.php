<?php
declare(strict_types=1);

namespace Tests\Unit\Community;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/community/users/user_functions.php';

/** Sign-up and a later rename share one list, so a member cannot take a staff-looking name by renaming. */
final class UsernameRestrictedTermTest extends TestCase
{
    public function test_staff_words_are_found_in_any_case(): void
    {
        $this->assertSame('argo', username_restricted_term('ArgoSupport'));
        $this->assertSame('admin', username_restricted_term('the_ADMIN'));
        $this->assertSame('support', username_restricted_term('help-support'));
    }

    public function test_an_ordinary_name_passes(): void
    {
        $this->assertNull(username_restricted_term('baker_jane'));
    }
}
