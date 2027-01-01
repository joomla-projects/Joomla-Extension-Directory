<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Vel;

use Jed\Component\Vel\Administrator\Service\VelService;
use JLoader;
use PHPUnit\Framework\TestCase;

/**
 * What the auto-publish routine compares between the approved revision and the advisory now.
 *
 * @since __DEPLOY_VERSION__
 */
final class ApprovalFingerprintTest extends TestCase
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
     * An advisory as the repository loads it.
     *
     * @return object
     *
     * @since __DEPLOY_VERSION__
     */
    private function advisory(): object
    {
        return (object) [
            'id'             => '7',
            'title'          => 'SQL injection in Example',
            'state'          => 'ready',
            'status'         => 'live',
            'description'    => '<p>Text</p>',
            'date_public'    => '2027-01-01 00:00:00',
            'modified'       => '2026-12-01 10:00:00',
            'modified_by'    => '42',
            'internal_notes' => 'note',
            'published_json' => null,
            'hits'           => '0',
            'products'       => [
                (object) [
                    'id'            => '11',
                    'advisory_id'   => '7',
                    'product'       => 'Example',
                    'fixed_version' => '',
                    'versions'      => [
                        (object) ['id' => '21', 'product_id' => '11', 'version_from' => '*', 'version_to' => '1.2.3'],
                    ],
                ],
            ],
            'references' => [
                (object) ['id' => '31', 'advisory_id' => '7', 'url' => 'https://example.org', 'tags' => ['patch']],
            ],
        ];
    }

    /**
     * The same advisory as a revision snapshot holds it: JSON, without the internal fields.
     *
     * @param object $advisory The advisory.
     *
     * @return object
     *
     * @since __DEPLOY_VERSION__
     */
    private function snapshotOf(object $advisory): object
    {
        $copy = clone $advisory;
        unset($copy->internal_notes, $copy->published_json);

        return json_decode((string) json_encode($copy));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAnUnchangedAdvisoryMatchesItsSnapshot(): void
    {
        $advisory = $this->advisory();

        $this->assertSame(VelService::approvalFingerprint($this->snapshotOf($advisory)), VelService::approvalFingerprint($advisory));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testBookkeepingAndRenewedChildIdsDoNotCount(): void
    {
        $approved = $this->snapshotOf($this->advisory());
        $now      = $this->advisory();

        $now->state                                = 'published';
        $now->modified                             = '2026-12-02 10:00:00';
        $now->modified_by                          = '43';
        $now->hits                                 = '5';
        $now->internal_notes                       = 'another note';
        $now->products[0]->id                      = '12';
        $now->products[0]->advisory_id             = '7';
        $now->products[0]->versions[0]->id         = '22';
        $now->products[0]->versions[0]->product_id = '12';
        $now->references[0]->id                    = '32';

        $this->assertSame(VelService::approvalFingerprint($approved), VelService::approvalFingerprint($now));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testAContentChangeAfterApprovalCounts(): void
    {
        $approved = VelService::approvalFingerprint($this->snapshotOf($this->advisory()));

        $date              = $this->advisory();
        $date->date_public = '2026-01-01 00:00:00';
        $this->assertNotSame($approved, VelService::approvalFingerprint($date));

        $text              = $this->advisory();
        $text->description = '<p>Other text</p>';
        $this->assertNotSame($approved, VelService::approvalFingerprint($text));

        $range                                       = $this->advisory();
        $range->products[0]->versions[0]->version_to = '9.9.9';
        $this->assertNotSame($approved, VelService::approvalFingerprint($range));

        $status         = $this->advisory();
        $status->status = 'patched';
        $this->assertNotSame($approved, VelService::approvalFingerprint($status));
    }

    /**
     * The routine needs a database, so its source is asserted: it asks for the approval before
     * it publishes.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheRoutineAsksForTheApprovalBeforeItPublishes(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3) . '/src/plugins/task/vel/src/Extension/Vel.php');

        $this->assertMatchesRegularExpression(
            '/if \(!\$service->approvedForAutoPublish\(\$id\)\) \{.*?return false;\s*\}\s*\$service->transition\(\$id, AdvisoryState::PUBLISHED, 0\);/s',
            $source
        );
        $this->assertSame(1, substr_count($source, 'AdvisoryState::PUBLISHED, 0)'));
    }
}
