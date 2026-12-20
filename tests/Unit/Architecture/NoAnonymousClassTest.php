<?php
declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The services are preloaded in prod (config/preload.php), and OPcache can't link an anonymous class whose parent or
 * interface isn't preloaded too. From the second request on, PHP declares such a class without its interface, and any
 * type check on it fails: the PDF of a drafted document broke this way. The tests don't preload, so they can't catch
 * it; this one keeps anonymous classes out of src/.
 */
final class NoAnonymousClassTest extends TestCase
{
    public function testTheCodeHasNoAnonymousClass(): void
    {
        $found = [];
        foreach (new Finder()->files()->in(__DIR__.'/../../../src')->name('*.php') as $file) {
            $tokens = array_values(array_filter(
                \PhpToken::tokenize($file->getContents()),
                static fn (\PhpToken $token): bool => !$token->is([\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT]),
            ));
            foreach ($tokens as $i => $token) {
                if (!$token->is(\T_NEW)) {
                    continue;
                }
                $next = $i + 1;
                while (isset($tokens[$next]) && $tokens[$next]->is([\T_READONLY, \T_FINAL, \T_ABSTRACT, \T_ATTRIBUTE])) {
                    ++$next;
                }
                if (isset($tokens[$next]) && $tokens[$next]->is(\T_CLASS)) {
                    $found[] = $file->getRelativePathname().':'.$token->line;
                }
            }
        }

        self::assertSame([], $found, 'Name these classes: an anonymous class breaks once preloaded in prod.');
    }
}
