<?php
/**
 * @copyright (C) 2026 Sensomedia. All rights reserved.
 * @license   GNU General Public License version 2 or later
 */

namespace Sensomedia\Component\Sensomcp\Administrator\Connection;

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Sensomedia\Component\Sensomcp\Administrator\Event\CollectConnectionsEvent;

\defined('_JEXEC') or die;

/**
 * Collecte des connexions externes déclarées par les plugins sensomcp activés.
 *
 * @since 1.8.0
 */
final class ConnectionManager
{
    /** @var array<string, ConnectionProviderInterface>|null */
    private static ?array $cache = null;

    /** @return array<string, ConnectionProviderInterface> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $dispatcher = Factory::getApplication()->getDispatcher();
        PluginHelper::importPlugin('sensomcp', null, true, $dispatcher);

        $event = new CollectConnectionsEvent();
        $dispatcher->dispatch('onSensomcpCollectConnections', $event);

        return self::$cache = $event->getProviders();
    }

    public static function get(string $id): ?ConnectionProviderInterface
    {
        return self::all()[$id] ?? null;
    }
}
