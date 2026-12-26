<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Abandonware;

use Jed\Component\Abandonware\Administrator\Service\CaseService;
use PHPUnit\Framework\TestCase;

/**
 * Recognising two reports about the same unlisted extension.
 *
 * @since __DEPLOY_VERSION__
 */
final class UnlistedSubjectTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function urls(): array
    {
        return [
            'scheme and www'    => ['https://www.Example.org/ext/', 'example.org/ext'],
            'query, fragment'   => ['http://example.org/ext?ref=1#top', 'example.org/ext'],
            'surrounding space' => ['  https://example.org  ', 'example.org'],
            'empty'             => ['', ''],
        ];
    }

    /**
     * @param string $url      The URL.
     * @param string $expected Its normalised form.
     *
     * @return void
     *
     * @dataProvider urls
     *
     * @since __DEPLOY_VERSION__
     */
    public function testUrlsAreNormalised(string $url, string $expected): void
    {
        $this->assertSame($expected, CaseService::normaliseUrl($url));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testNamesAreNormalised(): void
    {
        $this->assertSame('my great gallery', CaseService::normaliseName("  My   Great\tGALLERY "));
        $this->assertSame('', CaseService::normaliseName('   '));
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: array<string, string>, 2: bool}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function subjects(): array
    {
        return [
            'same name, no urls'          => [['name' => 'Gallery X'], ['name' => ' gallery  x'], true],
            'same url, other names'       => [['name' => 'A', 'url' => 'https://ex.org/a'], ['name' => 'B', 'url' => 'http://www.ex.org/a/'], true],
            'same name, different urls'   => [['name' => 'A', 'url' => 'https://ex.org/a'], ['name' => 'A', 'url' => 'https://ex.org/b'], false],
            'same name, one url'          => [['name' => 'A', 'url' => 'https://ex.org/a'], ['name' => 'a', 'url' => ''], true],
            'different names, no urls'    => [['name' => 'A'], ['name' => 'B'], false],
            'both empty'                  => [['name' => '', 'url' => ''], ['name' => '', 'url' => ''], false],
        ];
    }

    /**
     * @param array<string, string> $a        One description.
     * @param array<string, string> $b        The other.
     * @param bool                  $expected Whether they are the same extension.
     *
     * @return void
     *
     * @dataProvider subjects
     *
     * @since __DEPLOY_VERSION__
     */
    public function testSameUnlistedSubject(array $a, array $b, bool $expected): void
    {
        $this->assertSame($expected, CaseService::sameUnlistedSubject($a, $b));
        $this->assertSame($expected, CaseService::sameUnlistedSubject($b, $a));
    }
}
