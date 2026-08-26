<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Support;

/**
 * Cheap client-side detection of characters worth sending to the sidecar, plus
 * the two entity fixups the sidecar cannot do for us.
 *
 * This class deliberately does NOT decide what to strip. The keep/strip call for
 * emoji ZWJ chains, flag-tag sequences, script joiners and orthographic format
 * marks is 700+ lines of Unicode classification in the Python service, and a
 * naive PHP reimplementation silently corrupts emoji. Everything here is either
 * a trigger (does this string deserve an HTTP call at all) or an encoding fixup
 * the service cannot see.
 */
final class InvisibleCharacters
{
    /**
     * Format, invisible and private-use characters. A hit means "worth cleaning".
     *
     * Excludes ordinary spaces -- those live in SPACE_PATTERN so callers can
     * reason about the one lossy transformation separately.
     */
    private const string INVISIBLE_PATTERN = '/[\x{00AD}\x{061C}\x{180E}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{206F}\x{FE00}-\x{FE0F}\x{FEFF}\x{FFF9}-\x{FFFB}\x{E000}-\x{F8FF}\x{E0000}-\x{E0FFF}\x{F0000}-\x{FFFFD}\x{100000}-\x{10FFFD}]/u';

    /** Exotic spaces the sidecar rewrites to U+0020. */
    private const string SPACE_PATTERN = '/[\x{00A0}\x{1680}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u';

    /**
     * Numeric character references that decode to an invisible carrier.
     *
     * `&#8203;` is nine ASCII characters to the cleaner but a zero-width space
     * to every browser, so entity-encoded marks survive a naive clean. Verified
     * against the service: only the raw character is removed.
     */
    private const string NUMERIC_REFERENCE_PATTERN = '/&#(?:x([0-9A-Fa-f]{1,6})|([0-9]{1,7}));/';

    private const string NBSP = "\u{00A0}";

    /**
     * Placeholder swapped in for literal non-breaking spaces around a call.
     *
     * Deliberately NOT `&#160;`: an author's own `&#160;` is indistinguishable
     * from one we introduced, so restoring by entity would silently rewrite
     * every pre-existing `&#160;` into a literal NBSP on each clean. This token
     * is plain ASCII letters/digits/underscores, so the cleaner passes it
     * through untouched, and only our own swaps come back.
     */
    private const string NBSP_PLACEHOLDER = '__cc_nbsp_7f3a__';

    /**
     * Is an HTTP round-trip to the sidecar worth making for this string?
     *
     * False means the string is already clean by every rule the service applies,
     * so the call is skipped entirely. Most saves take this path.
     */
    public static function needsCleaning(string $text, bool $includeSpaces = true): bool
    {
        if ($text === '') {
            return false;
        }

        if (preg_match(self::INVISIBLE_PATTERN, $text) === 1) {
            return true;
        }

        if (self::hasEncodedInvisible($text)) {
            return true;
        }

        if (!$includeSpaces) {
            return false;
        }

        // Both spellings must answer the same way. Matching only the literal
        // character would skip a document whose exotic spaces happen to be
        // entity-encoded, which is the same content in a different encoding.
        return preg_match(self::SPACE_PATTERN, $text) === 1
            || self::hasEncodedSpace($text);
    }

    /**
     * Rewrite numeric character references that resolve to invisible carriers
     * into the characters themselves, so the sidecar's classifier can judge them.
     *
     * Only those references are touched. `&amp;`, `&lt;`, `&gt;`, `&quot;` and
     * every named entity are left exactly as they were.
     */
    public static function decodeInvisibleReferences(string $text): string
    {
        return self::decodeReferencesMatching($text, self::INVISIBLE_PATTERN);
    }

    /**
     * Same, for exotic spaces. Needed only when normalisation is wanted: the
     * cleaner works on characters, so an entity-encoded exotic space has to
     * become a real one before it can be normalised at all.
     */
    public static function decodeSpaceReferences(string $text): string
    {
        return self::decodeReferencesMatching($text, self::SPACE_PATTERN);
    }

    /** Does this string carry an invisible mark hidden inside a numeric reference? */
    public static function hasEncodedInvisible(string $text): bool
    {
        return self::decodeInvisibleReferences($text) !== $text;
    }

    /** Does this string carry an exotic space hidden inside a numeric reference? */
    public static function hasEncodedSpace(string $text): bool
    {
        return self::decodeSpaceReferences($text) !== $text;
    }

    /**
     * Rewrite every numeric character reference whose code point matches
     * $pattern into the character itself, leaving all other references alone.
     */
    private static function decodeReferencesMatching(string $text, string $pattern): string
    {
        if (!str_contains($text, '&#')) {
            return $text;
        }

        $result = preg_replace_callback(
            self::NUMERIC_REFERENCE_PATTERN,
            static function (array $matches) use ($pattern): string {
                $codepoint = self::codepointFromMatch($matches);

                if ($codepoint === null || !self::matchesPattern($codepoint, $pattern)) {
                    return $matches[0];
                }

                return mb_chr($codepoint, 'UTF-8');
            },
            $text
        );

        return $result ?? $text;
    }

    /**
     * Swap literal non-breaking spaces for a placeholder so the sidecar's
     * unconditional space normalisation cannot eat them. HTML payloads only.
     */
    public static function protectNonBreakingSpaces(string $html): string
    {
        return str_replace(self::NBSP, self::NBSP_PLACEHOLDER, $html);
    }

    /** Undo {@see protectNonBreakingSpaces()} after the sidecar has answered. */
    public static function restoreNonBreakingSpaces(string $html): string
    {
        return str_replace(self::NBSP_PLACEHOLDER, self::NBSP, $html);
    }

    /**
     * @param  array<int, string>  $matches
     */
    private static function codepointFromMatch(array $matches): ?int
    {
        $hex = $matches[1] ?? '';
        $decimal = $matches[2] ?? '';

        if ($hex !== '') {
            return (int) hexdec($hex);
        }

        return $decimal === '' ? null : (int) $decimal;
    }

    private static function matchesPattern(int $codepoint, string $pattern): bool
    {
        if (!self::isUnicodeScalar($codepoint)) {
            return false;
        }

        return preg_match($pattern, mb_chr($codepoint, 'UTF-8')) === 1;
    }

    /**
     * Reject anything mb_chr() cannot encode: out-of-range code points and the
     * surrogate halves, which are not characters in their own right. Guarding
     * the input is what keeps the conversion total.
     */
    private static function isUnicodeScalar(int $codepoint): bool
    {
        if ($codepoint < 0 || $codepoint > 0x10FFFF) {
            return false;
        }

        return $codepoint < 0xD800 || $codepoint > 0xDFFF;
    }
}
