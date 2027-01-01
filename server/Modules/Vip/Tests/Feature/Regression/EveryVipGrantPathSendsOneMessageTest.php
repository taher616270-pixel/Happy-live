<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\TestCase;

/**
 * One VIP grant, one message - on every path that grants VIP.
 *
 * VipDedicateAction sent three (3e0dd13). Two more paths were found sending
 * two while fixing it: the real purchase in VipService (buyVipWithActive -
 * deleted in #284, unrouted and buggy on both its branches - and buyVips, so
 * paying customers were told twice) and DedicateAction, the sibling admin
 * screen.
 *
 * The shape is always the same: VipCommon::createUserVip() registers a push
 * of its own unless it is told not to, and then the caller sends
 * CustomNotification::vips() as well. The caller's message is the right one -
 * it is rendered in the RECIPIENT's language, while createUserVip()'s renders
 * in whatever locale the process happens to be in, which for an admin grant
 * is the admin's.
 *
 * The rule is NOT "always pass sendNotification: 0". Four paths - the plain
 * VIP purchase, both CP gift grants and UserCommon's - send no message of
 * their own and rely on createUserVip() for the only one the user gets.
 * Silencing those would leave the user told nothing, which is the same defect
 * facing the other way. What must never happen is one path doing both.
 *
 * VipGrantSendsExactlyOneMessageTest counts the messages a real grant sends,
 * end to end, for VipDedicateAction. This one is its cheap companion: it reads
 * the source so a NEW grant path cannot be added with the duplicate built in,
 * without anyone having to write an end-to-end test for it first.
 */
class EveryVipGrantPathSendsOneMessageTest extends TestCase
{
    public function test_no_grant_path_sends_both_its_own_message_and_create_user_vips(): void
    {
        $roots = [app_path(), base_path('Modules')];
        $offenders = [];

        foreach ($roots as $root) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $body = $this->withoutComments(file_get_contents($file->getPathname()));

                // VipCommon itself declares the parameter; it is not a caller.
                if (str_contains($body, 'function createUserVip')) {
                    continue;
                }

                if (!str_contains($body, 'createUserVip(')) {
                    continue;
                }

                // Judge per method, not per file: VipService has one method
                // that relies on createUserVip()'s message and another that
                // sends its own, and a file-level check would call the first
                // one an offender for what the second does.
                foreach ($this->methods($body) as $line => $method) {
                    $grants = $this->callsTo($method, 'createUserVip');

                    if ($grants === []) {
                        continue;
                    }
                    if (!str_contains($method, 'CustomNotification::vips(') && !str_contains($method, 'VipNotifier::class)->vips(') && !str_contains($method, 'vip.announce_grant')) {
                        continue;   // createUserVip()'s message is the only one
                    }

                    foreach ($grants as $call) {
                        if (!str_contains($call, 'sendNotification')) {
                            $offenders[] = sprintf(
                                '%s: الميثود اللي بتبدأ عند سطر %d بتبعت رسالتين — '
                                . 'createUserVip() بلا sendNotification: 0 ومعاها رسالة VIP (vips)',
                                str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()),
                                $line
                            );
                        }
                    }
                }
            }
        }

        $this->assertSame([], $offenders,
            "مسارات منح VIP بترسل رسالة زيادة:\n" . implode("\n", $offenders));
    }

    /**
     * Split a class body into its methods.
     *
     * @return array<int,string> line the method starts on => its body
     */
    private function methods(string $body): array
    {
        $out = [];

        foreach (['function'] as $_) {
            $offset = 0;
            while (($at = strpos($body, 'function ', $offset)) !== false) {
                $offset = $at + 1;

                $open = strpos($body, '{', $at);
                if ($open === false) {
                    break;
                }

                $depth = 0;
                $end = $open;
                for ($i = $open; $i < strlen($body); $i++) {
                    if ($body[$i] === '{') {
                        $depth++;
                    } elseif ($body[$i] === '}') {
                        $depth--;
                        if ($depth === 0) {
                            $end = $i;
                            break;
                        }
                    }
                }

                $out[substr_count($body, "
", 0, $at) + 1] = substr($body, $at, $end - $at + 1);
                $offset = $end;
            }
        }

        return $out;
    }

    /** Strip comments so a call quoted in a docblock is not read as a call. */
    private function withoutComments(string $php): string
    {
        $out = '';
        foreach (token_get_all($php) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    // keep the newlines so line numbers stay honest
                    $out .= str_repeat("\n", substr_count($token[1], "\n"));
                    continue;
                }
                $out .= $token[1];
                continue;
            }
            $out .= $token;
        }

        return $out;
    }

    /**
     * @return array<int,string> line number => the call, arguments included
     */
    private function callsTo(string $body, string $method): array
    {
        $calls = [];
        $offset = 0;

        while (($at = strpos($body, $method . '(', $offset)) !== false) {
            $offset = $at + 1;

            // Walk to the matching close paren so nested calls come along.
            $depth = 0;
            $end = $at;
            for ($i = $at; $i < strlen($body); $i++) {
                if ($body[$i] === '(') {
                    $depth++;
                } elseif ($body[$i] === ')') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $i;
                        break;
                    }
                }
            }

            $calls[substr_count($body, "\n", 0, $at) + 1] = substr($body, $at, $end - $at + 1);
        }

        return $calls;
    }
}
