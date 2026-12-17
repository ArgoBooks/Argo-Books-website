<?php
declare(strict_types=1);

namespace Tests\Unit\Email;

use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

final class HtmlMailerHeadersTest extends TestCase
{
    private function buildMessage(array $headers): string
    {
        $mailer = new PHPMailer(true);
        $mailer->isHTML(true);
        $mailer->setFrom('noreply@argorobots.com', 'Argo Books');
        argo_prepare_html_mailer($mailer, 'maker@example.com', 'Hi', '<p>Hello</p>', [
            'fromEmail' => 'hello@slowsundaygames.com',
            'fromName' => 'Evan',
            'textBody' => 'Hello',
            'headers' => $headers,
        ]);
        $mailer->preSend();
        return $mailer->getSentMIMEMessage();
    }

    private function headerLines(string $message, string $name): array
    {
        $head = preg_split("/\r?\n\r?\n/", $message, 2)[0];
        return array_values(array_filter(preg_split("/\r?\n/", $head), fn (string $line) => stripos($line, $name . ':') === 0));
    }

    public function test_a_given_message_id_is_the_only_one(): void
    {
        $message = $this->buildMessage(['Message-ID: <creator-12-abc@slowsundaygames.com>']);
        $this->assertSame(['Message-ID: <creator-12-abc@slowsundaygames.com>'], $this->headerLines($message, 'Message-ID'));
    }

    public function test_threading_headers_stay_custom_headers(): void
    {
        $message = $this->buildMessage([
            'Message-ID: <creator-12-def@slowsundaygames.com>',
            'In-Reply-To: <creator-12-abc@slowsundaygames.com>',
            'References: <creator-12-abc@slowsundaygames.com>',
        ]);
        $this->assertCount(1, $this->headerLines($message, 'Message-ID'));
        $this->assertSame(['In-Reply-To: <creator-12-abc@slowsundaygames.com>'], $this->headerLines($message, 'In-Reply-To'));
        $this->assertSame(['References: <creator-12-abc@slowsundaygames.com>'], $this->headerLines($message, 'References'));
    }
}
