<?php
declare(strict_types=1);

namespace Tests\Unit\Email;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/api/invoice/invoice_email_sender.php';

final class InvoiceEmailAttachmentsTest extends TestCase
{
    public function test_no_attachments_when_none_sent(): void
    {
        $this->assertSame([], \InvoiceEmailSender::attachments(['to' => 'a@example.com']));
    }

    public function test_pdf_and_xml_are_both_attached_with_their_types(): void
    {
        $attachments = \InvoiceEmailSender::attachments([
            'pdfAttachment' => base64_encode('%PDF-1.7'),
            'pdfFilename' => 'RE-2027-0001.pdf',
            'xmlAttachment' => base64_encode('<Invoice/>'),
            'xmlFilename' => 'RE-2027-0001.xml',
        ]);

        $this->assertSame([
            ['content' => '%PDF-1.7', 'name' => 'RE-2027-0001.pdf', 'type' => 'application/pdf'],
            ['content' => '<Invoice/>', 'name' => 'RE-2027-0001.xml', 'type' => 'application/xml'],
        ], $attachments);
    }

    public function test_an_unsafe_or_wrong_xml_name_falls_back_to_invoice_xml(): void
    {
        $wrongExtension = \InvoiceEmailSender::attachments(['xmlAttachment' => base64_encode('<x/>'), 'xmlFilename' => 'invoice.exe']);
        $this->assertSame('invoice.xml', $wrongExtension[0]['name']);

        $injected = \InvoiceEmailSender::attachments(['xmlAttachment' => base64_encode('<x/>'), 'xmlFilename' => "../a\r\nBcc: x.xml"]);
        $this->assertStringNotContainsString("\n", $injected[0]['name']);
        $this->assertStringNotContainsString('/', $injected[0]['name']);
    }

    public function test_xml_that_is_not_base64_is_refused(): void
    {
        $this->expectException(\Exception::class);
        \InvoiceEmailSender::attachments(['xmlAttachment' => '***not base64***']);
    }
}
