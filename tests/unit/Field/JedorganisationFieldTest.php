<?php

/**
 * @package JED
 *
 * @copyright (C) 2027 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Tests\Unit\Field;

use Jed\Component\Jed\Administrator\Field\JedorganisationField;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\Registry;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use Joomla\DI\Container;
use PHPUnit\Framework\TestCase;

/**
 * Anybody who registers sees the organisations that accept requests, so that list has no codes.
 *
 * @since __DEPLOY_VERSION__
 */
final class JedorganisationFieldTest extends TestCase
{
    /**
     * @var Container|null
     *
     * @since __DEPLOY_VERSION__
     */
    private ?Container $container = null;

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        $this->container = Factory::$container;

        $query = $this->createMock(QueryInterface::class);

        foreach (['select', 'from', 'where', 'order'] as $method) {
            $query->method($method)->willReturnSelf();
        }

        $db = $this->createMock(DatabaseInterface::class);
        $db->method('getQuery')->willReturn($query);
        $db->method('quoteName')->willReturnArgument(0);
        $db->method('setQuery')->willReturnSelf();
        $db->method('loadObjectList')->willReturn([
            (object) ['id' => 7, 'uid' => 'ORG-7K3P-9QXD', 'title' => 'Example'],
        ]);

        Factory::$container = (new Container())
            ->set(DatabaseInterface::class, $db)
            ->set(Registry::class, new Registry());
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Factory::$container = $this->container;
    }

    /**
     * @param string $scope The field's scope.
     *
     * @return string[] The option texts.
     *
     * @since __DEPLOY_VERSION__
     */
    private function optionTexts(string $scope): array
    {
        $field = new JedorganisationField();
        $field->setup(new \SimpleXMLElement('<field name="organisation_id" type="jedorganisation" scope="' . $scope . '"/>'), '');

        $options = (new \ReflectionMethod($field, 'getOptions'))->invoke($field);

        return array_column($options, 'text');
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheListForRequestsHasNoCodes(): void
    {
        self::assertSame(['Example'], $this->optionTexts('accepting'));
    }

    /**
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    public function testTheListForTheJedTeamKeepsTheCodes(): void
    {
        self::assertSame(['Example (ORG-7K3P-9QXD)'], $this->optionTexts('all'));
    }
}
