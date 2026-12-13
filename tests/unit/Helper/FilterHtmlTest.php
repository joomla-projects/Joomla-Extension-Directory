<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Helper;

use Jed\Component\Jed\Administrator\Helper\JedHelper;
use PHPUnit\Framework\TestCase;

/**
 * Stored HTML shown as HTML (ticket messages, notes, JED Checker findings) goes through a strict
 * allowlist when it is printed.
 *
 * @since __DEPLOY_VERSION__
 */
final class FilterHtmlTest extends TestCase
{
    public function testOrdinaryMessageMarkupIsKept(): void
    {
        $html = JedHelper::filterHtml('<p>Hello <strong>team</strong>,</p><ul><li>one</li></ul><a href="https://example.org/x">link</a>');

        $this->assertStringContainsString('<strong>team</strong>', $html);
        $this->assertStringContainsString('<li>one</li>', $html);
        $this->assertStringContainsString('href="https://example.org/x"', $html);
    }

    public function testScriptHandlersAndStylesAreRemoved(): void
    {
        $html = JedHelper::filterHtml(
            '<script>alert(1)</script><img src="x" onerror="alert(2)"><a href="javascript:alert(3)">x</a>'
            . '<p style="position:fixed" onclick="alert(4)">p</p><iframe src="https://example.org"></iframe>'
            . '<form action="https://example.org"><input name="password"></form>'
        );

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('style=', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<input', $html);
    }

    public function testClassIsKeptOnlyWhenAsked(): void
    {
        $markup = '<span class="badge bg-danger">ERROR</span>';

        $this->assertStringNotContainsString('class=', JedHelper::filterHtml($markup));
        $this->assertStringContainsString('class="badge bg-danger"', JedHelper::filterHtml($markup, true));
    }

    public function testEscapedCodeStaysEscaped(): void
    {
        $html = JedHelper::filterHtml('<pre>&lt;?php echo "x"; ?&gt;</pre>');

        $this->assertStringContainsString('&lt;?php', $html);
    }

    public function testEmptyInputGivesAnEmptyString(): void
    {
        $this->assertSame('', JedHelper::filterHtml(null));
        $this->assertSame('', JedHelper::filterHtml(''));
    }
}
