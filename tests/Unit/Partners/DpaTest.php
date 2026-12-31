<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/partners/lib/dpa.php';

/**
 * The data processing agreement: its words, the PDF made from them, the signing form's checks, and the record and email a signature leaves.
 */
final class DpaTest extends DatabaseTestCase
{
    /** @var list<array{0: string, 1: array}> every email the code tried to send */
    private array $mail = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mail = [];
        premium_mail_fake(function (string $function, array $args): bool {
            $this->mail[] = [$function, $args];
            return true;
        });
    }

    protected function tearDown(): void
    {
        premium_mail_fake(null);
        parent::tearDown();
    }

    private function signature(): array
    {
        return [
            'organisation' => 'Prairie Bookkeepers Association',
            'signer_name' => 'Dana Whitfield',
            'signer_role' => 'Executive Director',
            'signer_email' => 'office@prairiebookkeepers.ca',
            'signed_at' => '2027-01-15 10:24:00',
            'ip_address' => '203.0.113.9',
        ];
    }

    /** Every piece of the agreement's text, for checks that run over all of it. */
    private function allText(): array
    {
        $text = [dpa_lede(), dpa_in_short()];
        foreach (dpa_sections() as $section) {
            $text[] = $section['title'];
            foreach ($section['blocks'] as [$type, $content]) {
                $text = array_merge($text, $type === 'ul' ? $content : [$content]);
            }
        }
        return $text;
    }

    public function testTheAgreementHasTwelveNumberedSections(): void
    {
        $titles = array_column(dpa_sections(), 'title');

        $this->assertCount(12, $titles);
        foreach ($titles as $i => $title) {
            $this->assertStringStartsWith(($i + 1) . '. ', $title);
        }
    }

    public function testTheAgreementCarriesTheTermsThePartnerWasPromised(): void
    {
        $text = implode(' ', $this->allText());

        $this->assertStringContainsString('within 72 hours', $text);
        $this->assertStringContainsString('within 10 working days', $text);
        $this->assertStringContainsString('at least 30 days before another company', $text);
        $this->assertStringContainsString('delete the member list within 30 days', $text);
        $this->assertStringContainsString('EU Standard Contractual Clauses and the UK Addendum', $text);
        $this->assertStringContainsString('laws of Canada', $text);
        $this->assertStringContainsString('controller of the list and we are its processor', $text);
    }

    public function testTheAgreementUsesNoDashAsAClauseBreak(): void
    {
        foreach ($this->allText() as $text) {
            $this->assertStringNotContainsString("\u{2014}", $text);
            $this->assertStringNotContainsString("\u{2013}", $text);
            $this->assertStringNotContainsString(' - ', $text);
        }
    }

    public function testThePageTextTurnsBoldAndLinksIntoTagsAndEscapesTheRest(): void
    {
        $html = dpa_inline_html('**What:** <b>numbers</b>, under our [Privacy Policy](/legal/privacy.php).', '/sub/');

        $this->assertSame('<strong>What:</strong> &lt;b&gt;numbers&lt;/b&gt;, under our <a class="link" href="/sub/legal/privacy.php">Privacy Policy</a>.', $html);
    }

    public function testThePdfTextWritesEachLinksAddressAfterIt(): void
    {
        $this->assertSame(
            'What: see the security page (argorobots.com/security/).',
            dpa_inline_plain('**What:** see the [security page](/security/).')
        );
    }

    public function testACompleteSigningFormHasNoErrors(): void
    {
        $fields = dpa_signature_fields([
            'organisation' => '  Prairie Bookkeepers Association ',
            'signer_name' => 'Dana Whitfield',
            'signer_role' => 'Executive Director',
            'signer_email' => ' Office@PrairieBookkeepers.ca ',
            'agree' => '1',
        ]);

        $this->assertSame([], $fields['errors']);
        $this->assertSame('Prairie Bookkeepers Association', $fields['organisation']);
        $this->assertSame('office@prairiebookkeepers.ca', $fields['signer_email']);
        $this->assertTrue($fields['agree']);
    }

    public function testAnEmptySigningFormSaysWhatToFixInEveryField(): void
    {
        $errors = dpa_signature_fields([])['errors'];

        $this->assertSame(['organisation', 'signer_name', 'signer_role', 'signer_email', 'agree'], array_keys($errors));
    }

    public function testASigningFormRefusesABadEmailAndAnOverlongName(): void
    {
        $errors = dpa_signature_fields([
            'organisation' => str_repeat('a', 151),
            'signer_name' => 'Dana',
            'signer_role' => 'Director',
            'signer_email' => 'not an email',
            'agree' => '1',
        ])['errors'];

        $this->assertSame(['organisation', 'signer_email'], array_keys($errors));
    }

    public function testTheUnsignedPdfIsAWholeDocumentWithLinesToSignByHand(): void
    {
        $pdf = dpa_pdf();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertStringContainsString('(Data Processing Agreement)', $pdf);
        $this->assertStringContainsString('12. Law', $pdf);
        $this->assertStringContainsString('(Signature)', $pdf);
        $this->assertStringNotContainsString('(Signed by)', $pdf);
    }

    public function testTheSignedPdfNamesTheSignerAndTheVersion(): void
    {
        $pdf = dpa_pdf($this->signature());

        $this->assertStringContainsString('(Prairie Bookkeepers Association)', $pdf);
        $this->assertStringContainsString('(Dana Whitfield, Executive Director)', $pdf);
        $this->assertStringContainsString('(203.0.113.9)', $pdf);
        $this->assertStringContainsString('(' . DPA_VERSION . ')', $pdf);
        $this->assertStringNotContainsString('(Signature)', $pdf);
    }

    public function testEveryObjectInThePdfIsWhereItsCrossReferenceTableSays(): void
    {
        $pdf = dpa_pdf($this->signature());

        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $start));
        $xref = substr($pdf, (int) $start[1]);
        $this->assertStringStartsWith('xref', $xref);
        preg_match_all('/^(\d{10}) 00000 n $/m', $xref, $offsets);
        $this->assertNotEmpty($offsets[1]);
        foreach ($offsets[1] as $i => $offset) {
            $this->assertSame(($i + 1) . ' 0 obj', substr($pdf, (int) $offset, strlen(($i + 1) . ' 0 obj')));
        }
    }

    public function testTheSignedCopysFileNameCarriesTheOrganisation(): void
    {
        $this->assertSame('argo-books-dpa-prairie-bookkeepers-association.pdf', dpa_pdf_filename('Prairie Bookkeepers Association!'));
        $this->assertSame('argo-books-dpa.pdf', dpa_pdf_filename());
    }

    public function testSigningRecordsTheSignatureWithThePdfsHashAndEmailsTheCopy(): void
    {
        $fields = dpa_signature_fields([
            'organisation' => 'Prairie Bookkeepers Association',
            'signer_name' => 'Dana Whitfield',
            'signer_role' => 'Executive Director',
            'signer_email' => 'office@prairiebookkeepers.ca',
            'agree' => '1',
        ]);

        $result = dpa_sign($this->pdo, $fields, null, '203.0.113.9', 'Test browser');

        $stmt = $this->pdo->prepare('SELECT * FROM partner_dpa_signatures WHERE id = ?');
        $stmt->execute([$result['id']]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('Prairie Bookkeepers Association', $row['organisation']);
        $this->assertSame(DPA_VERSION, $row['agreement_version']);
        $this->assertSame(hash('sha256', $result['pdf']), $row['pdf_sha256']);
        $this->assertSame(current_environment(), $row['environment']);
        $this->assertNull($row['partner_id']);
        $this->assertSame('203.0.113.9', $row['ip_address']);

        $this->assertTrue($result['emailed']);
        $this->assertCount(1, $this->mail);
        [$function, [$to, $subject, , $opts]] = $this->mail[0];
        $this->assertSame('partner_send_email', $function);
        $this->assertSame('office@prairiebookkeepers.ca', $to);
        $this->assertSame('Your signed Argo Books data processing agreement', $subject);
        $this->assertSame($result['pdf'], $opts['attachments'][0]['data']);
        $this->assertSame('argo-books-dpa-prairie-bookkeepers-association.pdf', $opts['attachments'][0]['name']);
        $this->assertSame('application/pdf', $opts['attachments'][0]['mime']);
    }

    public function testASignerWithNoAccountIsLinkedToNoPartner(): void
    {
        $this->assertNull(dpa_partner_for_signer($this->pdo, null, 'Prairie Bookkeepers Association'));
    }
}
