<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Mail\WebhookReceiver;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * When the VEL believes an inbound-mail webhook post.
 *
 * @since __DEPLOY_VERSION__
 */
final class WebhookSignatureTest extends TestCase
{
    private const SECRET = 'a-shared-secret-of-at-least-32-chars!';

    private const BODY = '{"from":{"email":"someone@example.org"},"subject":"Re: VEL-0001","text":"hi"}';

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
    public function testAFreshSignedPostPasses(): void
    {
        $sig = WebhookReceiver::sign(self::SECRET, '1000', self::BODY);

        $this->assertNull(WebhookReceiver::check(self::BODY, $sig, '1000', self::SECRET, 1100));
        $this->assertNull(WebhookReceiver::check(self::BODY, strtoupper($sig), '1000', self::SECRET, 1000 - WebhookReceiver::TOLERANCE));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAReplayedPostIsRefused(): void
    {
        $sig = WebhookReceiver::sign(self::SECRET, '1000', self::BODY);

        $this->assertSame('stale_timestamp', WebhookReceiver::check(self::BODY, $sig, '1000', self::SECRET, 1001 + WebhookReceiver::TOLERANCE));
        $this->assertSame('stale_timestamp', WebhookReceiver::check(self::BODY, $sig, '1000', self::SECRET, 999 - WebhookReceiver::TOLERANCE));
        $this->assertSame('stale_timestamp', WebhookReceiver::check(self::BODY, $sig, '1e3', self::SECRET, 1000));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTamperingIsRefused(): void
    {
        $sig = WebhookReceiver::sign(self::SECRET, '1000', self::BODY);

        // A fresh timestamp on an old signature, another body, another secret.
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY, $sig, '1200', self::SECRET, 1200));
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY . ' ', $sig, '1000', self::SECRET, 1000));
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY, $sig, '1000', self::SECRET . 'x', 1000));
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY, '', '1000', self::SECRET, 1000));
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY, $sig, '1000', '', 1000));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheLegacyBodyOnlySignaturePassesOnlyWhenAllowed(): void
    {
        $legacy = 'sha256=' . hash_hmac('sha256', self::BODY, self::SECRET);

        $this->assertSame('missing_timestamp', WebhookReceiver::check(self::BODY, $legacy, '', self::SECRET, 1000));
        $this->assertNull(WebhookReceiver::check(self::BODY, $legacy, '', self::SECRET, 1000, true));
        $this->assertSame('missing_timestamp', WebhookReceiver::check(self::BODY . ' ', $legacy, '', self::SECRET, 1000, true));

        // With a timestamp the new scheme applies, legacy or not.
        $this->assertSame('bad_signature', WebhookReceiver::check(self::BODY, $legacy, '1000', self::SECRET, 1000, true));
    }
}
