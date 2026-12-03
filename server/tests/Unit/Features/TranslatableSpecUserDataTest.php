<?php

namespace Tests\Unit\Features;

use App\Features\TranslatableSpec;
use PHPUnit\Framework\TestCase;

/** the translatable scanner reads the columns a migration gives the declared table, not every word in the file */
class TranslatableSpecUserDataTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/tspec_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/Database/Migrations', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/Database/Migrations/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($this->dir . '/Database/Migrations');
        rmdir($this->dir . '/Database');
        rmdir($this->dir);
    }

    /** @return list<string> the codes */
    private function codes(string $table, string $migration): array
    {
        file_put_contents($this->dir . '/Database/Migrations/2026_01_01_000000_m.php', "<?php\n" . $migration);
        $problems = TranslatableSpec::problems(
            [['table' => $table, 'column' => 'name', 'max_length' => 100, 'written_by' => 'admin']],
            ['slots' => ['data' => ['tables' => [$table]]]],
            $this->dir,
        );

        return array_values(array_unique(array_column($problems, 'code')));
    }

    public function test_audit_columns_of_an_admin_table_are_not_a_users_row(): void
    {
        $this->assertSame([], $this->codes('wares', "Schema::table('wares', function (Blueprint \$t) {\n \$t->unsignedBigInteger('created_by')->nullable();\n \$t->unsignedBigInteger('updated_by')->nullable();\n});"));
    }

    public function test_a_user_id_of_another_table_in_the_same_file_is_not_this_tables(): void
    {
        $m = "Schema::table('wares', function (Blueprint \$t) {\n \$t->string('name');\n});\n"
            . "DB::table('admin_role_users')->where('user_id', 1)->get();\n"
            . "Schema::create('admin_role_users', function (Blueprint \$t) {\n \$t->unsignedBigInteger('user_id');\n});";
        $this->assertSame([], $this->codes('wares', $m));
    }

    public function test_a_user_id_on_the_declared_table_is_still_refused(): void
    {
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::create('wares', function (Blueprint \$t) {\n \$t->id();\n \$t->foreignId('user_id');\n \$t->string('name');\n});"));
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::table('wares', function (Blueprint \$t) {\n if (true) { \$t->unsignedBigInteger('owner_id'); }\n});"));
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "DB::statement('ALTER TABLE wares ADD COLUMN `sender_id` BIGINT NULL');"));
    }

    public function test_a_migration_naming_two_tables_counts_each_one_right(): void
    {
        $m = "Schema::create('wares', function (Blueprint \$t) {\n \$t->id();\n \$t->string('name');\n});\n"
            . "Schema::create('ware_orders', function (Blueprint \$t) {\n \$t->id();\n \$t->foreignId('user_id')->constrained('users');\n});";
        $this->assertSame([], $this->codes('wares', $m));
        $this->assertSame(['translatable_user_data'], $this->codes('ware_orders', $m));
    }

    public function test_a_file_that_names_the_table_some_other_way_is_read_whole(): void
    {
        $m = "const T = 'wares';\nSchema::create(self::T, function (Blueprint \$t) {\n \$t->foreignId('user_id');\n});";
        $this->assertSame(['translatable_user_data'], $this->codes('wares', $m));
    }

    public function test_a_file_that_only_mentions_the_table_defines_no_column_of_it(): void
    {
        $m = "DB::table('admin_menu')->where('uri', 'wares')->update(['title' => 'Products']);
"
            . "foreach ([['admin_role_permissions', 'role_id'], ['admin_user_permissions', 'user_id']] as [\$pivot, \$owner]) {}";
        $this->assertSame([], $this->codes('wares', $m));
    }

    public function test_a_definition_that_is_not_a_closure_written_there_is_read_whole(): void
    {
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::create('wares', \$build);\n\$build = function (Blueprint \$t) {\n \$t->foreignId('user_id');\n};"));
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::create('wares', [self::class, 'build']);\nfunction build(Blueprint \$t) {\n \$t->unsignedBigInteger('owner_id');\n}"));
    }

    public function test_a_raw_create_table_is_read_past_a_quote_and_with_bare_column_names(): void
    {
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "DB::statement(\"CREATE TABLE wares (id INT, name VARCHAR(50) DEFAULT 'x', author_id BIGINT)\");"));
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "DB::statement('ALTER TABLE wares ADD user_id BIGINT NULL');"));
        $this->assertSame([], $this->codes('wares', "DB::statement(\"CREATE TABLE wares (id INT, name VARCHAR(50) DEFAULT 'x')\");"));
    }

    /** @param array<string, string> $files name => migration body (after the opening tag) */
    private function codesOfFiles(string $table, array $files): array
    {
        foreach ($files as $name => $body) {
            file_put_contents($this->dir . "/Database/Migrations/{$name}.php", "<?php\n" . $body);
        }
        $problems = TranslatableSpec::problems(
            [['table' => $table, 'column' => 'name', 'max_length' => 100, 'written_by' => 'admin']],
            ['slots' => ['data' => ['tables' => [$table]]]],
            $this->dir,
        );

        return array_values(array_unique(array_column($problems, 'code')));
    }

    private function createFamilyTables(): array
    {
        return [
            '2026_01_01_000000_create' => "Schema::create('families', function (Blueprint \$t) { \$t->id(); });\n"
                . "Schema::create('family_user', function (Blueprint \$t) { \$t->id(); \$t->unsignedBigInteger('user_id'); });\n"
                . "Schema::create('family_levels', function (Blueprint \$t) { \$t->id(); \$t->string('name'); \$t->integer('sort'); });",
        ];
    }

    /** Family 2026_10_21_090000: one DEAD map for three tables, the table name a variable: the columns of the other two were read as family_levels' */
    public function test_the_columns_a_migration_keeps_for_other_tables_are_not_the_declared_tables(): void
    {
        $drop = "return new class {\n"
            . "    private const DEAD = [\n"
            . "        'families' => ['is_success' => ['tinyint', true, 1], 'update_user_id' => ['bigint', true, null]],\n"
            . "        'family_user' => ['type' => ['tinyint', true, null], 'ope_user_id' => ['bigint', true, null]],\n"
            . "        'family_levels' => ['type' => ['tinyint', true, null], 'sort' => ['int', false, 0]],\n"
            . "    ];\n"
            . "    public function up(): void { \$this->dropFrom('family_levels'); }\n"
            . "    private function dropFrom(string \$table): void { Schema::table(\$table, fn (Blueprint \$t) => \$t->dropColumn(['type', 'sort'])); }\n"
            . "};";

        $this->assertSame([], $this->codesOfFiles('family_levels', $this->createFamilyTables() + ['2026_10_21_090000_drop' => $drop]));
    }

    public function test_the_same_file_still_refuses_a_table_whose_own_block_holds_a_user_column(): void
    {
        $drop = "return new class {\n"
            . "    private const DEAD = [\n"
            . "        'family_user' => ['ope_user_id' => ['bigint', true, null]],\n"
            . "        'family_levels' => ['owner_id' => ['bigint', true, null]],\n"
            . "    ];\n"
            . "    public function up(): void { Schema::table(\$table, fn (Blueprint \$t) => \$t->integer('x')); }\n"
            . "};";

        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('family_levels', $this->createFamilyTables() + ['2026_10_21_090000_drop' => $drop]));
    }

    public function test_a_column_the_migration_takes_off_the_table_is_not_one_it_has(): void
    {
        $this->assertSame([], $this->codes('wares', "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropColumn('user_id');\n});"));
        $this->assertSame([], $this->codes('wares', "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropColumn(['owner_id', 'author_id']);\n});"));
        $this->assertSame([], $this->codes('wares', "DB::statement('ALTER TABLE wares DROP COLUMN sender_id');"));
        // a column it adds in the same file still counts, and so does one it only mentions as a foreign key's column
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropColumn('x');\n \$t->foreignId('user_id');\n});"));
    }

    /** created_by that cascades with the users row is a user-owned row (the repo itself took that FK off form_templates): the table cannot be translatable */
    public function test_a_created_by_that_cascades_with_the_users_row_is_refused(): void
    {
        $this->assertSame(['translatable_user_data'], $this->codes('wares', "Schema::create('wares', function (Blueprint \$t) {\n \$t->id();\n \$t->foreignId('created_by')->constrained('users')->cascadeOnDelete();\n});"));
    }

    private function createdByFk(): array
    {
        return ['2024_01_01_000002_create' => "Schema::create('wares', function (Blueprint \$t) {\n \$t->id();\n \$t->string('name');\n \$t->foreignId('created_by')->constrained('users')->cascadeOnDelete();\n});"];
    }

    public function test_a_users_foreign_key_that_is_never_dropped_makes_the_table_user_owned(): void
    {
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk()));
    }

    public function test_a_later_drop_foreign_takes_the_foreign_key_off_the_table(): void
    {
        $drop = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n});";
        $this->assertSame([], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $drop]));
        $named = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign('wares_created_by_foreign');\n});";
        $this->assertSame([], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $named]));
        $col = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropColumn('created_by');\n});";
        $this->assertSame([], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $col]));
    }

    public function test_a_drop_of_another_column_or_table_or_before_the_create_changes_nothing(): void
    {
        $other = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['category_id']);\n});";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $other]));
        $otherTable = "Schema::table('ware_orders', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n});";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $otherTable]));
        $before = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n});";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2023_01_01_000000_drop' => $before]));
        // a user_id stays the user's row even if its foreign key goes
        $uid = ['2024_01_01_000002_create' => "Schema::create('wares', function (Blueprint \$t) {\n \$t->string('name');\n \$t->foreignId('user_id')->constrained('users');\n});", '2026_10_05_000000_drop' => "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['user_id']);\n});"];
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $uid));
    }

    /** the shape of Form's form_templates: created, made nullable, then the raw drop that reads the constraint name from information_schema */
    public function test_the_real_form_templates_shape(): void
    {
        $drop = "return new class {\n public function up(): void {\n"
            . "  \$constraints = DB::table('information_schema.key_column_usage')->where('table_name', 'form_templates')->where('column_name', 'created_by')->where('referenced_table_name', 'users')->select('constraint_name as name')->pluck('name');\n"
            . "  foreach (\$constraints as \$name) {\n   DB::statement('ALTER TABLE `form_templates` DROP FOREIGN KEY `' . str_replace('`', '', \$name) . '`');\n  }\n }\n};";
        $files = [
            '2024_01_01_000002_create' => "Schema::create('form_templates', function (Blueprint \$table) {\n \$table->id();\n \$table->string('name');\n \$table->foreignId('created_by')->constrained('users')->onDelete('cascade');\n \$table->index('created_by');\n});",
            '2025_10_29_091604_nullable' => "Schema::table('form_templates', function (Blueprint \$table) {\n \$table->foreignId('created_by')\n ->nullable()\n ->change();\n});",
        ];
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('form_templates', $files));
        $this->assertSame([], $this->codesOfFiles('form_templates', $files + ['2026_10_05_000000_drop' => $drop]));
        $other = str_replace("'column_name', 'created_by'", "'column_name', 'updated_by'", $drop);
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('form_templates', $files + ['2026_10_05_000000_drop' => $other]));
    }
    private function dropMig(): string
    {
        return "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n});";
    }

    public function test_a_key_put_back_to_users_after_the_drop_makes_the_table_user_owned_again(): void
    {
        $shapes = [
            'foreign' => "Schema::table('wares', function (Blueprint \$t) {\n \$t->foreign('created_by')->references('id')->on('users');\n});",
            'raw' => "DB::statement('ALTER TABLE wares ADD CONSTRAINT wares_cb FOREIGN KEY (created_by) REFERENCES users (id)');",
            'foreignId' => "Schema::table('wares', function (Blueprint \$t) {\n \$t->foreignId('created_by')->constrained('users');\n});",
        ];
        foreach ($shapes as $name => $readd) {
            $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $this->dropMig(), '2026_11_01_000000_readd' => $readd]), $name);
        }
        // the drop and the re-add in one file
        $same = "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n \$t->foreign('created_by')->references('id')->on('users');\n});";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $same]));
        // a key to another table is not a users key
        $other = "Schema::table('wares', function (Blueprint \$t) {\n \$t->foreign('created_by')->references('id')->on('admin_users');\n});";
        $this->assertSame([], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $this->dropMig(), '2026_11_01_000000_readd' => $other]));
    }

    public function test_a_raw_drop_foreign_key_by_its_literal_name_names_its_column(): void
    {
        $raw = "DB::statement('ALTER TABLE wares DROP FOREIGN KEY wares_created_by_foreign');";
        $this->assertSame([], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $raw]));
        $otherKey = "DB::statement('ALTER TABLE wares DROP FOREIGN KEY wares_category_id_foreign');";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_drop' => $otherKey]));
    }

    public function test_only_up_counts_a_drop_in_down_and_a_drop_in_the_creating_file_do_not_loosen(): void
    {
        $down = "return new class {\n public function up(): void { Schema::table('wares', fn (Blueprint \$t) => \$t->string('x')); }\n public function down(): void {\n  Schema::table('wares', function (Blueprint \$t) {\n   \$t->dropForeign(['created_by']);\n  });\n }\n};";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $this->createdByFk() + ['2026_10_05_000000_x' => $down]));
        $sameFile = "Schema::create('wares', function (Blueprint \$t) {\n \$t->string('name');\n \$t->foreignId('created_by')->constrained('users');\n});\n"
            . "Schema::table('wares', function (Blueprint \$t) {\n \$t->dropForeign(['created_by']);\n});";
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', ['2024_01_01_000002_create' => $sameFile]));
    }
    /** a key to users added to an existing column is a user-owned table with no create-time key to cancel */
    public function test_a_users_key_added_later_on_a_plain_column_is_seen(): void
    {
        $plain = ['2024_01_01_000002_create' => "Schema::create('wares', function (Blueprint \$t) {\n \$t->string('name');\n \$t->unsignedBigInteger('created_by')->nullable();\n});"];
        $this->assertSame([], $this->codesOfFiles('wares', $plain));
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $plain + ['2026_01_01_000000_fk' => "Schema::table('wares', function (Blueprint \$t) {\n \$t->foreign('created_by')->references('id')->on('users');\n});"]));
        $this->assertSame(['translatable_user_data'], $this->codesOfFiles('wares', $plain + ['2026_01_01_000000_fk' => "DB::statement('ALTER TABLE wares ADD CONSTRAINT wares_cb FOREIGN KEY (created_by) REFERENCES users (id)');"]));
    }
}
