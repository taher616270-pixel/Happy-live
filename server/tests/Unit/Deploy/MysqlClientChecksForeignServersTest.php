<?php

declare(strict_types=1);

namespace Tests\Unit\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docker/mysql-client.sh is the `mysql` command of the images: MariaDB's client refuses the self-signed certificate of the compose stack's MySQL 8, so the first
 * migrate of a new install stopped. The check may be left out for that database only. The script runs here with sh and a fake client that prints what it was given.
 */
final class MysqlClientChecksForeignServersTest extends TestCase
{
    private const OFF = '--skip-ssl-verify-server-cert';

    /** @return array<string, array{0: list<string>, 1: bool}> the arguments => is the certificate check left out */
    public static function calls(): array
    {
        return [
            'the compose database, no authority given' => [['--user=root', '--host=mysql', '--port=3306', '--database=app'], true],
            'the compose database, the host as two words' => [['-h', 'mysql', 'app'], true],
            'no host at all is this machine' => [['--user=root', 'app'], true],
            'the compose database with an authority' => [['--user=root', '--host=mysql', '--ssl-ca=/etc/ssl/ca.pem', '--database=app'], false],
            'the authority as two words' => [['--host=mysql', '--ssl-ca', '/etc/ssl/ca.pem'], false],
            'a database on another server' => [['--user=root', '--host=db.example.com', '--database=app'], false],
            'another server, the host glued to -h' => [['-hdb.example.com', 'app'], false],
            'an address' => [['--host=203.0.113.10'], false],
            'an IPv6 address' => [['--host=2001:db8::1'], false],
        ];
    }

    /** @param list<string> $args */
    #[DataProvider('calls')]
    public function test_the_certificate_check_is_left_out_only_for_the_database_of_the_same_stack(array $args, bool $off): void
    {
        $given = $this->callTheClient($args);

        self::assertSame($args, array_values(array_diff($given, [self::OFF])), 'the arguments did not reach the client as they were');
        self::assertSame($off, in_array(self::OFF, $given, true));
    }

    public function test_both_images_use_the_script_and_no_option_file_turns_the_check_off_for_every_server(): void
    {
        foreach (['Dockerfile-octana', 'Dockerfile-jobs'] as $file) {
            $text = (string) file_get_contents(self::root() . '/' . $file);
            self::assertStringContainsString("COPY docker/mysql-client.sh /usr/local/bin/mysql\n", $text, $file);
            self::assertStringNotContainsString('ssl-verify-server-cert', $text, "$file turns the check off for every server");
        }
    }

    /**
     * @param list<string> $args
     * @return list<string> what the real client would be given
     */
    private function callTheClient(array $args): array
    {
        $dir = sys_get_temp_dir() . '/mysql-client-' . bin2hex(random_bytes(6));
        mkdir($dir);
        $fake = $dir . '/client';
        file_put_contents($fake, "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done\n");
        chmod($fake, 0755);
        try {
            $process = proc_open(['sh', self::root() . '/docker/mysql-client.sh', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir, ['MYSQL_CLIENT' => $fake] + getenv());
            self::assertIsResource($process);
            $out = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);
            self::assertSame(0, proc_close($process), $err);

            return $out === '' ? [] : explode("\n", rtrim($out, "\n"));
        } finally {
            unlink($fake);
            rmdir($dir);
        }
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
