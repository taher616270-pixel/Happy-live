<?php

declare(strict_types=1);

namespace App\Features;

/**
 * The app side of the `ui_kit` rule, checked where a feature is SIGNED (feature:catalogue --sign --app-repo=<path>): the Flutter
 * repo's guard (tools/ui_kit_guard.py --backend-slug <slug>) runs live on that checkout, so there is no report file that can be
 * missing or old. A buyer never runs python: he receives a feature that was signed clean.
 *
 * The guard prints {"covered": bool, "commit": "<HEAD of the app checkout>", "dirty": bool, "violations": [{file,line,rule,message}]}.
 * Refused: the checkout or the tool is not there, the guard fails or prints nothing readable, the slug has no mapping to an app
 * feature (covered=false), the checkout has uncommitted changes (the answer would not be reproducible), or any violation.
 */
final class AppKitGuard
{
    /**
     * @param  null|callable(string,string):array{0:int,1:string}  $runner  (appRepo, slug) => [exit code, stdout]; tests pass a fake
     * @return array{commit:string,repo:string} what the signature rests on: the app checkout and the commit that was checked
     *
     * @throws ReleaseRefused
     */
    public static function check(string $appRepo, string $slug, ?callable $runner = null): array
    {
        $r = self::answer($appRepo, $slug, $runner);
        $repo = $r['repo'];
        if ($r['covered'] !== true) {
            throw new ReleaseRefused("{$slug} cannot be signed: the app guard has no mapping for '{$slug}' (add it to BACKEND_SLUGS in tools/ui_kit_guard.py; an empty list if the feature has no app screens).");
        }
        if (($r['dirty'] ?? true) !== false) {
            throw new ReleaseRefused("{$slug} cannot be signed: the app checkout {$repo} has uncommitted changes; commit them so the check rests on a commit ({$r['commit']}).");
        }
        if ($r['violations'] !== []) {
            $lines = array_map(
                fn ($v) => '[ui_kit] (app) ' . (string) ($v['file'] ?? '') . ':' . (int) ($v['line'] ?? 0) . ' ' . (string) ($v['message'] ?? ''),
                array_slice($r['violations'], 0, 50),
            );
            $more = count($r['violations']) > 50 ? "\n... and " . (count($r['violations']) - 50) . ' more' : '';
            throw new ReleaseRefused("{$slug} cannot be signed: " . count($r['violations']) . " app screen(s) are not built from the kit (app commit {$r['commit']}):\n" . implode("\n", $lines) . $more);
        }

        return ['commit' => $r['commit'], 'repo' => $repo];
    }

    /**
     * The guard's raw answer for one slug (the report of feature:contract --app-repo uses it too).
     *
     * @return array{repo:string,covered:bool,commit:string,dirty:bool,violations:list<array<string,mixed>>}
     *
     * @throws ReleaseRefused when the checkout or the guard is not usable
     */
    public static function answer(string $appRepo, string $slug, ?callable $runner = null): array
    {
        $repo = realpath($appRepo);
        if ($repo === false || ! is_dir($repo) || ! is_file($repo . '/tools/ui_kit_guard.py')) {
            throw new ReleaseRefused("{$slug} cannot be signed: --app-repo '{$appRepo}' is not the app repository (tools/ui_kit_guard.py is missing).");
        }
        [$exit, $out] = ($runner ?? [self::class, 'run'])($repo, $slug);
        $r = json_decode($out, true);
        if ($exit !== 0 || ! is_array($r) || ! is_bool($r['covered'] ?? null) || ! is_string($r['commit'] ?? null) || $r['commit'] === '' || ! is_array($r['violations'] ?? null)) {
            throw new ReleaseRefused("{$slug} cannot be signed: the app guard did not answer (exit {$exit}). Run: python tools/ui_kit_guard.py --backend-slug {$slug}");
        }
        return ['repo' => $repo, 'covered' => $r['covered'], 'commit' => $r['commit'], 'dirty' => ($r['dirty'] ?? true) !== false, 'violations' => $r['violations']];
    }

    /** @return array{0:int,1:string} */
    public static function run(string $repo, string $slug): array
    {
        $p = @proc_open(['python', 'tools/ui_kit_guard.py', '--backend-slug', $slug], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repo);
        if (! is_resource($p)) {
            return [127, ''];
        }
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($p), $out];
    }
}
