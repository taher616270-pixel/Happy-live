<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use Dotenv\Exception\InvalidFileException;
use Dotenv\Parser\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docker compose reads .env itself and takes `RES_OPTIONS=ndots:1 timeout:2` as it is, so a server runs with such a line. The composer step of
 * the update in docs/INSTALL.md hands the FILE to Laravel, whose parser refuses it ("The environment file is invalid!"), and the update stopped
 * halfway. tools/env-check.php runs first: it must refuse what that parser refuses and nothing else, name each key and its line, never print a
 * value (a .env holds the server's secrets), and change nothing.
 */
class EnvCheckNamesTheKeysLaravelCannotReadTest extends TestCase
{
    private const TOOL = __DIR__.'/../../../tools/env-check.php';

    public static function setUpBeforeClass(): void
    {
        require_once self::TOOL;
    }

    #[DataProvider('files')]
    public function test_it_refuses_what_the_parser_of_laravel_refuses_and_nothing_else(string $content): void
    {
        try {
            (new Parser())->parse($content);
            $laravel = true;
        } catch (InvalidFileException) {
            $laravel = false;
        }

        $this->assertSame($laravel, env_check_refusals($content) === [], $laravel ? 'a line Laravel reads is refused' : 'a line Laravel refuses passes');
    }

    /** @return array<string,array{string}> */
    public static function files(): array
    {
        return [
            'plain' => ["APP_NAME=AppGo\nAPP_DEBUG=false\n"],
            'comments and blank lines' => ["# the app\n\nA=1\n   \n# B=x y\n"],
            'spaces between double quotes' => ["RES_OPTIONS=\"ndots:1 timeout:2\"\n"],
            'spaces between single quotes' => ["RES_OPTIONS='ndots:1 timeout:2'\n"],
            'export' => ["export A=1\n"],
            'empty value' => ["A=\nB=\"\"\n"],
            'no equals' => ["A\n"],
            'a quoted value over two lines' => ["A=\"one\ntwo\"\nB=1\n"],
            'crlf' => ["A=1\r\nB=\"x y\"\r\n"],
            'a comment after a value' => ["A=1 # one\n"],
            'spaces without quotes' => ["RES_OPTIONS=ndots:1 timeout:2\n"],
            'spaces without quotes, crlf' => ["A=1\r\nB=x y\r\n"],
            'a line that starts with =' => ["=x\n"],
            'a name with a space' => ["MY KEY=1\n"],
            'a quote that is not closed' => ["A=\"open\nB=1\n"],
            'text after the closing quote' => ["A=\"x\" y\n"],
            'a line of text' => ["just some words\n"],
        ];
    }

    public function test_it_names_each_refused_key_and_its_line(): void
    {
        $content = "APP_NAME=AppGo\n# the resolver\n\nRES_OPTIONS=ndots:1 timeout:2\nMULTI=\"a\nb c\"\nMAIL_FROM_NAME=App Go\n=oops\nnot a line\nOK=1\n";

        $this->assertSame(
            [[4, 'RES_OPTIONS'], [7, 'MAIL_FROM_NAME'], [8, null], [9, null]],
            array_map(static fn (array $r): array => [$r['line'], $r['key']], env_check_refusals($content)),
        );
    }

    public function test_the_quotes_it_asks_for_keep_the_value_as_it_is(): void
    {
        foreach (['ndots:1 timeout:2', "it's open", 'a b$c'] as $value) {
            [$r] = env_check_refusals("KEY={$value}\n");
            $q = $r['quote'];
            $this->assertSame($value, (new Parser())->parse("KEY={$q}{$value}{$q}\n")[0]->getValue()->get()->getChars(), "{$q}{$value}{$q} is not read as {$value}");
        }
    }

    public function test_it_prints_keys_and_lines_in_english_and_arabic_never_a_value_and_changes_nothing(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env-check');
        $content = "APP_KEY=base64:c2VjcmV0\nDB_PASSWORD=s3cr3t pa55\nmy token is tk_live_9x\nRES_OPTIONS=ndots:1 timeout:2\n";
        file_put_contents($env, $content);
        try {
            [$out, $code] = self::check($env);
            $this->assertSame(1, $code, 'the check ends with success on lines Laravel refuses');
            foreach (['s3cr3t', 'pa55', 'tk_live_9x', 'my token', 'timeout:2', 'c2VjcmV0'] as $secret) {
                $this->assertStringNotContainsString($secret, $out, 'the check printed a value of .env');
            }
            foreach (['line 2, the value of DB_PASSWORD', 'line 3 is not KEY=value', 'line 4, the value of RES_OPTIONS', "RES_OPTIONS='<the value>'", 'السطر 4 من .env، قيمة RES_OPTIONS', 'appgo/.env'] as $said) {
                $this->assertStringContainsString($said, $out);
            }
            $this->assertSame($content, file_get_contents($env), 'the check changed .env');

            file_put_contents($env, "A=1\nRES_OPTIONS='ndots:1 timeout:2'\n");
            $this->assertSame(0, self::check($env)[1], 'the check stops on a .env Laravel reads');
        } finally {
            unlink($env);
        }
    }

    /** @return array{string,int} what the tool printed and its exit code */
    private static function check(string $env): array
    {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(self::TOOL).' '.escapeshellarg($env).' '.escapeshellarg(dirname(self::TOOL, 2).'/vendor/autoload.php').' 2>&1', $out, $code);

        return [implode("\n", $out), $code];
    }
}
