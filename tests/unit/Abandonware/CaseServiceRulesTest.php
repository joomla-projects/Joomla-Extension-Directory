<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Abandonware;

use Jed\Component\Abandonware\Administrator\Enum\CaseStatus;
use Jed\Component\Abandonware\Administrator\Service\CaseService;
use PHPUnit\Framework\TestCase;

/**
 * The grace-period floor and the subject lock of an abandonware case.
 *
 * @since __DEPLOY_VERSION__
 */
final class CaseServiceRulesTest extends TestCase
{
    /**
     * @return array<string, array{0: int, 1: int, 2: int}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function graceDays(): array
    {
        return [
            'nothing asked: the configured value'  => [0, 30, 30],
            'negative asked: the configured value' => [-5, 30, 30],
            'shorter than configured: the floor'   => [1, 30, 30],
            'longer than configured: honoured'     => [60, 30, 60],
            'beyond the maximum: capped'           => [9999, 30, 365],
            'configured 0: at least one day'       => [0, 0, 1],
            'configured beyond the maximum'        => [0, 1000, 365],
        ];
    }

    /**
     * @param int $requested  Asked for.
     * @param int $configured Configured.
     * @param int $expected   What the contact attempt gets.
     *
     * @return void
     *
     * @dataProvider graceDays
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheConfiguredGracePeriodIsTheFloor(int $requested, int $configured, int $expected): void
    {
        $this->assertSame($expected, CaseService::effectiveGraceDays($requested, $configured));
    }

    /**
     * @return array<string, array{0: string, 1: ?string, 2: bool}>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function lockStates(): array
    {
        $cases = [];

        foreach (CaseStatus::cases() as $status) {
            $open = \in_array($status, [CaseStatus::RECEIVED, CaseStatus::REVIEWING], true);

            $cases[$status->value . ', never contacted'] = [$status->value, null, !$open];
            $cases[$status->value . ', contacted']       = [$status->value, '2026-01-01 10:00:00', true];
        }

        $cases['reviewing, zero date'] = [CaseStatus::REVIEWING->value, '0000-00-00 00:00:00', false];

        return $cases;
    }

    /**
     * @param string      $status      The case status.
     * @param string|null $contactTime The recorded contact attempt.
     * @param bool        $locked      Whether the subject may no longer be edited.
     *
     * @return void
     *
     * @dataProvider lockStates
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheSubjectIsLockedFromTheContactAttemptOn(string $status, ?string $contactTime, bool $locked): void
    {
        $case = (object) ['status' => $status, 'contact_time' => $contactTime];

        $this->assertSame($locked, CaseService::subjectIsLocked($case));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheLockCoversWhatThePublicPagePrints(): void
    {
        foreach (['extension_name', 'extension_version', 'extension_url', 'developer_name'] as $field) {
            $this->assertContains($field, CaseService::SUBJECT_FIELDS);
        }
    }
}
