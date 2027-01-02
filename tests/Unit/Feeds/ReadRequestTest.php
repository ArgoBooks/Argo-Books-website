<?php
declare(strict_types=1);

namespace Tests\Unit\Feeds;

use FeedsBadRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/api/feeds/lib/feeds.php';

final class ReadRequestTest extends TestCase
{
    public function testSquareOrdersSearchesCompletedOrdersByClosedAt(): void
    {
        $request = feeds_read_request('square', 'orders', [
            'location_ids' => ['L1', 'L2'],
            'closed_from' => '2026-12-28T00:00:00-08:00',
            'closed_to' => '2026-12-29T00:00:00-08:00',
            'cursor' => 'abc123',
        ]);

        $this->assertSame('POST', $request['method']);
        $this->assertSame('/v2/orders/search', $request['path']);
        $this->assertSame([
            'location_ids' => ['L1', 'L2'],
            'query' => [
                'filter' => [
                    'state_filter' => ['states' => ['COMPLETED']],
                    'date_time_filter' => ['closed_at' => ['start_at' => '2026-12-28T00:00:00-08:00', 'end_at' => '2026-12-29T00:00:00-08:00']],
                ],
                'sort' => ['sort_field' => 'CLOSED_AT', 'sort_order' => 'ASC'],
            ],
            'limit' => 500,
            'return_entries' => false,
            'cursor' => 'abc123',
        ], $request['json']);
    }

    public function testSquarePaymentsAndPayoutsAreGetsWithTheirQuery(): void
    {
        $params = ['location_id' => 'L1', 'begin_time' => '2026-12-28T08:00:00Z', 'end_time' => '2026-12-29T08:00:00Z'];

        $payments = feeds_read_request('square', 'payments', $params);
        $this->assertSame('GET', $payments['method']);
        $this->assertSame('/v2/payments?location_id=L1&begin_time=2026-12-28T08%3A00%3A00Z&end_time=2026-12-29T08%3A00%3A00Z&sort_order=ASC&limit=100', $payments['path']);

        $payouts = feeds_read_request('square', 'payouts', $params + ['cursor' => 'next']);
        $this->assertSame('/v2/payouts?location_id=L1&begin_time=2026-12-28T08%3A00%3A00Z&end_time=2026-12-29T08%3A00%3A00Z&limit=100&cursor=next', $payouts['path']);

        $this->assertStringStartsWith('/v2/refunds?', feeds_read_request('square', 'refunds', $params)['path']);
    }

    public function testQontoTransactionsAskForAttachmentsVatAndPendingWhenWanted(): void
    {
        $request = feeds_read_request('qonto', 'transactions', [
            'bank_account_id' => '018f71cf-5ed1-7b5c-9d6b-1a2b3c4d5e6f',
            'updated_at_from' => '2026-12-01T00:00:00.000Z',
            'include_pending' => true,
            'page' => 2,
        ]);

        $this->assertSame('GET', $request['method']);
        $this->assertSame(
            '/v2/transactions?bank_account_id=018f71cf-5ed1-7b5c-9d6b-1a2b3c4d5e6f&updated_at_from=2026-12-01T00%3A00%3A00.000Z'
            . '&status[]=completed&status[]=pending&status[]=declined&status[]=reversed&includes[]=attachments&includes[]=vat_details&sort_by=updated_at%3Aasc&per_page=100&page=2',
            $request['path']
        );

        $completedOnly = feeds_read_request('qonto', 'transactions', ['bank_account_id' => 'acc-1', 'updated_at_from' => '2026-12-01T00:00:00Z']);
        $this->assertStringNotContainsString('pending', $completedOnly['path']);
        $this->assertStringEndsWith('&page=1', $completedOnly['path']);
    }

    public function testQontoAttachmentAndOrganization(): void
    {
        $this->assertSame('/v2/attachments/att-1', feeds_read_request('qonto', 'attachment', ['id' => 'att-1'])['path']);
        $this->assertSame('/v2/organization', feeds_read_request('qonto', 'organization', [])['path']);
    }

    #[DataProvider('badRequests')]
    public function testBadOpsAndParamsAreRefused(string $provider, string $op, array $params): void
    {
        $this->expectException(FeedsBadRequest::class);
        feeds_read_request($provider, $op, $params);
    }

    public static function badRequests(): array
    {
        $times = ['closed_from' => '2026-12-28T00:00:00Z', 'closed_to' => '2026-12-29T00:00:00Z'];
        return [
            'unknown Square op' => ['square', 'transactions', []],
            'Qonto op on Square' => ['square', 'organization', []],
            'no locations' => ['square', 'orders', ['location_ids' => []] + $times],
            'eleven locations' => ['square', 'orders', ['location_ids' => array_fill(0, 11, 'L1')] + $times],
            'date without time' => ['square', 'orders', ['location_ids' => ['L1'], 'closed_from' => '2026-12-28', 'closed_to' => '2026-12-29T00:00:00Z']],
            'id with a slash' => ['square', 'payments', ['location_id' => '../v2/x', 'begin_time' => '2026-12-28T00:00:00Z', 'end_time' => '2026-12-29T00:00:00Z']],
            'cursor with a space' => ['square', 'payouts', ['location_id' => 'L1', 'begin_time' => '2026-12-28T00:00:00Z', 'end_time' => '2026-12-29T00:00:00Z', 'cursor' => 'a b']],
            'page 101' => ['qonto', 'transactions', ['bank_account_id' => 'a', 'updated_at_from' => '2026-12-01T00:00:00Z', 'page' => 101]],
            'pending as text' => ['qonto', 'transactions', ['bank_account_id' => 'a', 'updated_at_from' => '2026-12-01T00:00:00Z', 'include_pending' => 'yes']],
            'attachment without id' => ['qonto', 'attachment', []],
        ];
    }
}
