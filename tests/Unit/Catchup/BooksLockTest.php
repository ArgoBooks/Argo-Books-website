<?php
declare(strict_types=1);

namespace Tests\Unit\Catchup;

use PDO;
use RuntimeException;
use Tests\Helpers\DatabaseTestCase;

require_once PROJECT_ROOT . '/catch-up-bookkeeping/lib/jobs.php';

final class BooksLockTest extends DatabaseTestCase
{
    private mixed $savedAppEnv;
    private PDO $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedAppEnv = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'sandbox';
        // A second connection stands in for a second request working on the same books.
        $this->other = new PDO(
            "mysql:host={$_ENV['DB_HOST']};dbname={$_ENV['DB_NAME']};charset=utf8mb4",
            $_ENV['DB_USERNAME'],
            $_ENV['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    protected function tearDown(): void
    {
        if ($this->savedAppEnv === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $this->savedAppEnv;
        }
        parent::tearDown();
    }

    private function job(string $status): int
    {
        $id = cu_create_job($this->pdo, 'owner', '', '203.0.113.9', '')['id'];
        cu_save_books($this->pdo, $id, ['currency' => 'CAD', 'lines' => [['id' => 1]]], $status);
        return $id;
    }

    private function jobStatus(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT status FROM catchup_jobs WHERE id = ?');
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    }

    public function testOnlyOneRequestAtATimeWorksOnTheBooks(): void
    {
        $id = $this->job('ready');
        $this->assertSame('1', (string) $this->other->query("SELECT GET_LOCK('catchup_books_$id', 0)")->fetchColumn());
        try {
            $ran = false;
            $this->assertNull(cu_with_books_lock($this->pdo, $id, 0, function () use (&$ran): string {
                $ran = true;
                return 'changed';
            }));
            $this->assertFalse($ran);
        } finally {
            $this->other->query("SELECT RELEASE_LOCK('catchup_books_$id')")->fetchColumn();
        }

        $this->pdo->prepare("UPDATE catchup_jobs SET status = 'uploading' WHERE id = ?")->execute([$id]);
        // The work sees the job as it stands once the lock is held, not as it was read before.
        $this->assertSame('uploading', cu_with_books_lock($this->pdo, $id, 0, fn(array $job): string => $job['status']));
        $this->assertSame('1', (string) $this->other->query("SELECT IS_FREE_LOCK('catchup_books_$id')")->fetchColumn());
    }

    public function testTheBooksAreFreeAgainWhenTheWorkFails(): void
    {
        $id = $this->job('ready');
        try {
            cu_with_books_lock($this->pdo, $id, 0, function (): never {
                throw new RuntimeException('model went away');
            });
            $this->fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            $this->assertSame('model went away', $e->getMessage());
        }
        $this->assertSame('1', (string) $this->other->query("SELECT IS_FREE_LOCK('catchup_books_$id')")->fetchColumn());
    }

    public function testSavingTheBooksNeverUndoesAFileAddedMeanwhile(): void
    {
        $id = $this->job('building');
        // A file arrives while a sorting step is still running.
        $this->pdo->prepare("UPDATE catchup_jobs SET status = 'uploading' WHERE id = ?")->execute([$id]);

        cu_save_books($this->pdo, $id, ['currency' => 'CAD', 'lines' => [['id' => 1], ['id' => 2]]], 'ready', 'building');

        $this->assertSame('uploading', $this->jobStatus($id));
        $this->assertCount(2, cu_load_books(['id' => $id, 'books' => $this->pdo->query("SELECT books FROM catchup_jobs WHERE id = $id")->fetchColumn()])['lines']);

        cu_save_books($this->pdo, $id, ['currency' => 'CAD', 'lines' => [['id' => 1]]], 'building', 'uploading');
        $this->assertSame('building', $this->jobStatus($id));
    }
}
