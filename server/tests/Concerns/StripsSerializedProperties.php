<?php

namespace Tests\Concerns;

use RuntimeException;

/**
 * Reproduces the ACTUAL wire shape of a job serialized before one of its
 * constructor parameters existed — by removing that property's entry from a
 * real serialize() string and rebuilding it, not by relying on serialize()
 * to omit it naturally.
 *
 * A test must generate the broken shape, not the shape the fix itself creates. serialize()-ing a freshly constructed job
 * only omits a property when Illuminate\Queue\SerializesModels::__serialize()
 * skips it (current value === the property's REFLECTED default) — which is
 * true for a plain property with a class-level default, but is NEVER true
 * for a constructor-PROMOTED property (ReflectionProperty::hasDefaultValue()
 * is false for those even when the constructor parameter itself has a
 * default), so a round-trip on a promoted property never reproduces the
 * missing-key shape at all — the exact blind spot that let a fatal-inducing
 * promoted property pass its own regression test. This trait removes the key
 * unconditionally, regardless of why a real old payload would be missing it.
 *
 * A plain implementation would search for the
 * mangled key token with a plain strpos() across the WHOLE serialized string
 * — including inside every other property's own STRING VALUE. A key token
 * that happens to also occur as a byte-for-byte substring of some other
 * property's string content (a plausible collision for common property names
 * like "id" mangled as `s:2:"id";`) would silently corrupt THAT property
 * instead of the intended one. This version walks the TOP-LEVEL key/value
 * pairs one at a time (the only structurally valid place a property key can
 * appear) instead of searching the raw bytes, so a match inside a string
 * value can never be mistaken for a real property key.
 *
 * Deliberately does NOT support `r:`/`R:` (PHP's reference markers, e.g. two
 * properties pointing at the same array). Do not add that support: reference
 * markers encode a 1-based POSITIONAL index into the whole serialized value
 * stream, not a name — removing a property shifts every index after it, so a
 * parser that "handled" r:/R: by copying the marker through unchanged would
 * silently point it at the wrong value instead of failing loudly. None of
 * this suite's job classes hold circular/shared references today (every
 * property here is a scalar, or a plain array/object of scalars); if one
 * ever does, this trait must keep refusing it via the "unsupported
 * serialization shape" exception below, not grow reference support nobody
 * has verified end-to-end.
 */
trait StripsSerializedProperties
{
    /**
     * @param string $serialized       output of serialize($job)
     * @param class-string $class      the job's class name
     * @param string $property         the private property name to strip
     */
    protected function stripSerializedProperty(string $serialized, string $class, string $property): string
    {
        // PHP mangles the serialized key by visibility: public is the bare
        // name, protected is "\0*\0name", private is "\0DeclaringClass\0name".
        $candidateKeys = [$property, "\0*\0{$property}", "\0{$class}\0{$property}"];

        if (!preg_match('/^O:\d+:"' . preg_quote($class, '/') . '":(\d+):\{/', $serialized, $header)) {
            throw new RuntimeException("`{$serialized}` does not look like a serialize() output for {$class}.");
        }

        $count = (int) $header[1];
        $pos = strlen($header[0]);
        $targetStart = null;
        $targetEnd = null;

        for ($i = 0; $i < $count; $i++) {
            $keyStart = $pos;
            $keyEnd = $this->scalarSerializedValueEnd($serialized, $keyStart);
            $key = unserialize(substr($serialized, $keyStart, $keyEnd - $keyStart));

            $valueEnd = $this->scalarSerializedValueEnd($serialized, $keyEnd);

            if (in_array($key, $candidateKeys, true)) {
                if ($targetStart !== null) {
                    throw new RuntimeException("Property `{$property}` matched more than one top-level key — refusing to guess which one to strip.");
                }
                $targetStart = $keyStart;
                $targetEnd = $valueEnd;
            }

            $pos = $valueEnd;
        }

        if ($targetStart === null) {
            throw new RuntimeException("Property `{$property}` not found among {$class}'s top-level serialized keys — nothing to strip.");
        }

        $result = substr($serialized, 0, $targetStart) . substr($serialized, $targetEnd);

        // Decrement the object's own property count: O:<len>:"Class":<COUNT>:{...}
        return preg_replace_callback(
            '/^O:\d+:"' . preg_quote($class, '/') . '":(\d+):\{/',
            static fn (array $m) => str_replace(":{$m[1]}:{", ':' . ((int) $m[1] - 1) . ':{', $m[0]),
            $result,
            1
        );
    }

    /**
     * Finds where a serialized value ends, starting at $pos. Walks the FULL
     * PHP serialize() grammar this suite's job classes can produce: N; (null),
     * b:0;/b:1; (bool), i:<digits>; (int), d:<...>; (float), s:<len>:"<...>";
     * (string — also how every object key is itself encoded), a:<count>:{...}
     * (array — count key/value PAIRS) and O:<len>:"Class":<count>:{...}
     * (object — count key/value pairs, same shape a top-level job payload
     * has). A job with a nested array (e.g. a feature job's
     * $receiversIds) or a nested object (its $repository) must
     * have that VALUE'S full length correctly skipped to reach the sibling
     * key that is actually being stripped — a scalar-only parser stops dead
     * at the first non-scalar property instead of walking past it.
     */
    private function scalarSerializedValueEnd(string $serialized, int $pos): int
    {
        if (substr($serialized, $pos, 2) === 'N;') {
            return $pos + 2;
        }

        if (preg_match('/\G(?:b:[01];|i:-?\d+;|d:[^;]+;)/', $serialized, $m, 0, $pos)) {
            return $pos + strlen($m[0]);
        }

        if (preg_match('/\Gs:(\d+):"/', $serialized, $m, 0, $pos)) {
            $len = (int) $m[1];
            $headerLen = strlen($m[0]);

            return $pos + $headerLen + $len + 2; // + closing `";`
        }

        if (preg_match('/\Ga:(\d+):\{/', $serialized, $m, 0, $pos)) {
            $pairs = (int) $m[1];
            $cursor = $pos + strlen($m[0]);
            for ($i = 0; $i < $pairs * 2; $i++) {
                $cursor = $this->scalarSerializedValueEnd($serialized, $cursor);
            }

            return $cursor + 1; // + closing `}`
        }

        if (preg_match('/\GO:\d+:"[^"]*":(\d+):\{/', $serialized, $m, 0, $pos)) {
            $properties = (int) $m[1];
            $cursor = $pos + strlen($m[0]);
            for ($i = 0; $i < $properties * 2; $i++) {
                $cursor = $this->scalarSerializedValueEnd($serialized, $cursor);
            }

            return $cursor + 1; // + closing `}`
        }

        throw new RuntimeException('Unsupported serialization shape at offset ' . $pos . ': ' . substr($serialized, $pos, 20));
    }
}
