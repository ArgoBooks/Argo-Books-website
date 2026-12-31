<?php
declare(strict_types=1);

namespace Tests\Unit\Partners;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/partners/lib/member_list.php';

/** A partner's member list upload: reading the file, finding the two columns, the rows skipped and why, and how a new list changes the saved one. */
final class MemberListTest extends TestCase
{
    private ?string $previousKey = null;

    protected function setUp(): void
    {
        $this->previousKey = $_ENV['PORTAL_ENCRYPTION_KEY'] ?? null;
        $_ENV['PORTAL_ENCRYPTION_KEY'] = str_repeat('ab', 32);
    }

    protected function tearDown(): void
    {
        if ($this->previousKey === null) {
            unset($_ENV['PORTAL_ENCRYPTION_KEY']);
        } else {
            $_ENV['PORTAL_ENCRYPTION_KEY'] = $this->previousKey;
        }
    }

    public function testRowsKeepTheirSpreadsheetNumbersWhenBlankRowsAreDropped(): void
    {
        $list = member_list_from_matrix([
            ['', ''],
            ['Member no', 'Email'],
            ['A100', 'one@example.com'],
            ['', ''],
            ['A101', 'two@example.com'],
        ]);

        $this->assertSame(['Member no', 'Email'], $list['headers']);
        $this->assertSame([3, 5], array_column($list['rows'], 0));
        $this->assertSame(['A101', 'two@example.com'], $list['rows'][1][1]);
    }

    public function testABlankHeaderIsNamedByItsColumnAndShortRowsArePadded(): void
    {
        $list = member_list_from_matrix([
            ['Number', ''],
            ['A100'],
            ['A101', 'x', 'extra'],
        ]);

        $this->assertSame(['Number', 'Column 2', 'Column 3'], $list['headers']);
        $this->assertSame(['A100', '', ''], $list['rows'][0][1]);
    }

    public function testAFileWithOnlyAHeaderHasNoList(): void
    {
        $this->assertNull(member_list_from_matrix([['Member no', 'Email']]));
        $this->assertNull(member_list_from_matrix([]));
    }

    public function testACsvWithSemicolonsAndAByteOrderMarkIsRead(): void
    {
        $matrix = member_list_csv_matrix("\xEF\xBB\xBFMember no;Email\r\nA100;one@example.com\r\n");

        $this->assertSame('Member no', $matrix[0][0]);
        $this->assertSame(['A100', 'one@example.com'], array_slice($matrix[1], 0, 2));
    }

    public function testColumnsAreFoundByTheirHeaders(): void
    {
        $list = member_list_from_matrix([
            ['First name', 'Membership number', 'E-mail address', 'City'],
            ['Ana', 'PBA-0001', 'ana@example.com', 'Regina'],
        ]);

        $this->assertSame(['number' => 1, 'email' => 2], member_list_guess_columns($list['headers'], $list['rows']));
    }

    public function testColumnsAreFoundByWhatIsInThemWhenTheHeadersSayNothing(): void
    {
        $list = member_list_from_matrix([
            ['Name', 'Joined', 'Col A', 'Col B'],
            ['Ana', '2024-01-02', 'ana@example.com', 'X-1001'],
            ['Ben', '2024-01-02', 'ben@example.com', 'X-1002'],
            ['Cy', '2024-03-04', 'cy@example.com', 'X-1003'],
        ]);

        $this->assertSame(['number' => 3, 'email' => 2], member_list_guess_columns($list['headers'], $list['rows']));
    }

    public function testEachSkippedRowSaysWhy(): void
    {
        $list = member_list_from_matrix([
            ['Member no', 'Email'],
            ['A100', 'One@Example.com'],
            ['', ''],
            ['', 'not an email'],
            ['a 100', 'other@example.com'],
            ['A200', 'one@example.com'],
            ['A<300>', ''],
            ['#A400', ''],
        ]);
        $list['rows'][] = [9, ['', '']];

        $prepared = member_list_prepare($list, 0, 1);

        $this->assertSame(8, $prepared['read']);
        $this->assertSame([
            ['row' => 2, 'number' => 'A100', 'email' => 'one@example.com'],
            ['row' => 8, 'number' => 'A400', 'email' => ''],
        ], $prepared['ready']);
        $this->assertSame([
            ['row' => 4, 'reason' => "The email isn't a valid address: not an email"],
            ['row' => 5, 'reason' => 'Same membership number as row 2 (a 100)'],
            ['row' => 6, 'reason' => 'Same email as row 2 (one@example.com)'],
            ['row' => 7, 'reason' => "The membership number has characters a claim can't use: A<300>"],
            ['row' => 9, 'reason' => 'No membership number or email'],
        ], $prepared['skipped']);
    }

    public function testOnlyTheChosenColumnsAreKept(): void
    {
        $list = member_list_from_matrix([
            ['Name', 'Member no', 'Email'],
            ['Ana Smith', 'A100', 'ana@example.com'],
        ]);

        $prepared = member_list_prepare($list, 1, null);

        $this->assertSame([['row' => 2, 'number' => 'A100', 'email' => '']], $prepared['ready']);
    }

    public function testReplacingAListCountsTheMembersRemoved(): void
    {
        $diff = member_list_compare(['n:a', 'n:b', 'e:c'], ['n:a', 'n:d'], 'replace');

        $this->assertSame(['added' => 1, 'removed' => 2, 'unchanged' => 1, 'after' => 2], $diff);
    }

    public function testAddingToAListRemovesNobody(): void
    {
        $diff = member_list_compare(['n:a', 'n:b'], ['n:a', 'n:c', 'n:d'], 'add');

        $this->assertSame(['added' => 2, 'removed' => 0, 'unchanged' => 1, 'after' => 4], $diff);
    }

    public function testAMemberIsComparedByNumberWhenTheyHaveOne(): void
    {
        $partner = ['id' => 7];
        $identities = member_list_ready_identities($partner, [
            ['row' => 2, 'number' => 'A100', 'email' => 'one@example.com'],
            ['row' => 3, 'number' => '', 'email' => 'two@example.com'],
        ]);

        $this->assertSame('n:' . partner_member_hash(7, 'number', 'a 100'), $identities[0]);
        $this->assertSame('e:' . partner_member_hash(7, 'email', 'TWO@example.com'), $identities[1]);
        $this->assertNotSame($identities, member_list_ready_identities(['id' => 8], [
            ['row' => 2, 'number' => 'A100', 'email' => 'one@example.com'],
            ['row' => 3, 'number' => '', 'email' => 'two@example.com'],
        ]));
    }

    public function testThePreviewKeepsTheChoicesAndThePreparedRows(): void
    {
        $list = member_list_from_matrix([['Member no'], ['A100'], ['A100']]);

        $preview = member_list_preview(['id' => 3], $list, 'members.csv', 'something', 0, null);

        $this->assertSame(3, $preview['partner_id']);
        $this->assertSame('replace', $preview['mode']);
        $this->assertSame('members.csv', $preview['file_name']);
        $this->assertCount(1, $preview['ready']);
        $this->assertCount(1, $preview['skipped']);
    }

    public function testACellThatLooksLikeAFormulaIsMadeHarmless(): void
    {
        $csv = member_list_csv_text([['Membership number', 'Email'], ['=HYPERLINK("x")', '+1@example.com'], ['A100', 'a@example.com']]);

        $lines = explode("\n", trim($csv));
        $this->assertSame('"\'=HYPERLINK(""x"")",\'+1@example.com', $lines[1]);
        $this->assertSame('A100,a@example.com', $lines[2]);
    }
}
