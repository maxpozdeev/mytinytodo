<?php

use PHPUnit\Framework\TestCase;

/**
 * Tests for AbstractDatabase transaction helpers.
 */
class TransactionTest extends TestCase
{
    private SqliteDatabase $db;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('pdo_sqlite extension is required');
        }

        require_once(MTTINC. 'class.db.sqlite.php');
        $this->db = new SqliteDatabase();
        $this->db->connect(['filename' => ':memory:']);
        $this->db->ex('CREATE TABLE t (id INTEGER PRIMARY KEY, value TEXT)');
    }

    public function testTransactionCommitsAndReturnsResult(): void
    {
        $result = $this->db->transaction(function (): string {
            $this->db->ex('INSERT INTO t (value) VALUES (?)', ['ok']);
            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(1, $this->countRows());
        $this->assertFalse($this->db->inTransaction());
    }

    public function testTransactionRollsBackOnThrowable(): void
    {
        try {
            $this->db->transaction(function (): void {
                $this->db->ex('INSERT INTO t (value) VALUES (?)', ['bad']);
                throw new RuntimeException('boom');
            });
            $this->fail('RuntimeException expected');
        }
        catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertSame(0, $this->countRows());
        $this->assertFalse($this->db->inTransaction());
    }

    public function testNestedTransactionIsRejected(): void
    {
        try {
            $this->db->transaction(function (): void {
                $this->db->transaction(function (): void {
                });
            });
            $this->fail('LogicException expected');
        }
        catch (LogicException $e) {
            $this->assertSame('Nested transactions are not supported', $e->getMessage());
        }

        $this->assertFalse($this->db->inTransaction());
    }

    public function testRollbackIfActive(): void
    {
        $this->db->beginTransaction();
        $this->db->ex('INSERT INTO t (value) VALUES (?)', ['uncommitted']);
        $this->assertTrue($this->db->inTransaction());

        $this->db->rollbackIfActive();

        $this->assertFalse($this->db->inTransaction());
        $this->assertSame(0, $this->countRows());
    }

    private function countRows(): int
    {
        return (int)$this->db->sq('SELECT COUNT(*) FROM t');
    }
}
