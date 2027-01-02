<?php
declare(strict_types=1);

namespace Tests\Unit\Portal;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/api/portal/_connect_result_page.php';

/** The page Razorpay's OAuth redirect ends on, and the shared result page the other providers keep using. */
final class RazorpayConnectPageTest extends TestCase
{
    private function render(callable $show): string
    {
        ob_start();
        $show();
        return (string) ob_get_clean();
    }

    public function test_a_connection_is_a_success_page(): void
    {
        $page = razorpay_result_page('connected');

        $this->assertTrue($page['success']);
        $this->assertSame('Razorpay has been connected successfully!', $page['message']);
        $this->assertNull($page['hint']);
    }

    public function test_a_refusal_says_to_try_again_and_choose_authorize(): void
    {
        $page = razorpay_result_page('access_denied');

        $this->assertFalse($page['success']);
        $this->assertSame('Not Connected', $page['title']);
        $this->assertSame("Razorpay wasn't given access.", $page['message']);
        $this->assertStringContainsString('click Try Again in Argo Books and choose Authorize', (string) $page['hint']);
    }

    public function test_an_account_not_activated_says_to_finish_activation(): void
    {
        $page = razorpay_result_page('merchant_rejected');

        $this->assertFalse($page['success']);
        $this->assertSame("Your Razorpay account isn't activated for payments yet.", $page['message']);
        $this->assertStringContainsString('Finish activation in your Razorpay dashboard', (string) $page['hint']);
    }

    public function test_an_unused_link_and_any_other_outcome_are_failures(): void
    {
        $this->assertFalse(razorpay_result_page('expired')['success']);
        $this->assertStringContainsString('expired', razorpay_result_page('expired')['message']);

        $this->assertSame(razorpay_result_page('failed'), razorpay_result_page('something_new'));
        $this->assertSame('Connection Failed', razorpay_result_page('failed')['title']);
    }

    public function test_the_page_shows_the_razorpay_title_message_and_hint(): void
    {
        $page = razorpay_result_page('access_denied');
        $html = $this->render(fn () => show_result_page($page['success'], $page['message'], '', $page['hint'], $page['title']));

        $this->assertStringContainsString('<title>Not Connected - Argo Books</title>', $html);
        $this->assertStringContainsString('Razorpay wasn&#039;t given access.', $html);
        $this->assertStringContainsString('choose Authorize.', $html);
        $this->assertStringNotContainsString('Connection Failed', $html);
    }

    public function test_the_other_providers_keep_their_wording(): void
    {
        $success = $this->render(fn () => show_result_page(true, 'Square has been connected successfully!'));
        $this->assertStringContainsString('Connection Successful', $success);
        $this->assertStringContainsString('It may take a few seconds for the app to update.', $success);

        $failure = $this->render(fn () => show_result_page(false, 'Missing state parameter.'));
        $this->assertStringContainsString('Connection Failed', $failure);
        $this->assertStringContainsString('You can close this window and try again from Argo Books.', $failure);
    }

    public function test_the_message_is_escaped(): void
    {
        $html = $this->render(fn () => show_result_page(false, 'Authorization was denied: <script>x</script>'));

        $this->assertStringNotContainsString('<script>x</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
