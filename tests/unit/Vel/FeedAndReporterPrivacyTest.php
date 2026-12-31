<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Feed\AdvisoryMerger;
use Jed\Component\Vel\Administrator\Model\AdvisoryModel;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * Feed merges into public advisories, shortcodes in feed text, and credits that name reporters.
 *
 * @since __DEPLOY_VERSION__
 */
final class FeedAndReporterPrivacyTest extends TestCase
{
    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public static function setUpBeforeClass(): void
    {
        JLoader::registerNamespace('Jed\\Component\\Vel\\Administrator', \dirname(__DIR__, 3) . '/src/administrator/components/com_vel/src');
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testMergingIntoAPublicAdvisoryNeedsThePublishPermission(): void
    {
        $this->assertSame(['vel.feeds'], AdvisoryMerger::actionsToMergeInto('draft'));
        $this->assertSame(['vel.feeds'], AdvisoryMerger::actionsToMergeInto('ready'));
        $this->assertSame(['vel.feeds', 'vel.publish'], AdvisoryMerger::actionsToMergeInto('published'));
        $this->assertSame(['vel.feeds', 'vel.publish'], AdvisoryMerger::actionsToMergeInto('retired'));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testShortcodesInFeedTextAreNeutralised(): void
    {
        $out = AdvisoryMerger::neutraliseShortcodes('<p>See {loadposition secret} and {loadmodule mod_login}.</p>');

        $this->assertStringNotContainsString('{', $out);
        $this->assertStringNotContainsString('}', $out);
        $this->assertSame('<p>See {loadposition secret} and {loadmodule mod_login}.</p>', html_entity_decode($out));
        $this->assertSame('<p>No braces</p>', AdvisoryMerger::neutraliseShortcodes('<p>No braces</p>'));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testCreditsFromReportsAreLeftOut(): void
    {
        $credits = [
            ['name' => 'Team member', 'report_id' => 0],
            ['name' => 'A reporter', 'report_id' => 12],
            ['name' => 'Analyst'],
        ];

        $this->assertSame(
            [['name' => 'Team member', 'report_id' => 0], ['name' => 'Analyst']],
            AdvisoryModel::withoutReportCredits($credits)
        );
    }
}
