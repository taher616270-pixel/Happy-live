<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * The list of leaked tables is a static, so it outlives the class that filled it. A class that commits on purpose filled TestCase's list, and the next class
 * with leaksAreErrors() failed for it. Each class answers for its own rows only, one that does leak still fails, and the
 * message names the class, the table and the rows.
 *
 * The classes below are driven as PHPUnit drives a class: setUp() remembers, tearDownAfterClass() puts back. They are never run as tests.
 */
final class LeakIsChargedToTheClassThatLeakedTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const TABLE = 'zz_leak_is_charged';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('DROP TABLE IF EXISTS `' . self::TABLE . '`');
        DB::statement('CREATE TABLE `' . self::TABLE . '` (id INT PRIMARY KEY, user_id BIGINT, amount DECIMAL(10,2), status VARCHAR(50), api_token VARCHAR(50), phone VARCHAR(50), note VARCHAR(50))');
        DB::statement('INSERT INTO `' . self::TABLE . '` (id, user_id, amount, status) VALUES (1, 70, 10, \'open\')');
    }

    protected function tearDown(): void
    {
        // a case that stopped half way must not leave its snapshot to the next class
        foreach ([TestCase::class, TransactionalFixture::class, SiblingsFixture::class] as $class) {
            (new \ReflectionProperty($class, 'found'))->setValue(null, null);
            (new \ReflectionProperty($class, 'leaked'))->setValue(null, []);
        }
        DB::statement('DROP TABLE IF EXISTS `' . self::TABLE . '`');
        parent::tearDown();
    }

    public function test_a_class_that_leaks_nothing_does_not_fail_for_the_class_before_it(): void
    {
        (new CommitsOnPurposeFixture('x'))->remember();
        $this->leak(2);
        $this->assertNull($this->endOf(CommitsOnPurposeFixture::class), 'a class that commits on purpose only has its rows taken back');
        $this->assertSame([1], $this->ids());

        (new TransactionalFixture('x'))->remember();
        $this->assertNull($this->endOf(TransactionalFixture::class), 'it wrote nothing: the rows were of the class before it');
    }

    public function test_the_same_holds_for_two_classes_that_share_one_copy_of_the_trait(): void
    {
        (new CommittingSiblingFixture('x'))->remember();
        $this->leak(2);
        $this->assertNull($this->endOf(CommittingSiblingFixture::class));

        // its tests never remembered the database
        $this->assertNull($this->endOf(TransactionalSiblingFixture::class));
    }

    public function test_a_class_that_leaks_still_fails_and_the_message_names_it_the_table_and_the_rows(): void
    {
        (new CommitsOnPurposeFixture('x'))->remember();
        $this->leak(2);
        $this->endOf(CommitsOnPurposeFixture::class);

        (new TransactionalFixture('x'))->remember();
        $this->leak(3);
        DB::statement('UPDATE `' . self::TABLE . '` SET amount = 11 WHERE id = 1');
        $message = (string) $this->endOf(TransactionalFixture::class);

        $this->assertStringContainsString('The class ' . TransactionalFixture::class . ' leaked rows into: ' . self::TABLE, $message);
        $this->assertStringContainsString(self::TABLE . ': 2 added, 1 gone', $message);
        $this->assertStringContainsString('+ id=3, user_id=77, amount=150.50, status=paid, api_token=(hidden), phone=(hidden), note=(text, 11 bytes)', $message);
        $this->assertStringContainsString('+ id=1, user_id=70, amount=11.00, status=open', $message);
        $this->assertStringContainsString('- id=1, user_id=70, amount=10.00, status=open', $message);
        $this->assertStringNotContainsString('id=2,', $message, 'the row of the class before it');
        foreach (['abcdef', '20100000', 'Free Text'] as $private) {
            $this->assertStringNotContainsString($private, $message);
        }
        $this->assertSame([1], $this->ids(), 'and the rows are taken back');
    }

    public function test_a_class_without_its_own_copy_of_the_trait_still_fails_on_its_leak(): void
    {
        (new TransactionalWithoutTraitFixture('x'))->remember();
        $this->leak(4);
        $message = (string) $this->endOf(TransactionalWithoutTraitFixture::class);

        $this->assertStringContainsString('The class ' . TransactionalWithoutTraitFixture::class . ' leaked rows into: ' . self::TABLE, $message);
        $this->assertStringContainsString('+ id=4, ', $message);
        $this->assertSame([1], $this->ids());
    }

    public function test_rows_of_a_class_that_never_put_the_database_back_are_not_blamed_on_the_next_class_alone(): void
    {
        (new CommitsOnPurposeFixture('x'))->remember();
        $this->leak(5);
        (new TransactionalWithoutTraitFixture('x'))->remember();
        $message = (string) $this->endOf(TransactionalWithoutTraitFixture::class);

        $this->assertStringContainsString('the database was remembered by ' . CommitsOnPurposeFixture::class, $message);
        $this->assertStringContainsString('+ id=5, ', $message);
    }

    private function leak(int $id): void
    {
        DB::statement('INSERT INTO `' . self::TABLE . '` (id, user_id, amount, status, api_token, phone, note) VALUES (?, 77, 150.5, \'paid\', \'abcdef\', \'20100000\', \'Free Text 9\')', [$id]);
    }

    /** @return list<int> */
    private function ids(): array
    {
        return array_map('intval', DB::table(self::TABLE)->orderBy('id')->pluck('id')->all());
    }

    /** @param class-string<TestCase> $class */
    private function endOf(string $class): ?string
    {
        try {
            $class::tearDownAfterClass();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }
}

/** commits on purpose, remembered by TestCase (no trait of its own) */
class CommitsOnPurposeFixture extends TestCase
{
    public function remember(): void
    {
        $this->rememberTheDatabase();
    }
}

/** runs in a transaction and has its own copy of the trait, as EntityStopSwitchMissingMeansFrozenTest */
class TransactionalFixture extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    protected static function leaksAreErrors(): bool
    {
        return true;
    }

    public function remember(): void
    {
        $this->rememberTheDatabase();
    }
}

class TransactionalWithoutTraitFixture extends CommitsOnPurposeFixture
{
    protected static function leaksAreErrors(): bool
    {
        return true;
    }
}

/** two classes under one parent that uses the trait: they share its statics */
abstract class SiblingsFixture extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    public function remember(): void
    {
        $this->rememberTheDatabase();
    }
}

class CommittingSiblingFixture extends SiblingsFixture
{
}

class TransactionalSiblingFixture extends SiblingsFixture
{
    protected static function leaksAreErrors(): bool
    {
        return true;
    }
}
